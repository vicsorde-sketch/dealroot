<?php
/**
 * The morning message in Telegram.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * At 8:00 in the time zone of the site: what came in since the morning before, which enquiries
 * look promising, which still wait for an answer and what was won yesterday. Counted from the
 * leads, without the language model. Nothing is sent on a morning with nothing to say.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Morning {

	const HOOK = 'dealroot_morning';

	/**
	 * Promising enquiries named in the message.
	 */
	const SHOW = 3;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'reschedule' ) );
	}

	/**
	 * Schedules the next morning at 8:00 in the time zone of the site.
	 */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK );

		if ( ! Settings::get( 'telegram_morning' ) || ! Notifier::telegram_ready() ) {
			return;
		}

		$next = new \DateTimeImmutable( 'today 08:00', wp_timezone() );

		if ( $next->getTimestamp() <= time() ) {
			$next = $next->modify( '+1 day' );
		}

		wp_schedule_event( $next->getTimestamp(), 'daily', self::HOOK );
	}

	/**
	 * What the morning has to say.
	 *
	 * @param int|null $now Time, for tests.
	 * @return array{new: int, promising: object[], waiting: int, won: int, revenue: array<string, float>}
	 */
	public static function data( $now = null ) {
		global $wpdb;

		$now   = $now ?? time();
		$since = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
		$table = Installer::table();

		$fresh = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE created_at >= %s AND status <> 'spam' AND form_plugin <> 'manual' AND ai_kind NOT IN ('spam', 'job') ORDER BY created_at DESC LIMIT 200",
				$table,
				$since
			)
		);

		$promising = array_values(
			array_filter(
				$fresh,
				static function ( $lead ) {
					return 'new' === $lead->status && 'woocommerce' !== $lead->form_plugin && Lead_Insights::promising( $lead );
				}
			)
		);

		$waiting = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'new' AND contacted_at IS NULL AND form_plugin NOT IN ('manual', 'woocommerce') AND ai_kind NOT IN ('spam', 'job') AND created_at < %s AND created_at >= %s",
				$table,
				$since,
				gmdate( 'Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS )
			)
		);

		$won = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT value, currency FROM %i WHERE status = 'won' AND won_at >= %s AND won_at < %s",
				$table,
				$since,
				gmdate( 'Y-m-d H:i:s', $now )
			)
		);

		$revenue = array();
		foreach ( $won as $row ) {
			if ( null !== $row->value ) {
				$currency             = '' !== (string) $row->currency ? (string) $row->currency : (string) Settings::get( 'currency' );
				$revenue[ $currency ] = ( $revenue[ $currency ] ?? 0 ) + (float) $row->value;
			}
		}

		return array(
			'new'       => count( $fresh ),
			'promising' => $promising,
			'waiting'   => $waiting,
			'won'       => count( $won ),
			'revenue'   => array_filter( $revenue ),
		);
	}

	/**
	 * The message, or "" when there is nothing to say.
	 *
	 * @param array $data Result of data().
	 * @return string
	 */
	public static function message( array $data ) {
		if ( ! $data['new'] && ! $data['waiting'] && ! $data['won'] ) {
			return '';
		}

		$esc   = static function ( $text ) {
			return htmlspecialchars( (string) $text, ENT_NOQUOTES, 'UTF-8' );
		};
		$lines = array(
			/* translators: %s: site name */
			'<b>' . $esc( sprintf( __( 'Good morning – %s', 'dealroot' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ) . '</b>',
			'',
		);

		if ( $data['new'] ) {
			/* translators: %s: number of enquiries */
			$lines[] = $esc( sprintf( _n( '%s new enquiry since yesterday morning.', '%s new enquiries since yesterday morning.', $data['new'], 'dealroot' ), number_format_i18n( $data['new'] ) ) );
		} else {
			$lines[] = $esc( __( 'No new enquiries since yesterday morning.', 'dealroot' ) );
		}

		if ( $data['promising'] ) {
			$lines[] = '';
			/* translators: %s: number of enquiries */
			$lines[] = '<b>' . $esc( sprintf( _n( '%s looks promising and waits for your answer:', '%s look promising and wait for your answer:', count( $data['promising'] ), 'dealroot' ), number_format_i18n( count( $data['promising'] ) ) ) ) . '</b>';

			foreach ( array_slice( $data['promising'], 0, self::SHOW ) as $lead ) {
				$name  = '' !== trim( (string) $lead->name ) ? $lead->name : $lead->email;
				$about = '' !== (string) $lead->ai_summary ? $lead->ai_summary : $lead->form_name;
				$value = null !== $lead->ai_budget ? ' (' . Admin\Format::money( (float) $lead->ai_budget, (string) $lead->ai_currency ) . ')' : '';

				$lines[] = '• <a href="' . esc_url( admin_url( 'admin.php?page=dealroot&lead=' . (int) $lead->id ) ) . '">' . $esc( $name ) . '</a> – ' . $esc( wp_html_excerpt( (string) $about, 90, '…' ) . $value );
			}
		}

		if ( $data['waiting'] ) {
			$lines[] = '';
			/* translators: %s: number of enquiries */
			$lines[] = $esc( sprintf( _n( '%s enquiry has waited more than a day for an answer.', '%s enquiries have waited more than a day for an answer.', $data['waiting'], 'dealroot' ), number_format_i18n( $data['waiting'] ) ) );
		}

		if ( $data['won'] ) {
			$lines[] = '';
			$lines[] = $data['revenue']
				/* translators: 1: number of deals, 2: amount */
				? $esc( sprintf( _n( 'Won yesterday: %1$s deal worth %2$s.', 'Won yesterday: %1$s deals worth %2$s.', $data['won'], 'dealroot' ), number_format_i18n( $data['won'] ), Admin\Format::money_list( $data['revenue'] ) ) )
				/* translators: %s: number of deals */
				: $esc( sprintf( _n( 'Won yesterday: %s deal.', 'Won yesterday: %s deals.', $data['won'], 'dealroot' ), number_format_i18n( $data['won'] ) ) );
		}

		$lines[] = '';
		$lines[] = '<a href="' . esc_url( admin_url( 'admin.php?page=dealroot-leads&status=new' ) ) . '">' . $esc( __( 'Open new leads', 'dealroot' ) ) . '</a>';

		/**
		 * Filters the morning message in Telegram (HTML subset).
		 *
		 * @param string $text Message.
		 * @param array  $data What it was written from.
		 */
		return (string) apply_filters( 'dealroot_morning_message', implode( "\n", $lines ), $data );
	}

	/**
	 * Sends the message of this morning.
	 *
	 * @return bool Whether a message went out.
	 */
	public static function send() {
		if ( ! Settings::get( 'telegram_morning' ) || Away::active() || ! Notifier::telegram_ready() ) {
			return false;
		}

		$text = self::message( self::data() );

		return '' !== $text && true === Notifier::send_telegram( Settings::get( 'telegram_token' ), Settings::get( 'telegram_chat_id' ), $text );
	}
}
