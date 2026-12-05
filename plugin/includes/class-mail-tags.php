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
	 * Transient with the sources of the latest submissions, for notifications that a form plugin
	 * sends later from a background task, when the visitor's request is long gone.
	 *
	 * @var string
	 */
	const RECENT = 'dealroot_recent_sources';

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
	 * Whether WooCommerce is sending one of its emails right now.
	 *
	 * @var bool
	 */
	private static $shop = false;

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'wp_mail', array( $this, 'replace' ) );

		// WooCommerce loads its emails on many requests without sending one, so only the
		// email it is sending counts, from the moment it hands it over until it is sent.
		add_filter( 'woocommerce_mail_callback_params', array( $this, 'shop_mail_starts' ) );
		add_action( 'woocommerce_email_sent', array( $this, 'shop_mail_ends' ) );
	}

	/**
	 * Notes that WooCommerce is about to send one of its emails.
	 *
	 * @param array $params Arguments WooCommerce passes to wp_mail().
	 * @return array Unchanged.
	 */
	public function shop_mail_starts( $params ) {
		self::$shop = true;

		return $params;
	}

	/**
	 * Notes that WooCommerce has sent its email.
	 */
	public function shop_mail_ends() {
		self::$shop = false;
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
	 * Keeps the source of a submission for an hour, found again by the email address or phone
	 * number of the visitor in a notification sent later, e.g. by Gravity Forms in the background.
	 *
	 * @param string $email Email address of the visitor.
	 * @param string $phone Phone number of the visitor.
	 */
	public static function remember( $email, $phone ) {
		$values = array();

		foreach ( Form_Fields::values() as $key => $value ) {
			if ( 0 === strpos( $key, 'dealroot_' ) && '' !== (string) $value ) {
				$values[ $key ] = (string) $value;
			}
		}

		$email = strtolower( trim( (string) $email ) );
		$email = is_email( $email ) ? $email : '';
		$phone = (string) preg_replace( '/\D+/', '', (string) $phone );
		$phone = strlen( $phone ) >= 7 ? $phone : '';

		if ( empty( $values['dealroot_attribution'] ) || ( '' === $email && '' === $phone ) ) {
			return;
		}

		$now    = time();
		$recent = array();

		foreach ( (array) get_transient( self::RECENT ) as $item ) {
			if ( is_array( $item ) && $now - (int) ( $item['t'] ?? 0 ) < HOUR_IN_SECONDS ) {
				$recent[] = $item;
			}
		}

		$recent[] = array(
			'e' => $email,
			'p' => $phone,
			'v' => $values,
			't' => $now,
		);

		set_transient( self::RECENT, array_slice( $recent, -20 ), HOUR_IN_SECONDS );
	}

	/**
	 * Finds the source of a recent submission whose visitor the email is about.
	 *
	 * @param array $mail wp_mail() arguments.
	 * @return array Values of the tags and the address of the visitor, both empty if none matches.
	 */
	private static function recall( array $mail ) {
		$recent = get_transient( self::RECENT );

		if ( ! is_array( $recent ) || ! $recent ) {
			return array( array(), '' );
		}

		$text   = strtolower( html_entity_decode( wp_strip_all_tags( (string) ( $mail['message'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) );
		$digits = (string) preg_replace( '/\D+/', '', $text );

		foreach ( array_reverse( $recent ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['v'] ) || time() - (int) ( $item['t'] ?? 0 ) >= HOUR_IN_SECONDS ) {
				continue;
			}

			$email = (string) ( $item['e'] ?? '' );
			$phone = (string) ( $item['p'] ?? '' );

			if ( ( '' !== $email && false !== strpos( $text, $email ) ) || ( '' === $email && '' !== $phone && false !== strpos( $digits, $phone ) ) ) {
				return array( (array) $item['v'], '' !== $email ? $email : $phone );
			}
		}

		return array( array(), '' );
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

		$message  = (string) ( $mail['message'] ?? '' );
		$subject  = (string) ( $mail['subject'] ?? '' );
		$has_tags = false !== strpos( $message . $subject, '{dealroot_' ) || false !== strpos( $message . $subject, '[dealroot_' );

		if ( ! $has_tags && ! Settings::get( 'mail_source' ) ) {
			return $mail;
		}

		$values  = Form_Fields::values();
		$visitor = '';

		// A notification sent later, without the visitor's request: the source kept at the submission.
		if ( empty( $values['dealroot_attribution'] ) ) {
			list( $values, $visitor ) = self::recall( $mail );
		}

		if ( ! $has_tags ) {
			return $this->add_source( $mail, $values, $visitor );
		}

		$is_html = $this->is_html( $mail );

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
	 * @param array  $mail    wp_mail() arguments.
	 * @param array  $values  Values of the tags.
	 * @param string $visitor Address or phone number of the visitor, when the source was kept from
	 *                        an earlier request; empty during the submission itself.
	 * @return array
	 */
	private function add_source( array $mail, array $values, $visitor ) {
		$summary = (string) ( $values['dealroot_attribution'] ?? '' );

		if ( '' === $summary || self::$placed || self::$shop ) {
			return $mail;
		}

		if ( '' === $visitor ? ! $this->is_form_mail( $mail ) : $this->is_to( $mail, $visitor ) ) {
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

		if ( in_array( $script, array( 'wp-login.php', 'wp-comments-post.php', 'wp-signup.php', 'wp-activate.php' ), true ) || self::$shop || ( is_admin() && ! wp_doing_ajax() ) ) {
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
	 * Whether the email goes to the given address.
	 *
	 * @param array  $mail    wp_mail() arguments.
	 * @param string $address Email address.
	 * @return bool
	 */
	private function is_to( array $mail, $address ) {
		$to = is_array( $mail['to'] ?? '' ) ? implode( ',', $mail['to'] ) : (string) ( $mail['to'] ?? '' );

		return false !== stripos( $to, (string) $address );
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
