<?php
/**
 * Device, system and browser of a visitor.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the kind of device, the operating system and the browser from the browser's user
 * agent. Only these three names are kept, never the user agent itself. The live screen also
 * shows the model, e.g. iPhone or Galaxy S24, for the ten minutes a visitor stays on it.
 */
class Devices {

	/**
	 * Browsers and in-app browsers, most specific first: pattern => name.
	 */
	const BROWSERS = array(
		'/Instagram/'                           => 'Instagram',
		'/FBAN|FBAV|FB_IAB/'                    => 'Facebook',
		'/musical_ly|BytedanceWebview|TikTok/i' => 'TikTok',
		'/LinkedInApp/'                         => 'LinkedIn',
		'/Snapchat/'                            => 'Snapchat',
		'/Pinterest/'                           => 'Pinterest',
		'/; wv\)|WebView/'                      => 'In-app browser',
		'/SamsungBrowser/'                      => 'Samsung Internet',
		'/EdgA?\/|EdgiOS\//'                    => 'Edge',
		'/OPR\/|Opera/'                         => 'Opera',
		'/YaBrowser/'                           => 'Yandex Browser',
		'/DuckDuckGo\//'                        => 'DuckDuckGo',
		'/Firefox\/|FxiOS\//'                   => 'Firefox',
		'/Chrome\/|CriOS\//'                    => 'Chrome',
		'/Safari\//'                            => 'Safari',
	);

	/**
	 * Operating systems, most specific first: pattern => name.
	 */
	const SYSTEMS = array(
		'/iPhone|iPad|iPod/'   => 'iOS',
		'/Android/'            => 'Android',
		'/CrOS/'               => 'ChromeOS',
		'/Windows/'            => 'Windows',
		'/Macintosh|Mac OS X/' => 'macOS',
		'/Linux/'              => 'Linux',
	);

