<?php
/**
 * The week as a voice message.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Every Monday, after the week in a few sentences, Telegram gets the same week read aloud: how
 * many enquiries and sales, which channel paid off and which did not, who still waits for an
 * answer and what to do next. Something to listen to on the way to work. The owner can answer
 * by voice too, as to every message of the bot.
 *
 * The text is written here from the same facts as the written week, in the language of the
 * team; Dealroot Cloud reads it aloud on its own server and keeps neither text nor audio.
 */
class Voice_Report {

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_post_dealroot_test_voice', array( __CLASS__, 'handle_test' ) );
	}

	/**
	 * Whether the week goes out as a voice message too.
	 *
	 * @return bool
	 */
	public static function wanted() {
		return Settings::get( 'telegram_voice' ) && Notifier::telegram_ready() && Ai::enabled();
	}

	/**
	 * What is read aloud, in the language of the team.
	 *
	 * @return string Plain text.
	 */
	public static function script() {
		$switched = function_exists( 'switch_to_locale' ) && switch_to_locale( Ai::team_locale() );
		$coach    = Ai_Coach::current( '', DAY_IN_SECONDS );
		$parts    = array(
			/* translators: %s: site name */
			sprintf( __( 'Good morning. Here is your week at %s.', 'dealroot' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
		);

		foreach ( Insights::week() as $item ) {
			$parts[] = self::sentence( (string) $item['text'] );
		}

		if ( ! empty( $coach['advice'] ) ) {
			$parts[] = self::sentence( (string) $coach['advice'] );

			if ( '' !== (string) ( $coach['focus'] ?? '' ) ) {
				/* translators: %s: what to do next */
				$parts[] = self::sentence( sprintf( __( 'Worth doing this week: %s', 'dealroot' ), (string) $coach['focus'] ) );
			}
		}

		$compared = Benchmarks::sentence();

		if ( '' !== $compared ) {
			$parts[] = $compared;
		}

		$parts[] = __( 'Have a good week.', 'dealroot' );

		if ( $switched ) {
			restore_previous_locale();
		}

		return implode( "\n", array_filter( $parts ) );
	}

	/**
	 * A sentence that ends like one, so the voice pauses after it.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function sentence( $text ) {
		$text = trim( wp_strip_all_tags( $text ) );

		return '' === $text || preg_match( '/[.!?…]$/u', $text ) ? $text : $text . '.';
	}

	/**
	 * Reads the week aloud and sends it to Telegram.
	 *
	 * @return true|\WP_Error
	 */
	public static function send() {
		$text = self::script();
		$lang = substr( Ai::team_locale(), 0, 2 );

		/* translators: %s: site name */
		$caption = sprintf( __( 'Your week at %s, to listen to', 'dealroot' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );

		// The Dealroot bot reads and sends in one go.
		if ( Telegram_Relay::linked() ) {
			$sent = Ai::cloud(
				'POST',
				'/v1/telegram/voice',
				array(
					'text'    => $text,
					'lang'    => $lang,
					'caption' => $caption,
				),
				90
			);

			return is_wp_error( $sent ) ? $sent : true;
		}

		$spoken = Ai::cloud(
			'POST',
			'/v1/ai/speak',
			array(
				'text' => $text,
				'lang' => $lang,
			),
			90
		);

		if ( is_wp_error( $spoken ) ) {
			return $spoken;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The audio comes as base64 in JSON.
		$audio = base64_decode( (string) ( $spoken['audio'] ?? '' ), true );

		if ( false === $audio || '' === $audio ) {
			return new \WP_Error( 'dealroot_voice', __( 'The voice message could not be made. Please try again later.', 'dealroot' ) );
		}

		return self::upload( $audio, $caption );
	}

	/**
	 * Sends a voice message with a bot of one's own.
	 *
	 * @param string $audio   Ogg Opus.
	 * @param string $caption Caption.
	 * @return true|\WP_Error
	 */
	private static function upload( $audio, $caption ) {
		$token    = (string) Settings::get( 'telegram_token' );
		$boundary = 'dealroot' . wp_generate_password( 20, false );
		$body     = '';

		foreach (
			array(
				'chat_id' => (string) Settings::get( 'telegram_chat_id' ),
				'caption' => $caption,
			) as $name => $value
		) {
			$body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"" . $name . "\"\r\n\r\n" . $value . "\r\n";
		}

		$body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"voice\"; filename=\"week.ogg\"\r\nContent-Type: audio/ogg\r\n\r\n" . $audio . "\r\n--" . $boundary . "--\r\n";

		$response = wp_remote_post(
			'https://api.telegram.org/bot' . $token . '/sendVoice',
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return empty( $result['ok'] ) ? new \WP_Error( 'dealroot_voice', (string) ( $result['description'] ?? __( 'Unknown Telegram error.', 'dealroot' ) ) ) : true;
	}

	/**
	 * Sends the voice report now, from the settings.
	 */
	public static function handle_test() {
		check_admin_referer( 'dealroot_test_voice' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'dealroot' ), 403 );
		}

		$result = Ai::enabled() ? self::send() : new \WP_Error( 'dealroot_voice', __( 'Turn on the AI assistant first: it writes and reads the week.', 'dealroot' ) );
		$args   = array( 'page' => Admin\Admin::SETTINGS_PAGE );

		if ( is_wp_error( $result ) ) {
			set_transient( 'dealroot_telegram_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
			$args['telegram'] = 'error';
		} else {
			$args['telegram'] = 'ok';
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
