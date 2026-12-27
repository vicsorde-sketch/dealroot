<?php
/**
 * The clock Dealroot shows its times and days by.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Many sites never set a time zone and run on UTC, the one WordPress starts with: an enquiry
 * sent at 9:15 in Kyiv then shows as 7:15, and "yesterday" ends at 2 at night. Dealroot goes
 * by the site's time zone when one is set, and otherwise by the one of the browser of the
 * administrator, which it learns on the first visit to its screens. The setting of WordPress
 * stays untouched, as other plugins go by it.
 */
class Clock {

	/**
	 * Option with the time zone learned from the browser, and the user it came from.
	 */
	const OPTION = 'dealroot_time_zone';

	/**
	 * Cookie through which the browser tells its time zone.
	 */
	const COOKIE = 'dealroot_zone';

	/**
	 * Time zone for this request.
	 *
	 * @var \DateTimeZone|null
	 */
	private static $zone = null;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_init', array( __CLASS__, 'learn' ) );
		add_action( 'update_option_timezone_string', array( __CLASS__, 'forget' ) );
	}

	/**
	 * The time zone Dealroot goes by.
	 *
	 * @return \DateTimeZone
	 */
	public static function zone() {
		if ( null === self::$zone ) {
			self::$zone = wp_timezone();

			if ( self::site_unset() ) {
				$learned = self::learned();

				if ( $learned ) {
					self::$zone = $learned;
				}
			}
		}

		return self::$zone;
	}

	/**
	 * Name of the time zone, e.g. Europe/Kyiv, or an offset such as +02:00.
	 *
	 * @return string
	 */
	public static function zone_name() {
		return self::zone()->getName();
	}

	/**
	 * A moment in Dealroot's time zone, in a format of date().
	 *
	 * @param string   $format    Format.
	 * @param int|null $timestamp Unix time; now when left out.
	 * @return string
	 */
	public static function date( $format, $timestamp = null ) {
		return (string) wp_date( $format, $timestamp, self::zone() );
	}

	/**
	 * A UTC date of the database in Dealroot's time zone.
	 *
	 * @param string $gmt    Date and time in UTC, Y-m-d H:i:s.
	 * @param string $format Format.
	 * @return string
	 */
	public static function from_gmt( $gmt, $format = 'Y-m-d H:i:s' ) {
		$time = date_create_immutable( (string) $gmt, new \DateTimeZone( 'UTC' ) );

		return $time ? $time->setTimezone( self::zone() )->format( $format ) : '';
	}

	/**
	 * A date and time in Dealroot's time zone as UTC, for the database.
	 *
	 * @param string $local  Date and time, Y-m-d H:i:s.
	 * @param string $format Format.
	 * @return string
	 */
	public static function to_gmt( $local, $format = 'Y-m-d H:i:s' ) {
		$time = date_create_immutable( (string) $local, self::zone() );

		return $time ? $time->setTimezone( new \DateTimeZone( 'UTC' ) )->format( $format ) : '';
	}

	/**
	 * Whether the site has no real time zone: UTC, or a fixed offset, which knows no summer time.
	 *
	 * @return bool
	 */
	public static function site_unset() {
		$zone = (string) get_option( 'timezone_string' );

		return '' === $zone || 'UTC' === $zone || 0 === strpos( $zone, 'Etc/' );
	}

	/**
	 * Whether the time zone was learned from a browser rather than set for the site.
	 *
	 * @return bool
	 */
	public static function is_learned() {
		return self::site_unset() && null !== self::learned();
	}

	/**
	 * The time zone learned from the browser.
	 *
	 * @return \DateTimeZone|null
	 */
	private static function learned() {
		$known = (array) get_option( self::OPTION, array() );

		return self::valid( (string) ( $known['zone'] ?? '' ) );
	}

	/**
	 * A time zone of the browser, when it is a real one other than UTC.
	 *
	 * @param string $name Name, e.g. Europe/Kyiv.
	 * @return \DateTimeZone|null
	 */
	private static function valid( $name ) {
		if ( ! preg_match( '/^[A-Za-z]+(?:\/[A-Za-z0-9_+-]+){1,2}$/', $name ) || 0 === strpos( $name, 'Etc/' ) ) {
			return null;
		}

		try {
			return new \DateTimeZone( $name );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Takes the time zone the browser of an administrator told. The first administrator who
	 * opens Dealroot sets it; only they move it later, e.g. after moving to another country, so
	 * that two administrators in different countries do not make the days jump back and forth.
	 */
	public static function learn() {
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) || ! self::site_unset() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$zone = self::valid( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );

		if ( ! $zone ) {
			return;
		}

		$known = (array) get_option( self::OPTION, array() );
		$user  = get_current_user_id();

		if ( ( $known['zone'] ?? '' ) === $zone->getName() || ( ! empty( $known['user'] ) && (int) $known['user'] !== $user && null !== self::valid( (string) ( $known['zone'] ?? '' ) ) ) ) {
			return;
		}

		update_option(
			self::OPTION,
			array(
				'zone' => $zone->getName(),
				'user' => $user,
			),
			true
		);

		self::$zone = null;

		// Mails due at a time of day go out at that time in the new zone.
		Digest::reschedule();
		Morning::reschedule();
	}

	/**
	 * The site got a time zone of its own: the learned one is no longer needed.
	 */
	public static function forget() {
		self::$zone = null;
	}

	/**
	 * Script that tells the site the time zone of the browser. When Dealroot has none yet, the
	 * screen loads once more, so its times are right at once.
	 *
	 * @return string JavaScript.
	 */
	public static function script() {
		if ( ! self::site_unset() || ! current_user_can( 'manage_options' ) ) {
			return '';
		}

		$known = (array) get_option( self::OPTION, array() );

		return sprintf(
			'( function () {
				var zone = window.Intl && Intl.DateTimeFormat().resolvedOptions().timeZone;
				if ( ! zone || zone === %1$s || ! /\//.test( zone ) || /^Etc\//.test( zone ) ) {
					return;
				}
				document.cookie = %2$s + "=" + encodeURIComponent( zone ) + "; path=/; max-age=31536000; SameSite=Lax" + ( "https:" === location.protocol ? "; Secure" : "" );
				if ( %3$s && ! /dealroot_zone_seen=1/.test( document.cookie ) ) {
					document.cookie = "dealroot_zone_seen=1; path=/; max-age=60; SameSite=Lax";
					location.reload();
				}
			} )();',
			wp_json_encode( (string) ( $known['zone'] ?? '' ) ),
			wp_json_encode( self::COOKIE ),
			empty( $known['zone'] ) ? 'true' : 'false'
		);
	}
}
