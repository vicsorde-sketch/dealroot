<?php
/**
 * JetFormBuilder integration.
 *
 * @package Dealroot
 */

namespace Dealroot\Forms;

use Dealroot\Capture;

defined( 'ABSPATH' ) || exit;

/**
 * Captures JetFormBuilder submissions.
 */
class JetFormBuilder extends Integration {

	/**
	 * {@inheritDoc}
	 */
	public static function is_available() {
		return function_exists( 'jet_fb_context' );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function key() {
		return 'jetformbuilder';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label() {
		return 'JetFormBuilder';
	}

	/**
	 * Title of a form.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function form_title( $form_id ) {
		return self::post_title( $form_id, 'jet-form-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_action( 'jet-form-builder/form-handler/after-send', array( $this, 'capture' ), 10, 2 );
	}

	/**
	 * Stores a successful submission.
	 *
	 * @param object $handler    Form handler.
	 * @param bool   $is_success Whether all actions succeeded.
	 */
	public function capture( $handler, $is_success ) {
		if ( ! $is_success ) {
			return;
		}

		$context = jet_fb_context();
		$fields  = array();

		foreach ( $context->iterate_parsers() as $name => $parser ) {
			$settings = (array) $parser->get_settings();

			$fields[] = array(
				'label' => $settings['label'] ?? $name,
				'name'  => (string) $name,
				'type'  => (string) $parser->get_type(),
				'value' => $context->get_value( $name ),
			);
		}

		$form_id = method_exists( $handler, 'get_form_id' ) ? (int) $handler->get_form_id() : 0;

		Capture::submission( self::key(), (string) $form_id, (string) get_the_title( $form_id ), $fields );
	}
}
