<?php
/**
 * Attribution tags in notification emails.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces {dealroot_attribution}, {dealroot_channel}, {dealroot_source} and the other tags in
 * any email sent during a form submission, whichever form plugin sends it, and adds where the
 * lead came from to the form's notification when the site owner switched that on.
 */
class Mail_Tags {

	/**
	 * Emails Dealroot sends itself, which already say where the lead came from.
	 *
	 * @var int
	 */
	private static $own = 0;

	/**
	 * Whether a form plugin already put the source into an email of this request through its own tag.
	 *
	 * @var bool
	 */
	private static $placed = false;

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'wp_mail', array( $this, 'replace' ) );
	}

	/**
	 * Sends an email of Dealroot's own, which the tags leave alone.
	 *
	 * @param callable $send Sends the email.
	 * @return mixed What $send returns.
	 */
	public static function own( callable $send ) {
		++self::$own;

		try {
			return $send();
		} finally {
			--self::$own;
		}
	}

	/**
	 * Notes that a form plugin's own tag, e.g. the smart tag of WPForms, placed the source in an
	 * email, so it is not added a second time below that email.
	 */
	public static function placed() {
		self::$placed = true;
	}

	/**
	 * Replaces the tags in the message and subject, or adds the source to a form notification.
	 *
	 * @param array $mail wp_mail() arguments.
	 * @return array
	 */
	public function replace( $mail ) {
		if ( self::$own ) {
			return $mail;
		}

		$message = (string) ( $mail['message'] ?? '' );
		$subject = (string) ( $mail['subject'] ?? '' );

		if ( false === strpos( $message . $subject, '{dealroot_' ) && false === strpos( $message . $subject, '[dealroot_' ) ) {
			return Settings::get( 'mail_source' ) ? $this->add_source( $mail ) : $mail;
		}

		$is_html = $this->is_html( $mail );
		$values  = Form_Fields::values();

		$values['dealroot_attribution'] = $is_html ? nl2br( esc_html( $values['dealroot_attribution'] ?? '' ) ) : ( $values['dealroot_attribution'] ?? '' );

		$search  = array();
		$replace = array();
		foreach ( $values as $key => $value ) {
			if ( 0 !== strpos( $key, 'dealroot_' ) ) {
				continue;
			}

			$value = $is_html && 'dealroot_attribution' !== $key ? esc_html( $value ) : $value;

			array_push( $search, '{' . $key . '}', '[' . $key . ']' );
			array_push( $replace, $value, $value );
		}

		// Tags without a value, e.g. before the visitor agreed to the tracking, are left out.
		$message = str_replace( $search, $replace, $message );
		$subject = str_replace( $search, array_map( 'wp_strip_all_tags', $replace ), $subject );

		$mail['message'] = (string) preg_replace( '/[{\[]dealroot_[a-z_]+[}\]]/', '', $message );
		$mail['subject'] = (string) preg_replace( '/[{\[]dealroot_[a-z_]+[}\]]/', '', $subject );

		return $mail;
	}

	/**
	 * Adds where the lead came from below a form's notification to the site's team. Not to the
	 * visitor, whose own address is in the form, and not to emails that are no form notification.
	 *
	 * @param array $mail wp_mail() arguments.
	 * @return array
	 */
	private function add_source( array $mail ) {
		$summary = (string) ( Form_Fields::values()['dealroot_attribution'] ?? '' );

		if ( '' === $summary || self::$placed || ! $this->is_form_mail( $mail ) ) {
			return $mail;
		}

		$title   = __( 'Where this enquiry came from', 'dealroot' );
		$message = (string) ( $mail['message'] ?? '' );

		if ( $this->is_html( $mail ) ) {
			$block = '<p style="margin-top:24px;padding-top:12px;border-top:1px solid #ddd;color:#555;font-size:13px"><strong>' . esc_html( $title ) . '</strong><br>' . nl2br( esc_html( $summary ) ) . '</p>';
			$at    = strripos( $message, '</body>' );

			$mail['message'] = false === $at ? $message . $block : substr( $message, 0, $at ) . $block . substr( $message, $at );
		} else {
			$mail['message'] = rtrim( $message ) . "\n\n———\n" . $title . "\n" . $summary . "\n";
		}

		return $mail;
	}

	/**
	 * Whether the email is a form's notification: sent while a form is posted, not to an address
	 * typed into it, and none of the emails of WordPress itself, of comments or of a shop.
	 *
	 * @param array $mail wp_mail() arguments.
	 * @return bool
	 */
	private function is_form_mail( array $mail ) {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return false;
		}

		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';

		if ( in_array( $script, array( 'wp-login.php', 'wp-comments-post.php', 'wp-signup.php', 'wp-activate.php' ), true ) || did_action( 'woocommerce_email' ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return false;
		}

		$to = is_array( $mail['to'] ?? '' ) ? implode( ',', $mail['to'] ) : (string) ( $mail['to'] ?? '' );

		preg_match_all( '/[^\s<>,;"]+@[^\s<>,;"]+/', $to, $found );

		if ( ! $found[0] ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared with the recipients.
		$posted = strtolower( rawurldecode( wp_json_encode( wp_unslash( $_POST ) ) ) );

		foreach ( $found[0] as $address ) {
			if ( false !== strpos( $posted, strtolower( $address ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the email is sent as HTML.
	 *
	 * @param array $mail wp_mail() arguments.
	 * @return bool
	 */
	private function is_html( array $mail ) {
		$headers = $mail['headers'] ?? '';
		$headers = is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;

		if ( false !== stripos( $headers, 'text/html' ) ) {
			return true;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, read to learn the content type wp_mail() will use.
		if ( 'text/html' === apply_filters( 'wp_mail_content_type', 'text/plain' ) ) {
			return true;
		}

		return (bool) preg_match( '/<(br|p|div|table)\b/i', (string) ( $mail['message'] ?? '' ) );
	}
}
