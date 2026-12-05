<?php
/**
 * Microsoft Clarity session recordings.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Links each lead to the Clarity recording of the visit in which the form was sent.
 *
 * Clarity keeps the visitor and session IDs in its own first-party cookies. The tracker adds
 * the project ID in a session cookie when it finds the Clarity tag on the page.
 */
class Clarity {

	const COOKIE = 'dealroot_clarity';

	const PLAYER = 'https://clarity.microsoft.com/player/';

	/**
	 * Recordings Clarity keeps unless they are marked as favourites.
	 */
	const KEEP_DAYS = 30;

	/**
	 * Recording of the current request, as "project/user/session".
	 *
	 * @return string '' when Clarity does not run on the site or the visitor declined it.
	 */
	public static function from_request() {
		// With a consent setting, only visits the tracker ran on (after consent) are linked.
		if ( 'none' !== Settings::get( 'consent_mode' ) && empty( $_COOKIE[ self::COOKIE ] ) && empty( $_COOKIE[ Attribution::COOKIE ] ) ) {
			return '';
		}

		$user    = self::cookie_id( '_clck' );
		$session = self::cookie_id( '_clsk' );

		if ( '' === $user || '' === $session ) {
			return '';
		}

		$project = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

		return ( self::valid( $project ) ? $project : '' ) . '/' . $user . '/' . $session;
	}

	/**
	 * Address of the recording of a lead.
	 *
	 * @param object $lead Lead.
	 * @return string '' when unknown.
	 */
	public static function url( $lead ) {
		$parts = explode( '/', (string) ( $lead->clarity ?? '' ) );

		if ( 3 !== count( $parts ) || ! self::valid( $parts[0] ) ) {
			return '';
		}

		return self::PLAYER . implode( '/', array_map( 'rawurlencode', $parts ) );
	}

	/**
	 * Whether Clarity recorded the visit of a lead.
	 *
	 * @param object $lead Lead.
	 * @return bool
	 */
	public static function recorded( $lead ) {
		return '' !== (string) ( $lead->clarity ?? '' );
	}

	/**
	 * Whether Clarity has probably deleted the recording.
	 *
	 * @param object $lead Lead.
	 * @return bool
	 */
	public static function expired( $lead ) {
		return strtotime( $lead->created_at . ' UTC' ) < time() - self::KEEP_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * First part of a Clarity cookie, e.g. the visitor ID of "1x2y3z|2|fq1|0|1234".
	 *
	 * @param string $name Cookie name.
	 * @return string
	 */
	private static function cookie_id( $name ) {
		if ( empty( $_COOKIE[ $name ] ) ) {
			return '';
		}

		$value = rawurldecode( sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) );
		$id    = (string) preg_split( '/[|^]/', $value )[0];

		return self::valid( $id ) ? $id : '';
	}

	/**
	 * Clarity IDs are short lowercase letters and digits.
	 *
	 * @param string $id ID.
	 * @return bool
	 */
	private static function valid( $id ) {
		return 1 === preg_match( '/^[a-z0-9]{4,32}$/i', $id );
	}
}
