<?php
/**
 * An alarm when the forms of the site seem broken.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Notices what a business often does not see for weeks, e.g. after an update of a plugin:
 *
 * - Visitors come as usual, but no enquiry arrived for three days.
 * - Visitors start a form and press send, but no lead is stored.
 * - Visitors start forms, but nobody sends one any more.
 * - The site cannot send emails, so form notifications get lost too.
 *
 * Each problem is told once in Telegram, or by email when Telegram is not set up, and shown under
 * "Needs your attention" while it lasts. Counted from the numbers of the site, without the AI.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Form_Alarm {

	const HOOK        = 'dealroot_form_alarm';
	const OPTION      = 'dealroot_form_alarm';
	const MAIL_OPTION = 'dealroot_mail_state';

	/**
	 * Days without enquiries before the alarm.
	 */
	const QUIET_DAYS = 3;

	/**
	 * Days between two alarms about the same problem.
	 */
	const REPEAT_DAYS = 3;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::HOOK, array( __CLASS__, 'check' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_failed' ) );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'mail_sent' ) );
		add_filter( 'dealroot_attention_items', array( __CLASS__, 'attention' ), 5 );
	}

	/**
	 * Looks twice a day.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', self::HOOK );
		}
	}

	/**
	 * An email of the site could not be sent.
	 *
	 * @param \WP_Error $error Error of wp_mail().
	 */
	public static function mail_failed( $error ) {
		$state = self::mail_state();

		update_option(
			self::MAIL_OPTION,
			array(
				'failed'  => time(),
				'count'   => $state['count'] + 1,
				'message' => mb_substr( is_wp_error( $error ) ? $error->get_error_message() : '', 0, 200 ),
				'sent'    => $state['sent'],
			),
			false
		);
	}

	/**
	 * An email of the site was sent.
	 */
	public static function mail_sent() {
		$state = self::mail_state();

		// Written once per hour at most, not for every email.
		if ( $state['sent'] < time() - HOUR_IN_SECONDS || $state['count'] ) {
			update_option(
				self::MAIL_OPTION,
				array(
					'failed'  => $state['failed'],
					'count'   => 0,
					'message' => '',
					'sent'    => time(),
				),
				false
			);
		}
	}

	/**
	 * Failures and the last success of sending emails.
	 *
	 * @return array{failed: int, count: int, message: string, sent: int}
	 */
	private static function mail_state() {
		$state = get_option( self::MAIL_OPTION, array() );

		return array(
			'failed'  => (int) ( $state['failed'] ?? 0 ),
			'count'   => (int) ( $state['count'] ?? 0 ),
			'message' => (string) ( $state['message'] ?? '' ),
			'sent'    => (int) ( $state['sent'] ?? 0 ),
		);
	}

	/**
	 * Current problems.
	 *
	 * @param int|null $now Time, for tests.
	 * @return array<string, array{title: string, text: string}>
	 */
	public static function problems( $now = null ) {
		global $wpdb;

		$now      = $now ?? time();
		$problems = array();
		$leads    = Installer::table();
		$day      = static function ( $days ) use ( $now ) {
			return gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
		};
		$date     = static function ( $days ) use ( $now ) {
			return gmdate( 'Y-m-d', $now - $days * DAY_IN_SECONDS );
		};

		$count = static function ( $from, $to ) use ( $wpdb, $leads ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i WHERE status <> 'spam' AND form_plugin NOT IN ('manual', 'woocommerce') AND created_at >= %s AND created_at < %s",
					$leads,
					$from,
					$to
				)
			);
		};

		$recent = $count( $day( self::QUIET_DAYS ), $day( 0 ) );
		$usual  = $count( $day( 31 ), $day( self::QUIET_DAYS ) ) / 28;

		// No enquiry for days, where at least one a day is usual.
		if ( 0 === $recent && $usual >= 1 ) {
			$visits_now    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(visits), 0) FROM %i WHERE day >= %s', Installer::visits_table(), $date( self::QUIET_DAYS ) ) );
			$visits_before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(visits), 0) FROM %i WHERE day >= %s AND day < %s', Installer::visits_table(), $date( 31 ), $date( self::QUIET_DAYS ) ) );
			$visits_usual  = $visits_before / 28 * self::QUIET_DAYS;

			// Without counted visits, only a site that usually gets two a day is sure enough.
			if ( ( $visits_usual > 0 && $visits_now >= 0.5 * $visits_usual ) || ( 0 === $visits_before && $usual >= 2 ) ) {
				$problems['no_leads'] = array(
					/* translators: %s: number of days */
					'title' => sprintf( __( 'No enquiry for %s days, while visitors come as usual', 'dealroot' ), number_format_i18n( self::QUIET_DAYS ) ),
					'text'  => sprintf(
						/* translators: %s: number of enquiries */
						__( 'Usually about %s enquiries a day arrive. Send a test enquiry through your form now: if it does not arrive, the form or its plugin is broken, often after an update.', 'dealroot' ),
						number_format_i18n( $usual, $usual < 10 ? 1 : 0 )
					),
				);
			}
		}

		// Sent in the browser, but nothing stored.
		$forms       = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(starts), 0) AS starts, COALESCE(SUM(sent), 0) AS sent FROM %i WHERE field = '' AND day >= %s",
				Installer::forms_table(),
				$date( 2 )
			)
		);
		$sent_before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(sent), 0) FROM %i WHERE field = '' AND day >= %s AND day < %s", Installer::forms_table(), $date( 30 ), $date( 2 ) ) );
		$stored      = $count( $day( 2 ), $day( 0 ) );

		if ( $forms && (int) $forms->sent >= 5 && 0 === $stored ) {
			$problems['not_stored'] = array(
				'title' => __( 'Visitors send your form, but no enquiry arrives', 'dealroot' ),
				'text'  => sprintf(
					/* translators: %s: number of forms sent */
					__( 'In the last two days, visitors pressed send %s times, but no enquiry was stored. The form plugin may show an error after sending, or it was changed. Send a test enquiry and check the Forms screen of Dealroot.', 'dealroot' ),
					number_format_i18n( (int) $forms->sent )
				),
			);
		} elseif ( $forms && (int) $forms->starts >= 8 && 0 === (int) $forms->sent && $sent_before > 0 ) {
			// Started, but not sent any more.
			$problems['not_sent'] = array(
				'title' => __( 'Visitors start your forms, but nobody sends one', 'dealroot' ),
				'text'  => sprintf(
					/* translators: %s: number of forms started */
					__( 'In the last two days, %s visitors started a form and none sent it, while earlier some did. Perhaps the send button, a captcha or a required field no longer works. Try the form yourself, also on a phone.', 'dealroot' ),
					number_format_i18n( (int) $forms->starts )
				),
			);
		}

		$mail = self::mail_state();

		if ( $mail['count'] > 0 && $mail['failed'] > $now - DAY_IN_SECONDS && $mail['failed'] > $mail['sent'] ) {
			$problems['mail'] = array(
				'title' => __( 'Your site cannot send emails', 'dealroot' ),
				'text'  => trim(
					__( 'Emails of the site failed, so the notifications of your form plugin may get lost too. Install an SMTP plugin that sends through your email provider.', 'dealroot' )
					. ( '' !== $mail['message'] ? ' (' . $mail['message'] . ')' : '' )
				),
			);
		}

		/**
		 * Filters the problems of the forms.
		 *
		 * @param array $problems Key => title, text.
		 */
		return (array) apply_filters( 'dealroot_form_problems', $problems );
	}

	/**
	 * Tells each new problem once.
	 *
	 * @return string[] Keys of the problems told.
	 */
	public static function check() {
		if ( ! Settings::get( 'form_alarm' ) ) {
			return array();
		}

		$told = (array) get_option( self::OPTION, array() );
		$new  = array();

		$problems = Ai::in_locale( Ai::team_locale(), array( self::class, 'problems' ) );

		foreach ( $problems as $key => $problem ) {
			if ( (int) ( $told[ $key ] ?? 0 ) > time() - self::REPEAT_DAYS * DAY_IN_SECONDS ) {
				continue;
			}

			if ( Ai::in_locale( Ai::team_locale(), fn() => self::tell( $key, $problem ) ) ) {
				$told[ $key ] = time();
				$new[]        = $key;
			}
		}

		update_option( self::OPTION, $told, false );

		return $new;
	}

	/**
	 * Sends one problem to Telegram, or by email.
	 *
	 * @param string $key     Problem.
	 * @param array  $problem Title and text.
	 * @return bool
	 */
	private static function tell( $key, array $problem ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		if ( Notifier::telegram_ready() ) {
			$text = '⚠️ <b>' . esc_html( $problem['title'] ) . '</b> – ' . esc_html( $site ) . "\n\n" . esc_html( $problem['text'] )
				. "\n\n" . '<a href="' . esc_url( admin_url( 'admin.php?page=dealroot' ) ) . '">' . esc_html__( 'Open Dealroot', 'dealroot' ) . '</a>';

			return true === Notifier::send_telegram( Settings::get( 'telegram_token' ), Settings::get( 'telegram_chat_id' ), $text );
		}

		// An email about failing emails would not arrive either.
		if ( 'mail' === $key ) {
			return false;
		}

		return Mail::owner(
			Digest::recipients(),
			/* translators: 1: problem, 2: site name */
			sprintf( __( '%1$s – %2$s', 'dealroot' ), $problem['title'], $site ),
			array(
				'title'  => '⚠️ ' . $problem['title'],
				'text'   => $problem['text'],
				'button' => array(
					'url'   => admin_url( 'admin.php?page=dealroot' ),
					'label' => __( 'Open Dealroot', 'dealroot' ),
				),
			)
		);
	}

	/**
	 * The problems under "Needs your attention".
	 *
	 * @param array[] $items Items.
	 * @return array[]
	 */
	public static function attention( $items ) {
		foreach ( self::problems() as $key => $problem ) {
			array_unshift(
				$items,
				array(
					'tone'   => 'alert',
					'title'  => $problem['title'],
					'text'   => $problem['text'],
					'url'    => 'mail' === $key ? admin_url( 'plugin-install.php?s=smtp&tab=search&type=term' ) : admin_url( 'admin.php?page=dealroot-forms' ),
					'action' => 'mail' === $key ? __( 'Find an SMTP plugin', 'dealroot' ) : __( 'Check forms', 'dealroot' ),
				)
			);
		}

		return $items;
	}
}