	/**
	 * Device of the current request.
	 *
	 * @return array{type: string, os: string, browser: string}|null
	 */
	public static function from_request() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return self::from_user_agent( $agent );
	}

	/**
	 * Device of a user agent.
	 *
	 * @param string $agent User agent.
	 * @return array{type: string, os: string, browser: string}|null
	 */
	public static function from_user_agent( $agent ) {
		$agent = (string) $agent;

		if ( '' === $agent || Visits::is_bot( $agent ) ) {
			return null;
		}

		if ( preg_match( '/iPad|Tablet|PlayBook|Silk|Kindle/i', $agent ) || ( false !== strpos( $agent, 'Android' ) && false === strpos( $agent, 'Mobile' ) ) ) {
			$type = 'tablet';
		} elseif ( preg_match( '/Mobi|iPhone|iPod|Android|Windows Phone/i', $agent ) ) {
			$type = 'mobile';
		} else {
			$type = 'desktop';
		}

		return array(
			'type'    => $type,
			'os'      => self::first_match( self::SYSTEMS, $agent ),
			'browser' => self::first_match( self::BROWSERS, $agent ),
		);
	}

	/**
	 * Name of the device of the current request.
	 *
	 * @param string $hint Model the browser told the page.
	 * @return string
	 */
	public static function model_from_request( $hint = '' ) {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return self::model( $agent, $hint );
	}

	/**
	 * Name of the device a visitor uses, as people call it: iPhone, Galaxy S24, Pixel 8, Mac.
	 * Android browsers hide the model in the user agent nowadays; the tracker then passes the
	 * model the browser tells scripts, which is the same code the old user agents carried.
	 *
	 * @param string $agent User agent.
	 * @param string $hint  Model the browser told the page, e.g. "SM-S921B", or "iPad" for an
	 *                      iPad that presents itself as a Mac.
	 * @return string Up to 40 characters, or an empty string when the device is not known.
	 */
	public static function model( $agent, $hint = '' ) {
		$agent = (string) $agent;
		$hint  = trim( (string) preg_replace( '/[^A-Za-z0-9 +._()-]/', '', (string) $hint ) );

		if ( '' === $agent || Visits::is_bot( $agent ) ) {
			return '';
		}

		if ( false !== strpos( $agent, 'iPhone' ) ) {
			return 'iPhone';
		}

		if ( false !== strpos( $agent, 'iPad' ) || ( 'iPad' === $hint && false !== strpos( $agent, 'Macintosh' ) ) ) {
			return 'iPad';
		}

		if ( false !== strpos( $agent, 'Android' ) ) {
			// Old user agents: "Android 13; SM-A536B Build/…" or "Android 14; Pixel 8)".
			if ( '' === $hint && preg_match( '/Android [\d.]+; (?:[a-z]{2}[-_][a-z]{2}; )?([^;)]+?)(?: Build\/|\))/i', $agent, $match ) ) {
				$hint = trim( $match[1] );
			}

			$name = self::android_name( $hint );

			if ( '' !== $name ) {
				return mb_substr( $name, 0, 40 );
			}

			return false === strpos( $agent, 'Mobile' ) ? __( 'Android tablet', 'dealroot' ) : __( 'Android phone', 'dealroot' );
		}

		$names = array(
			'/CrOS/'               => 'Chromebook',
			'/Windows Phone/'      => 'Windows Phone',
			'/Windows/'            => 'Windows PC',
			'/Macintosh|Mac OS X/' => 'Mac',
			'/Linux/'              => 'Linux PC',
		);

		return self::first_match( $names, $agent );
	}

	/**
	 * Name of an Android device from its model code: Samsung codes become Galaxy names, Xiaomi
	 * codes become Xiaomi, names such as "Pixel 8 Pro" or "Redmi Note 12" stay.
	 *
	 * @param string $code Model code.
	 * @return string Empty for codes that say nothing, e.g. the "K" of reduced user agents.
	 */
	private static function android_name( $code ) {
		$code = trim( (string) $code );

		if ( strlen( $code ) < 3 ) {
			return '';
		}

		if ( preg_match( '/^SM-([A-Z])(\d)(\d)(\d)/i', $code, $m ) ) {
			$series = strtoupper( $m[1] );
			$sizes  = array(
				'6' => '+',
				'7' => '+',
				'8' => ' Ultra',
			);

			if ( 'S' === $series && '9' === $m[2] ) {
				return 'Galaxy S' . ( 22 + (int) $m[3] ) . ( $sizes[ $m[4] ] ?? '' );
			}

			if ( 'F' === $series && '9' === $m[2] ) {
				return 'Galaxy Z Fold' . ( 1 + (int) $m[3] );
			}

			if ( 'F' === $series && '7' === $m[2] ) {
				return 'Galaxy Z Flip' . ( 2 + (int) $m[3] );
			}

			if ( 'A' === $series || 'M' === $series ) {
				return 'Galaxy ' . $series . $m[2] . $m[3];
			}

			if ( in_array( $series, array( 'T', 'X', 'P' ), true ) ) {
				return 'Galaxy Tab';
			}

			return 'N' === $series ? 'Galaxy Note' : 'Samsung Galaxy';
		}

		$brands = array(
			'/^\d{4,5}[A-Z0-9]{3,6}$/' => 'Xiaomi',
			'/^(CPH|PH[A-Z])\d/'      => 'OPPO',
			'/^RMX\d/'                => 'realme',
			'/^V2\d{3}/'              => 'vivo',
			'/^(NE|LE|KB|IN|HD|GM)2?\d{3,4}$/' => 'OnePlus',
			'/^[A-Z]{3}-[A-Z]{1,2}\d/'  => 'HUAWEI',
		);

		foreach ( $brands as $pattern => $brand ) {
			if ( preg_match( $pattern, $code ) ) {
				return $brand;
			}
		}

		// A name people read, e.g. "Pixel 8", "Redmi Note 12", "moto g54 5G", "Nokia G21".
		return preg_match( '/[A-Za-z]{3}/', $code ) ? $code : '';
	}

	/**
	 * Which small picture fits a device: iphone, ipad, android, tablet, mac or laptop.
	 *
	 * @param string $type  mobile, tablet or desktop.
	 * @param string $model Name from model().
	 * @return string
	 */
	public static function look( $type, $model ) {
		$model = (string) $model;

		if ( 0 === strpos( $model, 'iPhone' ) ) {
			return 'iphone';
		}

		if ( 0 === strpos( $model, 'iPad' ) ) {
			return 'ipad';
		}

		if ( 0 === strpos( $model, 'Mac' ) ) {
			return 'mac';
		}

		$looks = array(
			'mobile'  => 'android',
			'tablet'  => 'tablet',
			'desktop' => 'laptop',
		);

		return $looks[ $type ] ?? 'laptop';
	}

	/**
	 * A stored device, limited to the known names.
	 *
	 * @param mixed $device Stored value.
	 * @return array{type: string, os: string, browser: string}|null
	 */
	public static function sanitize( $device ) {
		if ( ! is_array( $device ) || ! in_array( $device['type'] ?? '', array( 'mobile', 'tablet', 'desktop' ), true ) ) {
			return null;
		}

		return array(
			'type'    => $device['type'],
			'os'      => in_array( $device['os'] ?? '', self::SYSTEMS, true ) ? $device['os'] : '',
			'browser' => in_array( $device['browser'] ?? '', self::BROWSERS, true ) ? $device['browser'] : '',
		);
	}

	/**
	 * Small picture of a kind of device: a computer, a tablet or a smartphone.
	 *
	 * @param string $type mobile, tablet or desktop.
	 * @param int    $size Width and height in pixels.
	 * @return string SVG, or an empty string for an unknown kind.
	 */
	public static function icon( $type, $size = 16 ) {
		$shapes = array(
			'mobile'  => '<rect x="5.5" y="2" width="9" height="16" rx="2"/><path d="M9 15.2h2"/>',
			'tablet'  => '<rect x="3.5" y="2.5" width="13" height="15" rx="2"/><path d="M9 14.8h2"/>',
			'desktop' => '<rect x="2" y="3.5" width="16" height="10.5" rx="1.6"/><path d="M7 17h6M10 14v3"/>',
		);

		if ( ! isset( $shapes[ $type ] ) ) {
			return '';
		}

		return sprintf(
			'<svg class="dealroot-device-icon" width="%1$d" height="%1$d" viewBox="0 0 20 20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">%2$s</svg>',
			(int) $size,
			$shapes[ $type ]
		);
	}

	/**
	 * Name of a kind of device.
	 *
	 * @param string $type mobile, tablet or desktop.
	 * @return string
	 */
	public static function type_label( $type ) {
		$labels = array(
			'mobile'  => __( 'Smartphone', 'dealroot' ),
			'tablet'  => __( 'Tablet', 'dealroot' ),
			'desktop' => __( 'Computer', 'dealroot' ),
		);

		return $labels[ $type ] ?? '';
	}

	/**
	 * Name of a browser for display.
	 *
	 * @param string $browser Stored name.
	 * @return string
	 */
	public static function browser_label( $browser ) {
		return 'In-app browser' === $browser ? __( 'In-app browser', 'dealroot' ) : (string) $browser;
	}

	/**
	 * Name of the first pattern that matches.
	 *
	 * @param array  $patterns Pattern => name.
	 * @param string $agent    User agent.
	 * @return string
	 */
	private static function first_match( array $patterns, $agent ) {
		foreach ( $patterns as $pattern => $name ) {
			if ( preg_match( $pattern, $agent ) ) {
				return $name;
			}
		}

		return '';
	}
}
