<?php
/**
 * Icons of the websites that send visitors.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the icon (favicon) of a source's website once, from that website, and keeps it for a
 * month. Only turned on by the site owner.
 *
 * The request goes from the server, not from the browser of the person looking at the report,
 * and carries no data about the site, its visitors or its users. Only hosts that are the
 * website of a known source or appear in the recorded data are loaded, through
 * wp_safe_remote_get(), so addresses in the local network are refused. Only PNG, ICO, GIF,
 * JPEG and WebP images are kept, never SVG, and they are shown as data URIs.
 */
class Site_Icons {

	const PREFIX = 'dealroot_icon_';

	/**
	 * Largest icon that is kept, in bytes.
	 */
	const MAX_BYTES = 24576;

	/**
	 * Seconds a request may spend loading icons; the browser asks again for the rest.
	 */
	const TIME_BUDGET = 6;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wp_ajax_dealroot_site_icons', array( $this, 'ajax' ) );
		add_action( 'admin_post_dealroot_site_icons', array( $this, 'handle_enable' ) );
	}

	/**
	 * Whether icons are shown: as the site owner chose, otherwise off.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$chosen = Settings::get( 'site_icons' );

		if ( '' !== $chosen && null !== $chosen ) {
			return (bool) $chosen;
		}

		/**
		 * Filters whether icons are shown before the site owner has chosen, e.g. by an add-on
		 * that the owner installed for it. Off by default.
		 *
		 * @param bool $enabled Whether to show icons.
		 */
		return (bool) apply_filters( 'dealroot_site_icons_default', false );
	}

	/**
	 * Turns icons on.
	 */
	public static function enable() {
		$settings               = Settings::all();
		$settings['site_icons'] = 1;

		update_option( Settings::OPTION, $settings );
	}

	/**
	 * Icon from the cache.
	 *
	 * @param string $host Host.
	 * @return string|null Data URI, '' when the website has no usable icon, null when not loaded yet.
	 */
	public static function cached( $host ) {
		$stored = get_transient( self::PREFIX . md5( (string) $host ) );

		if ( false === $stored ) {
			return null;
		}

		if ( ! is_array( $stored ) || empty( $stored['type'] ) || empty( $stored['data'] ) || ! in_array( $stored['type'], self::types(), true ) ) {
			return '';
		}

		return 'data:' . $stored['type'] . ';base64,' . $stored['data'];
	}

	/**
	 * Loads an icon and keeps it, or keeps that there is none for a week.
	 *
	 * @param string $host Host.
	 * @return string Data URI or ''.
	 */
	public static function fetch( $host ) {
		$icon = self::download( $host );

		set_transient(
			self::PREFIX . md5( $host ),
			$icon ? $icon : 'none',
			$icon ? 30 * DAY_IN_SECONDS : 7 * DAY_IN_SECONDS
		);

		return (string) self::cached( $host );
	}

	/**
	 * Icons for the report, fetched when missing.
	 */
	public function ajax() {
		check_ajax_referer( 'dealroot_site_icons' );

		if ( ! current_user_can( Admin\Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		if ( ! empty( $_POST['enable'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( null, 403 );
			}

			self::enable();
		}

		if ( ! self::enabled() ) {
			wp_send_json_error( null, 400 );
		}

		$hosts   = isset( $_POST['hosts'] ) && is_array( $_POST['hosts'] ) ? array_slice( array_map( 'sanitize_text_field', wp_unslash( $_POST['hosts'] ) ), 0, 12 ) : array();
		$started = microtime( true );
		$icons   = array();

		foreach ( $hosts as $host ) {
			$host = strtolower( trim( (string) $host ) );

			if ( ! Sources::is_host( $host ) ) {
				continue;
			}

			$icon = self::cached( $host );

			if ( null === $icon ) {
				if ( ! self::recorded( $host ) ) {
					$icon = '';
				} elseif ( microtime( true ) - $started < self::TIME_BUDGET ) {
					$icon = self::fetch( $host );
				}
			}

			// Null asks the browser to try again with the next request.
			$icons[ $host ] = $icon;
		}

		wp_send_json_success( $icons );
	}

	/**
	 * Turns icons on from the report when scripts do not run.
	 */
	public function handle_enable() {
		check_admin_referer( 'dealroot_site_icons' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change the settings.', 'dealroot' ), 403 );
		}

		self::enable();

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Admin\Admin::PAGE ) );
		exit;
	}

	/**
	 * Whether a host is a known source's website or was recorded as a source.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function recorded( $host ) {
		global $wpdb;

		if ( Sources::is_known_domain( $host ) ) {
			return true;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE source = %s OR last_source = %s LIMIT 1', Installer::table(), $host, $host ) )
			|| $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE source = %s LIMIT 1', Installer::visits_table(), $host ) )
			|| $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE source = %s OR last_source = %s LIMIT 1', Installer::events_table(), $host, $host ) );
		// phpcs:enable

		return (bool) $found;
	}

	/**
	 * Image types that are kept.
	 *
	 * @return string[]
	 */
	private static function types() {
		return array( 'image/png', 'image/x-icon', 'image/gif', 'image/jpeg', 'image/webp' );
	}

	/**
	 * The website's favicon.ico, otherwise the icon its home page links to.
	 *
	 * @param string $host Host.
	 * @return array|null type and base64 data.
	 */
	private static function download( $host ) {
		$icon = self::image( self::get( 'https://' . $host . '/favicon.ico' ) );

		if ( $icon ) {
			return $icon;
		}

		$home = self::get( 'https://' . $host . '/' );

		if ( '' === $home['body'] ) {
			return null;
		}

		foreach ( array_slice( self::linked_icons( $home['body'], $home['url'] ), 0, 2 ) as $url ) {
			if ( 0 === strpos( $url, 'data:' ) ) {
				$icon = self::image( self::data_uri( $url ) );
			} else {
				$icon = self::image( self::get( $url ) );
			}

			if ( $icon ) {
				return $icon;
			}
		}

		return null;
	}

	/**
	 * GET request to a public address.
	 *
	 * @param string $url Address.
	 * @return array{body: string, url: string} Empty body on failure.
	 */
	private static function get( $url ) {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 3,
				'redirection'         => 3,
				'limit_response_size' => 262144,
				'user-agent'          => 'Mozilla/5.0 (compatible; Dealroot/' . DEALROOT_VERSION . ')',
				'headers'             => array( 'Accept' => 'image/webp,image/png,image/x-icon,image/*;q=0.8,text/html;q=0.5' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array(
				'body' => '',
				'url'  => $url,
			);
		}

		// The address after redirects, so that relative links resolve against the right page.
		$final = isset( $response['http_response'] ) && $response['http_response'] instanceof \WP_HTTP_Requests_Response ? $response['http_response']->get_response_object()->url : $url;

		return array(
			'body' => (string) wp_remote_retrieve_body( $response ),
			'url'  => is_string( $final ) && '' !== $final ? $final : $url,
		);
	}

	/**
	 * Icon links in the head of a page, best first: small PNG or ICO, then larger ones.
	 *
	 * @param string $html Page.
	 * @param string $base Address of the page.
	 * @return string[] Absolute https addresses or data URIs.
	 */
	private static function linked_icons( $html, $base ) {
		$head = substr( $html, 0, (int) ( stripos( $html, '</head>' ) ? stripos( $html, '</head>' ) : 131072 ) );

		if ( ! preg_match_all( '/<link\b[^>]*>/i', $head, $tags ) ) {
			return array();
		}

		$found = array();

		foreach ( $tags[0] as $tag ) {
			$attributes = array();

			if ( preg_match_all( '/([a-z-]+)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $pairs, PREG_SET_ORDER ) ) {
				foreach ( $pairs as $pair ) {
					$attributes[ strtolower( $pair[1] ) ] = html_entity_decode( $pair[3] . ( $pair[4] ?? '' ) . ( $pair[5] ?? '' ), ENT_QUOTES );
				}
			}

			$rel  = ' ' . strtolower( $attributes['rel'] ?? '' ) . ' ';
			$href = trim( $attributes['href'] ?? '' );
			$type = strtolower( $attributes['type'] ?? '' );

			if ( '' === $href || false === strpos( $rel, 'icon' ) || false !== strpos( $rel, 'mask-icon' ) || false !== strpos( $type, 'svg' ) || preg_match( '/\.svg(\?|#|$)/i', $href ) ) {
				continue;
			}

			if ( 0 === stripos( $href, 'data:' ) ) {
				$url = $href;
			} else {
				$url = \WP_Http::make_absolute_url( $href, $base );

				if ( 0 !== strpos( $url, 'https://' ) && 0 !== strpos( $url, 'http://' ) ) {
					continue;
				}
			}

			// Small icons first; the ones for phones are larger but sharper than nothing.
			$size = (int) ( preg_match( '/(\d+)x\d+/', $attributes['sizes'] ?? '', $match ) ? $match[1] : ( false !== strpos( $rel, 'apple-touch-icon' ) ? 180 : 32 ) );

			$found[ $url ] = $size >= 32 ? $size : 1000 + ( 32 - $size );
		}

		asort( $found );

		return array_keys( $found );
	}

	/**
	 * Bytes of a base64 data URI.
	 *
	 * @param string $uri Data URI.
	 * @return array{body: string, url: string}
	 */
	private static function data_uri( $uri ) {
		$body = '';

		if ( preg_match( '#^data:image/[a-z.+-]+;base64,([a-z0-9+/=\s]+)$#i', $uri, $match ) ) {
			$body = (string) base64_decode( preg_replace( '/\s+/', '', $match[1] ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes an icon embedded in a page.
		}

		return array(
			'body' => $body,
			'url'  => '',
		);
	}

	/**
	 * A small image from a response, or null.
	 *
	 * @param array $response Output of get().
	 * @return array|null type and base64 data.
	 */
	private static function image( array $response ) {
		$bytes = $response['body'];
		$type  = self::type_of( $bytes );

		if ( null === $type ) {
			return null;
		}

		if ( 'image/x-icon' === $type ) {
			$bytes = self::smallest_ico( $bytes );
		} elseif ( strlen( $bytes ) > self::MAX_BYTES ) {
			$bytes = self::resized( $bytes );
			$type  = 'image/png';
		}

		if ( '' === $bytes || strlen( $bytes ) > self::MAX_BYTES || self::type_of( $bytes ) !== $type ) {
			return null;
		}

		return array(
			'type' => $type,
			'data' => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The icon is shown as a data URI.
		);
	}

	/**
	 * Image type from the first bytes.
	 *
	 * @param string $bytes File.
	 * @return string|null
	 */
	private static function type_of( $bytes ) {
		if ( strlen( $bytes ) < 12 ) {
			return null;
		}

		if ( 0 === strpos( $bytes, "\x89PNG\r\n\x1a\n" ) ) {
			return 'image/png';
		}

		if ( 0 === strpos( $bytes, "\x00\x00\x01\x00" ) ) {
			return 'image/x-icon';
		}

		if ( 0 === strpos( $bytes, 'GIF87a' ) || 0 === strpos( $bytes, 'GIF89a' ) ) {
			return 'image/gif';
		}

		if ( 0 === strpos( $bytes, "\xFF\xD8\xFF" ) ) {
			return 'image/jpeg';
		}

		if ( 0 === strpos( $bytes, 'RIFF' ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			return 'image/webp';
		}

		return null;
	}

	/**
	 * An ICO file with only the image closest to 32 pixels; favicon.ico files often hold
	 * several sizes up to 256 pixels.
	 *
	 * @param string $bytes ICO file.
	 * @return string ICO file, '' when it is broken.
	 */
	private static function smallest_ico( $bytes ) {
		$header = unpack( 'vreserved/vtype/vcount', substr( $bytes, 0, 6 ) );

		if ( ! $header || 0 !== $header['reserved'] || 1 !== $header['type'] || $header['count'] < 1 || $header['count'] > 64 ) {
			return '';
		}

		$best  = null;
		$score = PHP_INT_MAX;

		for ( $i = 0; $i < $header['count']; $i++ ) {
			$raw = substr( $bytes, 6 + 16 * $i, 16 );

			if ( strlen( $raw ) < 16 ) {
				return '';
			}

			$entry = unpack( 'Cwidth/Cheight/Ccolors/Creserved/vplanes/vbits/Vsize/Voffset', $raw );
			$width = $entry['width'] ? $entry['width'] : 256;

			if ( $entry['size'] < 1 || $entry['offset'] < 6 + 16 * $header['count'] || $entry['offset'] + $entry['size'] > strlen( $bytes ) ) {
				continue;
			}

			// The smallest image of at least 32 pixels, otherwise the largest; more colours win a tie.
			$distance = ( $width >= 32 ? $width - 32 : 1000 + 32 - $width ) * 100 - min( 99, $entry['bits'] );

			if ( $distance < $score ) {
				$score = $distance;
				$best  = $entry;
			}
		}

		if ( null === $best ) {
			return '';
		}

		return pack( 'vvv', 0, 1, 1 )
			. pack( 'CCCCvvVV', $best['width'], $best['height'], $best['colors'], 0, $best['planes'], $best['bits'], $best['size'], 22 )
			. substr( $bytes, $best['offset'], $best['size'] );
	}

	/**
	 * A large image made 32 pixels wide, as PNG.
	 *
	 * @param string $bytes Image.
	 * @return string PNG, '' when the server cannot resize images.
	 */
	private static function resized( $bytes ) {
		$file = wp_tempnam( 'dealroot-icon' );

		if ( ! $file ) {
			return '';
		}

		global $wp_filesystem;

		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$png = '';

		if ( $wp_filesystem && $wp_filesystem->put_contents( $file, $bytes ) ) {
			$editor = wp_get_image_editor( $file );

			if ( ! is_wp_error( $editor ) && ! is_wp_error( $editor->resize( 32, 32, true ) ) ) {
				$saved = $editor->save( $file . '.png', 'image/png' );

				if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
					$png = (string) $wp_filesystem->get_contents( $saved['path'] );
					wp_delete_file( $saved['path'] );
				}
			}
		}

		wp_delete_file( $file );

		return $png;
	}
}
