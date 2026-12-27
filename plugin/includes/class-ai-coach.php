<?php
/**
 * Advice for the week.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the facts of the week into two or three sentences of advice and one thing to do next.
 * The facts are worked out from the data of the site, as for "Your week in short", plus how much
 * a quick answer is worth here; the assistant only puts them into words.
 */
class Ai_Coach {

	const OPTION = 'dealroot_ai_coach';
	const HOOK   = 'dealroot_ai_coach';

	/**
	 * Days the advice stays.
	 */
	const KEEP_DAYS = 6;

	/**
	 * Decided enquiries on each side before the worth of a quick answer is a fact.
	 */
	const MIN_SPEED = 5;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( self::HOOK, array( __CLASS__, 'refresh' ), 10, 1 );

		// The advice speaks about leads, so it goes with them when they are deleted.
		add_action( 'dealroot_leads_deleted', array( __CLASS__, 'forget' ) );
	}

	/**
	 * Drops the advice in every language; it is written again from the leads that are left.
	 */
	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * Drops the advice in one language.
	 *
	 * @param string $lang Language code.
	 */
	private static function forget_lang( $lang ) {
		$all = get_option( self::OPTION, array() );

		if ( is_array( $all ) && isset( $all['by_lang'][ $lang ] ) ) {
			unset( $all['by_lang'][ $lang ] );
			update_option( self::OPTION, $all, false );
		}
	}

	/**
	 * Language of the advice: the one asked for, otherwise the language of the team.
	 *
	 * @param string $lang Language code, '' for the language of the team.
	 * @return string
	 */
	private static function lang( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );

		return preg_match( '/^[a-z]{2}$/', $lang ) ? $lang : strtolower( substr( Ai::team_locale(), 0, 2 ) );
	}

	/**
	 * The advice in a language, when it is recent. An older one, or one in another language,
	 * is written again in the background.
	 *
	 * @param string     $lang    Language code, e.g. the one of the screen; '' for the language of the team.
	 * @param int        $max_age Oldest advice to return, in seconds; 0 for the usual age.
	 * @param array|null $week    The facts of the week as Insights::week() gives them, when the
	 *                            caller has them: advice written before a lead was won or added
	 *                            would contradict them, so it is not shown but written again.
	 * @return array{advice: string, focus: string, time: int}|null
	 */
	public static function current( $lang = '', $max_age = 0, $week = null ) {
		if ( ! Ai::enabled() ) {
			return null;
		}

		$lang   = self::lang( $lang );
		$all    = get_option( self::OPTION, array() );
		$stored = is_array( $all ) && isset( $all['by_lang'][ $lang ] ) && is_array( $all['by_lang'][ $lang ] ) ? $all['by_lang'][ $lang ] : array();
		$fresh  = (int) ( $stored['time'] ?? 0 ) > time() - self::KEEP_DAYS * DAY_IN_SECONDS;
		$stale  = is_array( $week ) && isset( $stored['advice'] ) && self::fingerprint( $week ) !== (string) ( $stored['facts'] ?? '' );

		// New numbers are written about at most once an hour, so that a busy day costs few requests.
		if ( $stale && (int) ( $stored['time'] ?? 0 ) > time() - HOUR_IN_SECONDS ) {
			$stale = false;
		}

		if ( ( ! $fresh || $stale ) && ! wp_next_scheduled( self::HOOK, array( $lang ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( $lang ) );
		}

		$oldest = time() - ( $max_age > 0 ? (int) $max_age : 2 * self::KEEP_DAYS * DAY_IN_SECONDS );

		if ( $stale || '' === (string) ( $stored['advice'] ?? '' ) || (int) ( $stored['time'] ?? 0 ) < $oldest ) {
			return null;
		}

		return array(
			'advice' => (string) $stored['advice'],
			'focus'  => (string) ( $stored['focus'] ?? '' ),
			'time'   => (int) $stored['time'],
		);
	}

	/**
	 * Writes the advice from the facts of the last seven days, in one language.
	 *
	 * @param string $lang Language code, '' for the language of the team.
	 * @return bool
	 */
	public static function refresh( $lang = '' ) {
		$lang   = self::lang( $lang );
		$locale = Ai::locale_for( $lang );
		$facts  = Ai::in_locale( '' !== $locale ? $locale : Ai::team_locale(), array( __CLASS__, 'facts' ) );

		// Too little happened for advice: an older one would speak about a week that is over.
		if ( count( $facts ) < 2 ) {
			self::forget_lang( $lang );
			return false;
		}

		$result = Ai::ask(
			'coach',
			array(
				'facts'    => $facts,
				'audience' => 'owner',
				'business' => Ai::business(),
				'lang'     => $lang,
			),
			120
		);

		if ( is_wp_error( $result ) ) {
			return false;
		}

		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) && isset( $all['by_lang'] ) && is_array( $all['by_lang'] ) ? $all : array( 'by_lang' => array() );

		$all['by_lang'][ $lang ] = array(
			'advice' => sanitize_textarea_field( (string) ( $result['advice'] ?? '' ) ),
			'focus'  => sanitize_text_field( (string) ( $result['focus'] ?? '' ) ),
			'time'   => time(),
			'facts'  => self::fingerprint( Insights::week( false ) ),
		);

		update_option( self::OPTION, $all, false );

		return true;
	}

	/**
	 * The numbers of the leads and customers of the week, whatever the language they are
	 * written in: when they change, the advice is out of date.
	 *
	 * @param array $week Items of Insights::week().
	 * @return string
	 */
	private static function fingerprint( array $week ) {
		$numbers = array();

		foreach ( $week as $item ) {
			if ( in_array( $item['key'] ?? '', array( 'leads', 'won' ), true ) ) {
				$numbers[] = $item['key'] . ':' . preg_replace( '/\D+/', '', (string) $item['text'] );
			}
		}

		sort( $numbers );

		return md5( implode( '|', $numbers ) );
	}

	/**
	 * Facts of the week, in the language of the texts loaded.
	 *
	 * @return string[]
	 */
	public static function facts() {
		$facts = wp_list_pluck( Insights::week(), 'text' );
		$speed = self::speed();

		if ( $speed ) {
			$facts[] = sprintf(
				/* translators: 1: share of enquiries won, 2: share of enquiries won */
				__( 'Over the last six months, %1$s of the enquiries answered within an hour became customers, but only %2$s of those answered later.', 'dealroot' ),
				number_format_i18n( $speed['fast'] * 100 ) . ' %',
				number_format_i18n( $speed['slow'] * 100 ) . ' %'
			);
		}

		/**
		 * Filters the facts the advice of the week is written from.
		 *
		 * @param string[] $facts Facts, in the language of the site.
		 */
		$facts = (array) apply_filters( 'dealroot_coach_facts', $facts );

		return array_values( array_slice( array_filter( array_map( 'strval', $facts ), 'strlen' ), 0, 12 ) );
	}

	/**
	 * Share of enquiries won when answered within an hour and when answered later.
	 *
	 * @return array{fast: float, slow: float}|null
	 */
	public static function speed() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT created_at, contacted_at, status FROM %i
				WHERE contacted_at IS NOT NULL AND form_plugin NOT IN ('manual', 'woocommerce', 'order') AND ai_kind NOT IN ('order', 'spam', 'job') AND status IN ('won', 'lost', 'contacted', 'qualified')
					AND created_at >= %s AND created_at < %s",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS )
			)
		);

		$groups = array(
			'fast' => array( 0, 0 ),
			'slow' => array( 0, 0 ),
		);

		foreach ( (array) $rows as $row ) {
			$key = strtotime( $row->contacted_at . ' UTC' ) - strtotime( $row->created_at . ' UTC' ) <= HOUR_IN_SECONDS ? 'fast' : 'slow';

			++$groups[ $key ][1];

			if ( 'won' === $row->status ) {
				++$groups[ $key ][0];
			}
		}

		if ( $groups['fast'][1] < self::MIN_SPEED || $groups['slow'][1] < self::MIN_SPEED ) {
			return null;
		}

		$fast = $groups['fast'][0] / $groups['fast'][1];
		$slow = $groups['slow'][0] / $groups['slow'][1];

		// Only worth saying when answering quickly clearly paid off.
		return $fast > $slow * 1.2 ? array(
			'fast' => $fast,
			'slow' => $slow,
		) : null;
	}
}
