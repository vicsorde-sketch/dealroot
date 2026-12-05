<?php
/**
 * Where the visitor came from, in the fields of the forms themselves.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Fills hidden fields named after a source value, e.g. utm_source, gclid or dealroot_channel,
 * when the form is sent. The value is then stored with the form plugin's own entry and goes
 * wherever the form plugin sends it: its emails, its CRM add-ons, Zapier and the like.
 *
 * The fields are filled on the server from the tracking cookie, so a cached page or blocked
 * JavaScript does not matter, and only when they arrive empty, so a value the form plugin set
 * itself stays.
 */
class Form_Fields {

	/**
	 * Values of the current request.
	 *
	 * @var array|null
	 */
	private static $values = null;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'init', array( $this, 'fill_request' ), 1 );
		add_action( 'gform_pre_submission', array( $this, 'fill_gravity' ) );
		add_filter( 'wpforms_process_filter', array( $this, 'fill_wpforms' ), 10, 3 );
	}

	/**
	 * Names a field can have, with what goes in it. Raw campaign values are those of the latest
	 * visit with a campaign; the dealroot_ values follow the first visit, as the reports do.
	 *
	 * @return array Name => value.
	 */
	public static function values() {
		if ( null !== self::$values ) {
			return self::$values;
		}

		$attribution  = Attribution::from_request();
		self::$values = array();

		if ( empty( $attribution['first'] ) ) {
			return self::$values;
		}

		$first   = $attribution['first'];
		$last    = $attribution['last'];
		$columns = Attribution::to_columns( $attribution );
		$latest  = static function ( $key ) use ( $first, $last ) {
			return (string) ( $last[ $key ] ?? ( $first[ $key ] ?? '' ) );
		};

		foreach ( Attribution::UTM_KEYS as $key ) {
			self::$values[ $key ] = $latest( $key );
		}

		$click = '';

		foreach ( array_merge( array_keys( Attribution::CLICK_IDS ), array( 'fbclid' ) ) as $key ) {
			self::$values[ strtolower( $key ) ] = $latest( $key );

			if ( '' === $click && '' !== self::$values[ strtolower( $key ) ] ) {
				$click = self::$values[ strtolower( $key ) ];
			}
		}

		$host = static function ( $touch ) {
			return isset( $touch['ref'] ) ? (string) strtok( preg_replace( '#^[a-z]+://#i', '', (string) $touch['ref'] ), '/' ) : '';
		};

		self::$values += array(
			'dealroot_channel'       => Attribution::channel_label( $columns['channel'] ),
			'dealroot_source'        => (string) ( $columns['source'] ?? '' ),
			'dealroot_medium'        => (string) ( $columns['medium'] ?? '' ),
			'dealroot_campaign'      => (string) ( $columns['campaign'] ?? '' ),
			'dealroot_keyword'       => $latest( 'utm_term' ),
			'dealroot_content'       => $latest( 'utm_content' ),
			'dealroot_click_id'      => $click,
			'dealroot_landing_page'  => (string) ( $columns['landing_page'] ?? '' ),
			'dealroot_referrer'      => $host( $first ),
			'dealroot_last_channel'  => Attribution::channel_label( $columns['last_channel'] ),
			'dealroot_last_source'   => (string) ( $columns['last_source'] ?? '' ),
			'dealroot_last_medium'   => (string) ( $columns['last_medium'] ?? '' ),
			'dealroot_last_campaign' => (string) ( $columns['last_campaign'] ?? '' ),
			'dealroot_last_referrer' => $host( $last ),
			'dealroot_visits'        => isset( $attribution['journey']['n'] ) ? (string) $attribution['journey']['n'] : '',
			'dealroot_attribution'   => Attribution::summary_text(),
		);

		/**
		 * Filters the values Dealroot puts into form fields and email tags.
		 *
		 * @param array $values      Field name => value.
		 * @param array $attribution Where the visitor came from.
		 */
		self::$values = (array) apply_filters( 'dealroot_form_values', self::$values, $attribution );

		return self::$values;
	}

	/**
	 * Value for a field name or label, e.g. "utm_source", "form_fields[utm_source]" or "UTM Source".
	 *
	 * @param string $name Name or label.
	 * @return string|null Null when the name is not one of ours.
	 */
	public static function value_for( $name ) {
		$name = strtolower( trim( (string) preg_replace( '/[^A-Za-z0-9]+/', '_', (string) $name ), '_' ) );

		if ( '' === $name ) {
			return null;
		}

		$values = self::values();

		return array_key_exists( $name, $values ) ? (string) $values[ $name ] : null;
	}

	/**
	 * Whether the current request may be a form being sent.
	 *
	 * @return bool
	 */
	private static function is_post() {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && ! empty( $_COOKIE[ Attribution::COOKIE ] ) && ! empty( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Fills empty fields with one of our names in the request, before any form plugin reads it:
	 * Contact Form 7, Elementor, Fluent Forms, Forminator and any HTML form.
	 */
	public function fill_request() {
		if ( ! self::is_post() || ! self::values() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The form plugin checks its own nonce; only empty fields with our names are filled.
		foreach ( $_POST as $key => $value ) {
			$_POST[ $key ] = $this->fill( $key, $value );
		}

		// Fluent Forms sends the whole form as one encoded string.
		if ( isset( $_POST['data'] ) && is_string( $_POST['data'] ) && isset( $_POST['action'] ) && 'fluentform_submit' === $_POST['action'] ) {
			parse_str( wp_unslash( $_POST['data'] ), $data ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Fluent Forms sanitizes its fields.

			$filled = array();
			foreach ( $data as $key => $value ) {
				$filled[ $key ] = $this->fill( $key, $value );
			}

			if ( $filled !== $data ) {
				$_POST['data'] = wp_slash( http_build_query( $filled ) );
			}
		}

		$this->fill_formidable();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$_REQUEST = array_merge( $_REQUEST, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Formidable Forms names its fields by number, item_meta[12]: hidden fields whose key or
	 * label is one of ours are found through the form.
	 */
	private function fill_formidable() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Formidable checks its own submission.
		if ( empty( $_POST['form_id'] ) || ! isset( $_POST['item_meta'] ) || ! is_array( $_POST['item_meta'] ) || ! class_exists( '\\FrmField' ) || ! method_exists( '\\FrmField', 'get_all_for_form' ) ) {
			return;
		}

		foreach ( (array) \FrmField::get_all_for_form( absint( $_POST['form_id'] ) ) as $field ) {
			$id = (int) ( $field->id ?? 0 );

			if ( 'hidden' !== ( $field->type ?? '' ) || ! $id || ( isset( $_POST['item_meta'][ $id ] ) && '' !== $_POST['item_meta'][ $id ] ) ) {
				continue;
			}

			foreach ( array( $field->field_key ?? '', $field->name ?? '' ) as $name ) {
				$ours = self::value_for( (string) $name );

				if ( null !== $ours && '' !== $ours ) {
					$_POST['item_meta'][ $id ] = wp_slash( $ours );
					break;
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * One posted value, filled when it is empty and named after a source value.
	 *
	 * @param string|int $key   Name.
	 * @param mixed      $value Value.
	 * @return mixed
	 */
	private function fill( $key, $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $inner => $item ) {
				$value[ $inner ] = $this->fill( $inner, $item );
			}

			return $value;
		}

		if ( '' !== (string) $value || is_int( $key ) ) {
			return $value;
		}

		$ours = self::value_for( (string) $key );

		return null === $ours || '' === $ours ? $value : wp_slash( $ours );
	}

	/**
	 * Gravity Forms: hidden and administrative fields whose parameter name or label is one of ours.
	 *
	 * @param array $form Form.
	 */
	public function fill_gravity( $form ) {
		if ( ! self::values() || empty( $form['fields'] ) ) {
			return;
		}

		foreach ( $form['fields'] as $field ) {
			$type       = is_object( $field ) ? (string) $field->type : (string) ( $field['type'] ?? '' );
			$visibility = is_object( $field ) ? (string) $field->visibility : (string) ( $field['visibility'] ?? '' );

			if ( 'hidden' !== $type && 'administrative' !== $visibility && 'hidden' !== $visibility ) {
				continue;
			}

			$id    = is_object( $field ) ? $field->id : ( $field['id'] ?? 0 );
			$input = 'input_' . absint( $id );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Gravity Forms checks the submission.
			if ( isset( $_POST[ $input ] ) && '' !== $_POST[ $input ] ) {
				continue;
			}

			foreach ( array( 'inputName', 'adminLabel', 'label' ) as $property ) {
				$name = is_object( $field ) ? (string) $field->$property : (string) ( $field[ $property ] ?? '' );
				$ours = self::value_for( $name );

				if ( null !== $ours ) {
					$_POST[ $input ] = wp_slash( $ours );
					break;
				}
			}
		}
	}

	/**
	 * WPForms: hidden fields whose label is one of ours.
	 *
	 * @param array $fields    Processed fields.
	 * @param array $entry     Entry.
	 * @param array $form_data Form.
	 * @return array
	 */
	public function fill_wpforms( $fields, $entry, $form_data ) {
		unset( $entry );

		if ( ! is_array( $fields ) || ! self::values() ) {
			return $fields;
		}

		foreach ( $fields as $id => $field ) {
			$settings = $form_data['fields'][ $id ] ?? array();

			if ( 'hidden' !== ( $field['type'] ?? '' ) || '' !== (string) ( $field['value'] ?? '' ) ) {
				continue;
			}

			foreach ( array( $settings['label'] ?? '', $field['name'] ?? '' ) as $name ) {
				$ours = self::value_for( $name );

				if ( null !== $ours ) {
					$fields[ $id ]['value'] = $ours;
					break;
				}
			}
		}

		return $fields;
	}
}
