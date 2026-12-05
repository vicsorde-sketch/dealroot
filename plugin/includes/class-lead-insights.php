<?php
/**
 * What the history of the site says about a lead.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Three things counted from the leads of the site, without the language model:
 *
 * - The customer: earlier enquiries of the same person and what they bought.
 * - Similar enquiries: how often enquiries about the same topic were won, for how much, and
 *   whether a quick answer made a difference.
 * - A reminder in Telegram when a promising enquiry still waits for an answer after half an hour.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Lead_Insights {

	const REMIND_HOOK = 'dealroot_remind_waiting';

	/**
	 * Minutes a promising enquiry may wait before the reminder.
	 */
	const REMIND_MINUTES = 30;

	/**
	 * Decided similar enquiries before their numbers are shown.
	 */
	const MIN_SIMILAR = 3;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'dealroot_lead_created', array( $this, 'queue_reminder' ), 25, 2 );
		add_action( self::REMIND_HOOK, array( __CLASS__, 'remind' ) );
	}

	/**
	 * Earlier enquiries of the same person and what they bought.
	 *
	 * @param object $lead Lead.
	 * @return array{leads: int, won: int, revenue: array<string, float>, since: string, topics: string[]}|null
	 */
	public static function customer( $lead ) {
		$related = array_filter(
			Leads::related( $lead ),
			static function ( $other ) {
				return 'spam' !== $other->status;
			}
		);

		if ( ! $related ) {
			return null;
		}

		$customer = array(
			'leads'   => count( $related ),
			'won'     => 0,
			'revenue' => array(),
			'since'   => '',
			'topics'  => array(),
		);

		foreach ( $related as $other ) {
			$customer['since'] = '' === $customer['since'] || $other->created_at < $customer['since'] ? $other->created_at : $customer['since'];

			if ( 'won' !== $other->status ) {
				continue;
			}

			++$customer['won'];
			$currency = '' !== (string) $other->currency ? (string) $other->currency : (string) Settings::get( 'currency' );

			$customer['revenue'][ $currency ] = ( $customer['revenue'][ $currency ] ?? 0 ) + (float) $other->value;
		}

		$ids = array_map( 'intval', wp_list_pluck( $related, 'id' ) );

		if ( $ids ) {
			global $wpdb;

			$topics = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT ai_topics FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND status = 'won' AND ai_topics <> '' ORDER BY id DESC LIMIT 3", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One placeholder per ID.
					array_merge( array( Installer::table() ), $ids )
				)
			);

			foreach ( (array) $topics as $row ) {
				$customer['topics'][] = (string) explode( '|', (string) $row )[0];
			}

			$customer['topics'] = array_values( array_unique( array_filter( $customer['topics'], 'strlen' ) ) );
		}

		return $customer;
	}

	/**
	 * The customer in one line, e.g. "3rd enquiry, bought twice for €640".
	 *
	 * @param array $customer Result of customer().
	 * @return string
	 */
	public static function customer_line( array $customer ) {
		if ( $customer['won'] ) {
			return sprintf(
				/* translators: 1: number of earlier enquiries, 2: number of purchases, 3: amount */
				_n( 'Returning customer: %1$s earlier enquiry, bought %2$s times for %3$s.', 'Returning customer: %1$s earlier enquiries, bought %2$s times for %3$s.', $customer['leads'], 'dealroot' ),
				number_format_i18n( $customer['leads'] ),
				number_format_i18n( $customer['won'] ),
				Admin\Format::money_list( $customer['revenue'] )
			);
		}

		/* translators: %s: number of earlier enquiries */
		return sprintf( _n( 'Asked before: %s earlier enquiry, nothing bought yet.', 'Asked before: %s earlier enquiries, nothing bought yet.', $customer['leads'], 'dealroot' ), number_format_i18n( $customer['leads'] ) );
	}

	/**
	 * The customer for the language model, in English, without names or amounts that are not needed.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function customer_hint( $lead ) {
		$customer = self::customer( $lead );

		if ( ! $customer ) {
			return '';
		}

		if ( ! $customer['won'] ) {
			return sprintf( 'Asked before (%d earlier enquiries), has not bought yet.', $customer['leads'] );
		}

		return sprintf(
			'Returning customer: bought %d times before%s.',
			$customer['won'],
			$customer['topics'] ? ' (' . implode( ', ', $customer['topics'] ) . ')' : ''
		);
	}

	/**
	 * Enquiries about the same topic in the last year: how many were won, for how much, and how
	 * often when answered within an hour.
	 *
	 * @param object $lead Lead.
	 * @return array|null topic, decided, won, low, high, currency, fast, slow.
	 */
	public static function similar( $lead ) {
		global $wpdb;

		$topic = (string) explode( '|', (string) ( $lead->ai_topics ?? '' ) )[0];

		if ( '' === $topic ) {
			return null;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, value, currency, created_at, contacted_at, updated_at FROM %i
				WHERE id <> %d AND status <> 'spam' AND created_at >= %s AND CONCAT('|', ai_topics, '|') LIKE %s
				ORDER BY id DESC LIMIT 1000",
				Installer::table(),
				(int) $lead->id,
				gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ),
				'%|' . $wpdb->esc_like( $topic ) . '|%'
			)
		);

		$currency = (string) Settings::get( 'currency' );
		$cutoff   = time() - 45 * DAY_IN_SECONDS;
		$result   = array(
			'topic'    => $topic,
			'decided'  => 0,
			'won'      => 0,
			'low'      => null,
			'high'     => null,
			'currency' => $currency,
			'fast'     => array( 0, 0 ),
			'slow'     => array( 0, 0 ),
		);
		$values   = array();

		foreach ( (array) $rows as $row ) {
			$won = 'won' === $row->status;

			// Open enquiries only count once they had time to be decided.
			if ( ! $won && 'lost' !== $row->status && strtotime( $row->updated_at . ' UTC' ) > $cutoff ) {
				continue;
			}

			++$result['decided'];
			$result['won'] += $won ? 1 : 0;

			if ( $won && null !== $row->value && (float) $row->value > 0 && ( '' === (string) $row->currency || $row->currency === $currency ) ) {
				$values[] = (float) $row->value;
			}

			if ( ! empty( $row->contacted_at ) ) {
				$key = strtotime( $row->contacted_at . ' UTC' ) - strtotime( $row->created_at . ' UTC' ) <= HOUR_IN_SECONDS ? 'fast' : 'slow';

				++$result[ $key ][1];
				$result[ $key ][0] += $won ? 1 : 0;
			}
		}

		if ( $result['decided'] < self::MIN_SIMILAR ) {
			return null;
		}

		// The middle half of the won deals, so one very large deal does not stretch the range.
		if ( $values ) {
			sort( $values );
			$result['low']  = $values[ (int) floor( ( count( $values ) - 1 ) * 0.25 ) ];
			$result['high'] = $values[ (int) ceil( ( count( $values ) - 1 ) * 0.75 ) ];
		}

		return $result;
	}

	/**
	 * Whether an enquiry looks promising: urgent, an order, a named budget, or a customer who
	 * bought before.
	 *
	 * @param object $lead Lead.
	 * @return bool
	 */
	public static function promising( $lead ) {
		if ( 'spam' === $lead->status || in_array( (string) ( $lead->ai_kind ?? '' ), array( 'spam', 'job' ), true ) || ! empty( $lead->ai_abusive ) || '' !== (string) ( $lead->privacy_request ?? '' ) ) {
			return false;
		}

		$customer  = self::customer( $lead );
		$promising = ! empty( $lead->ai_urgent ) || 'order' === ( $lead->ai_kind ?? '' ) || ( null !== ( $lead->ai_budget ?? null ) && (float) $lead->ai_budget > 0 ) || ( $customer && $customer['won'] );

		/**
		 * Filters whether an enquiry is promising enough to remind of it.
		 *
		 * @param bool   $promising Whether it is.
		 * @param object $lead      Lead.
		 */
		return (bool) apply_filters( 'dealroot_lead_is_promising', $promising, $lead );
	}

	/**
	 * Queues the reminder half an hour after a new lead.
	 *
	 * @param int   $lead_id Lead ID.
	 * @param array $data    Stored values.
	 */
	public function queue_reminder( $lead_id, $data = array() ) {
		if ( ! Settings::get( 'remind_waiting' ) || Away::active() || ! Notifier::telegram_ready() || in_array( $data['form_plugin'] ?? '', array( 'manual', 'woocommerce' ), true ) ) {
			return;
		}

		wp_schedule_single_event( time() + self::REMIND_MINUTES * MINUTE_IN_SECONDS, self::REMIND_HOOK, array( (int) $lead_id ) );
	}

	/**
	 * Reminds in Telegram of a promising enquiry nobody answered yet.
	 *
	 * @param int $lead_id Lead ID.
	 * @return bool Whether a reminder was sent.
	 */
	public static function remind( $lead_id ) {
		$lead = Leads::get( (int) $lead_id );

		if ( ! $lead || 'new' !== $lead->status || ! empty( $lead->contacted_at ) || ! Notifier::telegram_ready() || ! self::promising( $lead ) ) {
			return false;
		}

		$esc     = static function ( $text ) {
			return htmlspecialchars( (string) $text, ENT_NOQUOTES, 'UTF-8' );
		};
		$minutes = max( 1, (int) round( ( time() - strtotime( $lead->created_at . ' UTC' ) ) / MINUTE_IN_SECONDS ) );
		$name    = '' !== trim( (string) $lead->name ) ? $lead->name : $lead->email;
		$lines   = array(
			/* translators: 1: name of the person, 2: minutes */
			'<b>' . $esc( sprintf( _n( '%1$s has been waiting %2$s minute for an answer', '%1$s has been waiting %2$s minutes for an answer', $minutes, 'dealroot' ), $name, number_format_i18n( $minutes ) ) ) . '</b>',
		);

		if ( '' !== (string) ( $lead->ai_summary ?? '' ) ) {
			$lines[] = $esc( $lead->ai_summary );
		}

		if ( null !== ( $lead->ai_budget ?? null ) ) {
			$lines[] = $esc( __( 'Budget', 'dealroot' ) ) . ': <b>' . $esc( Admin\Format::money( (float) $lead->ai_budget, (string) $lead->ai_currency ) ) . '</b>';
		}

		$customer = self::customer( $lead );
		if ( $customer ) {
			$lines[] = $esc( self::customer_line( $customer ) );
		}

		$speed = Ai_Coach::speed();
		if ( $speed ) {
			$lines[] = '';
			$lines[] = '<i>' . $esc(
				sprintf(
					/* translators: 1: share of enquiries won, 2: share of enquiries won */
					__( 'Here, %1$s of the enquiries answered within an hour became customers, against %2$s of those answered later.', 'dealroot' ),
					number_format_i18n( $speed['fast'] * 100 ) . ' %',
					number_format_i18n( $speed['slow'] * 100 ) . ' %'
				)
			) . '</i>';
		}

		$lines[] = '';
		$lines[] = '<a href="' . esc_url( admin_url( 'admin.php?page=dealroot&lead=' . (int) $lead->id ) ) . '">' . $esc( __( 'Open lead', 'dealroot' ) ) . '</a>';

		return true === Notifier::send_telegram( Settings::get( 'telegram_token' ), Settings::get( 'telegram_chat_id' ), implode( "\n", $lines ), Telegram_Bot::lead_buttons( $lead ) );
	}
}
