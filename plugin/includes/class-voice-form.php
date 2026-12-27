<?php
/**
 * Enquiries said instead of typed.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * A small button with a microphone at the top of every enquiry form: the visitor says "I am
 * Anna Müller, I need a bridal bouquet for 12 May, my number is …", and the fields fill
 * themselves, in any form plugin and in any language. The visitor checks them and sends the
 * form as usual, so nothing else changes for the form or for Dealroot.
 *
 * - The recording goes from the browser to this site and from here to Dealroot Cloud, where it
 *   is written down on Dealroot's own server. The language model that sorts the words into the
 *   fields never sees email addresses or phone numbers. Neither audio nor text is stored.
 * - Only with the AI assistant on; each recording counts as a voice message of its allowance.
 * - Limited per visitor and per day, so nobody can use up the allowance.
 */
class Voice_Form {

	/**
	 * Route below the namespace of the plugin.
	 *
	 * @var string
	 */
	const ROUTE = '/voice-form';

	/**
	 * Largest recording, in bytes: a minute recorded by Safari.
	 *
	 * @var int
	 */
	const MAX_BYTES = 1200000;

	/**
	 * Recordings per visitor within an hour.
	 *
	 * @var int
	 */
	const PER_VISITOR = 5;

	/**
	 * Recordings per day on the whole site.
	 *
	 * @var int
	 */
	const PER_DAY = 60;

	/**
	 * Set while the allowance of the month is used up.
	 *
	 * @var string
	 */
	const PAUSE = 'dealroot_voice_form_pause';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Forms without the microphone.
	 *
	 * @var string
	 */
	const EXCLUDED = 'dealroot_voice_off';

	/**
	 * Whether the owner switched spoken enquiries on.
	 *
	 * @return bool
	 */
	public static function configured() {
		return (bool) Settings::get( 'voice_form' ) && Ai::enabled();
	}

	/**
	 * Whether visitors can speak their enquiry right now.
	 *
	 * @return bool
	 */
	public static function active() {
		return self::configured() && ! get_transient( self::PAUSE );
	}

	/**
	 * Keys of the forms without the microphone: "cf7:5" for a form of a plugin, "css:" and the
	 * selector for a form found by the scan.
	 *
	 * @return string[]
	 */
	public static function excluded() {
		$saved = get_option( self::EXCLUDED, array() );

		return is_array( $saved ) ? array_values( array_filter( $saved, 'is_string' ) ) : array();
	}

	/**
	 * Saves the forms without the microphone.
	 *
	 * @param string[] $keys Keys as from form_key().
	 */
	public static function exclude( array $keys ) {
		$clean = array();

		foreach ( $keys as $key ) {
			$key = (string) $key;

			if ( 0 === strpos( $key, 'css:' ) ) {
				$selector = Form_Selection::sanitize_selector( substr( $key, 4 ) );
				$key      = '' !== $selector ? 'css:' . $selector : '';
			} else {
				$key = Form_Selection::sanitize_key( $key );
			}

			if ( '' !== $key ) {
				$clean[ $key ] = true;
			}
		}

		update_option( self::EXCLUDED, array_slice( array_keys( $clean ), 0, 200 ), false );
	}

	/**
	 * The key of a form listed on the Forms screen, or "" when it cannot be told apart on a page.
	 *
	 * @param array $form Form as listed there.
	 * @return string
	 */
	public static function form_key( array $form ) {
		if ( in_array( $form['kind'] ?? '', array( 'plugin', 'embed' ), true ) && preg_match( '/^[a-z0-9_-]+:\d+$/', (string) ( $form['key'] ?? '' ) ) ) {
			return (string) $form['key'];
		}

		if ( 'custom' === ( $form['kind'] ?? '' ) && '' !== (string) ( $form['selector'] ?? '' ) ) {
			return 'css:' . $form['selector'];
		}

		return '';
	}

