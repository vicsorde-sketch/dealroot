<?php
/**
 * Beaver Builder contact form.
 *
 * @package Dealroot
 */

namespace Dealroot\Forms;

use Dealroot\Capture;

defined( 'ABSPATH' ) || exit;

/**
 * Captures the Beaver Builder Contact Form module, which has a fixed set of fields.
 */
class Beaver_Builder extends Integration {

	/**
	 * {@inheritDoc}
	 */
	public static function is_available() {
		return defined( 'FL_BUILDER_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function key() {
		return 'beaverbuilder';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label() {
		return 'Beaver Builder';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_action( 'fl_module_contact_form_after_send', array( $this, 'capture' ), 10, 6 );
	}

	/**
	 * Stores the submission. The values come from the request Beaver Builder just processed.
	 *
	 * @param string $mailto   Recipient.
	 * @param string $subject  Subject.
	 * @param string $template Email body.
	 * @param array  $headers  Headers.
	 * @param object $settings Module settings.
	 * @param bool   $result   Whether the email was sent.
	 */
	public function capture( $mailto, $subject, $template, $headers, $settings, $result ) {
		unset( $mailto, $subject, $template, $headers, $settings, $result );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked by Beaver Builder before the email is sent.
		$labels = array(
			'name'    => __( 'Name', 'dealroot' ),
			'email'   => __( 'Email', 'dealroot' ),
			'phone'   => __( 'Phone', 'dealroot' ),
			'subject' => __( 'Subject', 'dealroot' ),
			'message' => __( 'Message', 'dealroot' ),
		);
		$fields = array();

		foreach ( $labels as $key => $label ) {
			if ( isset( $_POST[ $key ] ) ) {
				$fields[] = array(
					'label' => $label,
					'name'  => $key,
					'type'  => 'email' === $key ? 'email' : ( 'phone' === $key ? 'tel' : ( 'message' === $key ? 'textarea' : 'text' ) ),
					'value' => sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ),
				);
			}
		}

		$node_id = isset( $_POST['node_id'] ) ? sanitize_key( wp_unslash( $_POST['node_id'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		// phpcs:enable

		Capture::submission( self::key(), $node_id, $post_id ? (string) get_the_title( $post_id ) : __( 'Contact form', 'dealroot' ), $fields );
	}
}
