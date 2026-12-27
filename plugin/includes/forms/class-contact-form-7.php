<?php
/**
 * Contact Form 7 integration.
 *
 * @package Dealroot
 */

namespace Dealroot\Forms;

use Dealroot\Attribution;
use Dealroot\Capture;
use Dealroot\Mail_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Captures CF7 submissions and adds attribution mail tags.
 */
class Contact_Form_7 extends Integration {

	/**
	 * {@inheritDoc}
	 */
	public static function is_available() {
		return defined( 'WPCF7_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function key() {
		return 'cf7';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label() {
		return 'Contact Form 7';
	}

	/**
	 * Title of a form.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function form_title( $form_id ) {
		return self::post_title( $form_id, 'wpcf7_contact_form' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_action( 'wpcf7_before_send_mail', array( $this, 'capture' ), 5, 3 );
		add_filter( 'wpcf7_special_mail_tags', array( $this, 'mail_tags' ), 10, 3 );
	}

	/**
	 * Stores the submission. CF7 skips this hook for spam and invalid submissions.
	 *
	 * @param \WPCF7_ContactForm $form       Form.
	 * @param bool               $abort      Abort flag.
	 * @param \WPCF7_Submission  $submission Submission.
	 */
	public function capture( $form, &$abort = false, $submission = null ) {
		if ( ! $submission && class_exists( '\WPCF7_Submission' ) ) {
			$submission = \WPCF7_Submission::get_instance();
		}

		if ( ! $submission ) {
			return;
		}

		$posted = (array) $submission->get_posted_data();
		$types  = array();

		foreach ( $form->scan_form_tags() as $tag ) {
			if ( ! empty( $tag->name ) ) {
				$types[ $tag->name ] = $tag->basetype;
			}
		}

		$files  = (array) $submission->uploaded_files();
		$fields = array();
		foreach ( $posted as $name => $value ) {
			if ( ! isset( $types[ $name ] ) ) {
				continue;
			}

			// CF7 posts a checksum in place of the file. The name says which file is in the email.
			if ( 'file' === $types[ $name ] ) {
				$value = array_map( 'wp_basename', (array) ( $files[ $name ] ?? array() ) );
			}

			$fields[] = array(
				'label' => self::humanize( $name ),
				'name'  => $name,
				'type'  => $types[ $name ],
				'value' => $value,
			);
		}

		Capture::submission( self::key(), (string) $form->id(), $form->title(), $fields );
	}

	/**
	 * CF7 has no field labels, so "your-first-name" becomes "First name".
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function humanize( $name ) {
		$label = preg_replace( '/^your[-_]/', '', (string) $name );
		$label = trim( str_replace( array( '-', '_' ), ' ', $label ) );

		return '' === $label ? (string) $name : ucfirst( $label );
	}

	/**
	 * Provides [_dealroot_attribution], [_dealroot_channel], [_dealroot_source] and [_dealroot_campaign].
	 *
	 * @param string $output Current output.
	 * @param string $name   Tag name.
	 * @param bool   $html   HTML mail.
	 * @return string
	 */
	public function mail_tags( $output, $name, $html ) {
		if ( 0 !== strpos( $name, '_dealroot_' ) ) {
			return $output;
		}

		$columns = Attribution::to_columns( Attribution::from_request() );

		switch ( $name ) {
			case '_dealroot_attribution':
				$text = Attribution::summary_text();

				Mail_Tags::placed();

				return $html ? nl2br( esc_html( $text ) ) : $text;
			case '_dealroot_channel':
				return Attribution::channel_label( $columns['channel'] );
			case '_dealroot_source':
				return $columns['source'] ?? '';
			case '_dealroot_campaign':
				return $columns['campaign'] ?? '';
		}

		return $output;
	}
}