	/**
	 * The button and its texts, on the pages of the site.
	 */
	public static function enqueue() {
		if ( ! self::active() || is_admin() ) {
			return;
		}

		wp_enqueue_script(
			'dealroot-voice-form',
			DEALROOT_URL . 'assets/js/voice-form.js',
			array(),
			Plugin::asset_version( 'assets/js/voice-form.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			'dealroot-voice-form',
			'window.dealrootVoiceForm = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( Rest_Api::NAMESPACE_V1 . self::ROUTE ) ),
					'lang'     => substr( determine_locale(), 0, 2 ),
					'seconds'  => 60,
					'off'      => self::excluded(),
					'text'     => array(
						'speak'     => __( 'Speak instead of typing', 'dealroot' ),
						'stop'      => __( 'Finished speaking', 'dealroot' ),
						'listening' => __( 'Listening… say your name, how to reach you and what you need.', 'dealroot' ),
						'working'   => __( 'Writing it down…', 'dealroot' ),
						'filled'    => __( 'Filled in. Please check the fields and send the form.', 'dealroot' ),
						'nothing'   => __( 'Nothing was understood. Please try again a little closer to the microphone.', 'dealroot' ),
						'denied'    => __( 'The microphone is blocked. Please allow it in your browser, or type instead.', 'dealroot' ),
						'failed'    => __( 'That did not work right now. Please type your enquiry instead.', 'dealroot' ),
						'note'      => __( 'Your recording is only turned into text and is not stored.', 'dealroot' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The route the recordings go to.
	 */
	public static function routes() {
		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => array( new Rest_Api(), 'from_site' ),
			)
		);
	}

	/**
	 * Turns a recording into the values of the form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle( \WP_REST_Request $request ) {
		if ( ! self::active() ) {
			return new \WP_Error( 'dealroot_voice_off', 'Not available.', array( 'status' => 404 ) );
		}

		$limited = self::limit();

		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$files = $request->get_file_params();
		$file  = isset( $files['audio'] ) && is_array( $files['audio'] ) ? $files['audio'] : array();
		$path  = (string) ( $file['tmp_name'] ?? '' );
		$size  = (int) ( $file['size'] ?? 0 );

		if ( '' === $path || ! is_uploaded_file( $path ) || $size < 500 || $size > self::MAX_BYTES ) {
			return new \WP_Error( 'dealroot_voice_audio', 'No usable recording.', array( 'status' => 400 ) );
		}

		$audio  = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- An uploaded temporary file.
		$fields = self::fields( json_decode( (string) $request->get_param( 'fields' ), true ) );
		$lang   = strtolower( substr( sanitize_key( (string) $request->get_param( 'lang' ) ), 0, 2 ) );
		$lang   = preg_match( '/^[a-z]{2}$/', $lang ) ? $lang : substr( get_locale(), 0, 2 );

		if ( ! $fields ) {
			return new \WP_Error( 'dealroot_voice_fields', 'No fields.', array( 'status' => 400 ) );
		}

		$result = Ai::voice_form( $audio, $fields, $lang );

		if ( is_wp_error( $result ) ) {
			// The allowance of the month is used up: the button goes away for a while.
			if ( 'ai_quota' === $result->get_error_code() ) {
				set_transient( self::PAUSE, 1, 12 * HOUR_IN_SECONDS );
			}

			return new \WP_Error( 'dealroot_voice_failed', 'Failed.', array( 'status' => 503 ) );
		}

		return new \WP_REST_Response(
			array(
				'text'   => $result['text'],
				'fields' => (object) $result['fields'],
			)
		);
	}

	/**
	 * The fields as the browser described them, checked.
	 *
	 * @param mixed $given Decoded list.
	 * @return array<int, array{key: string, label: string, type: string, options: array<int, string>}>
	 */
	private static function fields( $given ) {
		$types  = array( 'text', 'email', 'tel', 'textarea', 'number', 'date', 'select', 'url' );
		$fields = array();

		foreach ( array_slice( is_array( $given ) ? array_values( $given ) : array(), 0, 16 ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$key   = sanitize_key( (string) ( $field['key'] ?? '' ) );
			$label = mb_substr( sanitize_text_field( (string) ( $field['label'] ?? '' ) ), 0, 60 );
			$type  = in_array( $field['type'] ?? '', $types, true ) ? $field['type'] : 'text';

			if ( '' === $key || '' === $label ) {
				continue;
			}

			$options = array();

			foreach ( array_slice( is_array( $field['options'] ?? null ) ? $field['options'] : array(), 0, 12 ) as $option ) {
				$option = mb_substr( sanitize_text_field( (string) $option ), 0, 40 );

				if ( '' !== $option ) {
					$options[] = $option;
				}
			}

			$fields[] = array(
				'key'     => $key,
				'label'   => $label,
				'type'    => $type,
				'options' => $options,
			);
		}

		return $fields;
	}

	/**
	 * Counts the recording per visitor and per day, and refuses one too many.
	 *
	 * @return true|\WP_Error
	 */
	private static function limit() {
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$visitor = 'dealroot_voice_' . md5( $ip . wp_salt( 'nonce' ) . '|' . floor( time() / HOUR_IN_SECONDS ) );
		$day     = 'dealroot_voice_day_' . gmdate( 'Ymd' );
		$counts  = array( (int) get_transient( $visitor ), (int) get_transient( $day ) );

		if ( $counts[0] >= self::PER_VISITOR || $counts[1] >= self::PER_DAY ) {
			return new \WP_Error( 'dealroot_rate_limited', 'Too many requests', array( 'status' => 429 ) );
		}

		set_transient( $visitor, $counts[0] + 1, HOUR_IN_SECONDS );
		set_transient( $day, $counts[1] + 1, DAY_IN_SECONDS );

		return true;
	}
}
