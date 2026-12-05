<?php
/**
 * Elementor Pro Forms integration.
 *
 * @package Dealroot
 */

namespace Dealroot\Forms;

use Dealroot\Capture;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Elementor Pro form submissions: the Form widget, and the Atomic Form of Elementor 4,
 * which is sent through its own handler without the hook of the widget.
 */
class Elementor extends Integration {

	/**
	 * {@inheritDoc}
	 */
	public static function is_available() {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function key() {
		return 'elementor';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label() {
		return 'Elementor Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_action( 'elementor_pro/forms/new_record', array( $this, 'capture' ), 10, 2 );

		// The Atomic Form has no hook after a valid submission; its spam check is the last place
		// with every field, after the honeypot and reCAPTCHA. Last in line, it changes nothing.
		add_filter( 'elementor_pro/atomic_forms/spam_check', array( $this, 'capture_atomic' ), PHP_INT_MAX, 5 );
	}

	/**
	 * Stores the submission.
	 *
	 * @param \ElementorPro\Modules\Forms\Classes\Form_Record  $record  Record.
	 * @param \ElementorPro\Modules\Forms\Classes\Ajax_Handler $handler Handler.
	 */
	public function capture( $record, $handler ) {
		$fields = array();

		foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
			$fields[] = array(
				'label' => $field['title'] ?? $id,
				'name'  => $field['id'] ?? $id,
				'type'  => $field['type'] ?? '',
				'value' => $field['raw_value'] ?? ( $field['value'] ?? '' ),
			);
		}

		$form_name = (string) $record->get_form_settings( 'form_name' );
		$form_id   = (string) $record->get_form_settings( 'id' );

		Capture::submission( self::key(), $form_id, $form_name, $fields );
	}

	/**
	 * Stores a submission of an Atomic Form that is not spam.
	 *
	 * @param bool  $is_spam   Whether the submission is spam.
	 * @param array $fields    Submitted fields: id, label, type, value.
	 * @param array $settings  Widget settings.
	 * @param int   $post_id   Page of the form.
	 * @param array $form_data Sanitized values by field ID.
	 * @return bool Unchanged.
	 */
	public function capture_atomic( $is_spam, $fields, $settings, $post_id, $form_data ) {
		if ( $is_spam || ! is_array( $fields ) || ! is_array( $form_data ) ) {
			return $is_spam;
		}

		$captured = array();

		foreach ( $fields as $field ) {
			$id = is_array( $field ) ? sanitize_text_field( (string) ( $field['id'] ?? '' ) ) : '';

			if ( '' === $id || ! array_key_exists( $id, $form_data ) ) {
				continue;
			}

			$captured[] = array(
				'label' => sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
				'name'  => $id,
				'type'  => sanitize_text_field( (string) ( $field['type'] ?? '' ) ),
				'value' => is_array( $form_data[ $id ] ) ? implode( ', ', $form_data[ $id ] ) : (string) $form_data[ $id ],
			);
		}

		// The handler checked the nonce of the form before it ran this filter.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$form_id   = isset( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';
		$form_name = isset( $_POST['form_name'] ) ? sanitize_text_field( wp_unslash( $_POST['form_name'] ) ) : '';
		// phpcs:enable

		if ( $captured && '' !== $form_id ) {
			Capture::submission( self::key(), $form_id, '' !== $form_name ? $form_name : $form_id, $captured );
		}

		return $is_spam;
	}
}
