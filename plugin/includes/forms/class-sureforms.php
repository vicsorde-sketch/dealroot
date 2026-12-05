<?php
/**
 * SureForms.
 *
 * @package Dealroot
 */

namespace Dealroot\Forms;

use Dealroot\Capture;

defined( 'ABSPATH' ) || exit;

/**
 * Captures SureForms submissions once they were accepted.
 */
class SureForms extends Integration {

	/**
	 * {@inheritDoc}
	 */
	public static function is_available() {
		return defined( 'SRFM_VER' ) || defined( 'SRFM_FILE' );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function key() {
		return 'sureforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label() {
		return 'SureForms';
	}

	/**
	 * Title of a form.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function form_title( $form_id ) {
		return self::post_title( $form_id, 'sureforms_form' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_action( 'srfm_form_submit', array( $this, 'capture' ) );
	}

	/**
	 * Stores the submission.
	 *
	 * @param array $response Submission result with form_id, form_name and data.
	 */
	public function capture( $response ) {
		if ( ! is_array( $response ) || empty( $response['success'] ) ) {
			return;
		}

		$fields = array();

		// Values are keyed by the field's slug, e.g. "first-name".
		foreach ( (array) ( $response['data'] ?? array() ) as $slug => $value ) {
			$slug     = (string) $slug;
			$fields[] = array(
				'label' => ucfirst( trim( str_replace( array( '-', '_' ), ' ', $slug ) ) ),
				'name'  => $slug,
				'type'  => is_string( $value ) && is_email( $value ) ? 'email' : '',
				'value' => $value,
			);
		}

		Capture::submission( self::key(), (string) absint( $response['form_id'] ?? 0 ), (string) ( $response['form_name'] ?? '' ), $fields );
	}
}
