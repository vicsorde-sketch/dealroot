<?php
/**
 * Second city database: MaxMind GeoLite2 City.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * MaxMind gives its free GeoLite2 City database to everyone who opens a free account, with a
 * license key to download it. For many internet providers it places addresses closer than
 * DB-IP Lite, and it tells how exact each place is. When the site owner enters an account ID
 * and license key, the database is downloaded every week and asked first; DB-IP Lite answers
 * for addresses it does not know.
 */
class Geo_Maxmind {

	const FILE        = 'GeoLite2-City.mmdb';
	const STATE       = 'dealroot_geo_maxmind';
	const UPDATE_HOOK = 'dealroot_geo_maxmind_update';
	const SOURCE      = 'https://download.maxmind.com/geoip/databases/%s/download?suffix=tar.gz';

	/**
	 * MaxMind asks to use a database no older than 30 days; it is replaced after a week.
	 */
	const MAX_AGE = 7 * DAY_IN_SECONDS;

	/**
	 * A place further off than this, in kilometres, is asked of DB-IP as well.
	 */
	const MAX_RADIUS = 200;

	/**
	 * Open database, false when there is none.
	 *
	 * @var Mmdb_Reader|false|null
	 */
	private static $reader = null;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( self::UPDATE_HOOK, array( __CLASS__, 'update' ) );
		add_action( Installer::CLEANUP_HOOK, array( __CLASS__, 'maybe_update' ) );
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'settings_saved' ), 10, 2 );
	}

	/**
	 * Whether an account ID and a license key are set.
	 *
	 * @param array|null $settings Settings, the stored ones when empty.
	 * @return bool
	 */
	public static function configured( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::all();

		return ! empty( $settings['geo_cities'] ) && '' !== (string) ( $settings['maxmind_account'] ?? '' ) && '' !== (string) ( $settings['maxmind_key'] ?? '' );
	}

	/**
	 * State of the database for the settings screen.
	 *
	 * @return array{configured: bool, ready: bool, built: int, error: string, updating: bool}
	 */
	public static function status() {
		$state = get_option( self::STATE, array() );
		$state = is_array( $state ) ? $state : array();
		$path  = self::path();

		return array(
			'configured' => self::configured(),
			'ready'      => '' !== $path && is_readable( $path ),
			'built'      => (int) ( $state['built'] ?? 0 ),
			'error'      => (string) ( $state['error'] ?? '' ),
			'updating'   => (bool) wp_next_scheduled( self::UPDATE_HOOK ),
		);
	}

	/**
	 * Downloads the database when the key was entered or changed, removes it when it was taken out.
	 *
	 * @param mixed $old_value Settings before.
	 * @param mixed $value     Settings after.
	 */
	public static function settings_saved( $old_value, $value ) {
		$old_value = is_array( $old_value ) ? $old_value : array();
		$value     = is_array( $value ) ? $value : array();

		if ( ! self::configured( $value ) ) {
			if ( self::status()['ready'] || get_option( self::STATE ) ) {
				self::remove();
			}
			return;
		}

		$changed = ( $old_value['maxmind_account'] ?? '' ) !== $value['maxmind_account'] || ( $old_value['maxmind_key'] ?? '' ) !== $value['maxmind_key'];

		if ( $changed || ! self::status()['ready'] ) {
			delete_option( self::STATE );
			self::schedule();
		}
	}

	/**
	 * Replaces a database that is a week old.
	 */
	public static function maybe_update() {
		if ( ! self::configured() ) {
			return;
		}

		$status = self::status();

		if ( ! $status['ready'] || time() - $status['built'] > self::MAX_AGE ) {
			self::schedule();
		}
	}

	/**
	 * Downloads the database in the background, a few seconds from now.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::UPDATE_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::UPDATE_HOOK );
		}
	}

	/**
	 * Downloads the database now.
	 *
	 * @return bool
	 */
	public static function update() {
		if ( ! self::configured() || get_transient( 'dealroot_geo_maxmind_lock' ) ) {
			return false;
		}

		set_transient( 'dealroot_geo_maxmind_lock', 1, 15 * MINUTE_IN_SECONDS );
		$done = self::download();
		delete_transient( 'dealroot_geo_maxmind_lock' );

		return $done;
	}

	/**
	 * Removes the database and its state.
	 */
	public static function remove() {
		wp_clear_scheduled_hook( self::UPDATE_HOOK );

		$path = self::path();
		if ( '' !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}

		delete_option( self::STATE );
		self::$reader = null;
	}

	/**
	 * Record of an IP address, when the database has a city for it.
	 *
	 * @param string $ip IP address.
	 * @return array|null
	 */
	public static function lookup( $ip ) {
		if ( ! self::configured() ) {
			return null;
		}

		if ( null === self::$reader ) {
			$path = self::path();

			try {
				self::$reader = '' !== $path && is_readable( $path ) ? new Mmdb_Reader( $path ) : false;
			} catch ( \RuntimeException $e ) {
				self::$reader = false;
			}
		}

		if ( ! self::$reader ) {
			return null;
		}

		try {
			$record = self::$reader->get( $ip );
		} catch ( \RuntimeException $e ) {
			return null;
		}

		return is_array( $record ) ? $record : null;
	}

	/**
	 * Whether a record places the address exactly enough to trust its city.
	 *
	 * @param array|null $record Record.
	 * @return bool
	 */
	public static function exact( $record ) {
		if ( ! is_array( $record ) || empty( $record['city']['names'] ) ) {
			return false;
		}

		$radius = (int) ( $record['location']['accuracy_radius'] ?? 0 );

		return 0 === $radius || $radius <= self::MAX_RADIUS;
	}

	/**
	 * Path of the database.
	 *
	 * @return string
	 */
	private static function path() {
		$uploads = wp_upload_dir( null, false );

		return empty( $uploads['basedir'] ) ? '' : trailingslashit( $uploads['basedir'] ) . 'dealroot/' . self::FILE;
	}

	/**
	 * Downloads the packed database, takes the database file out and puts it in place.
	 *
	 * @return bool
	 */
	private static function download() {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 900 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- About 40 MB are downloaded and unpacked.
		}

		$path = self::path();
		if ( '' === $path || ! wp_mkdir_p( dirname( $path ) ) ) {
			return self::failed( __( 'The folder for the database could not be created in the uploads folder.', 'dealroot' ) );
		}

		/**
		 * Filters the edition of the MaxMind database, e.g. "GeoIP2-City" for the paid one.
		 *
		 * @param string $edition Edition ID.
		 */
		$edition = (string) apply_filters( 'dealroot_maxmind_edition', 'GeoLite2-City' );

		/**
		 * Filters the address the MaxMind database is downloaded from.
		 *
		 * @param string $url     Address.
		 * @param string $edition Edition ID.
		 */
		$url = (string) apply_filters( 'dealroot_maxmind_download_url', sprintf( self::SOURCE, rawurlencode( $edition ) ), $edition );

		// MaxMind answers with a link to the file on its storage, which must be fetched without
		// the account details.
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Basic ' . base64_encode( Settings::get( 'maxmind_account' ) . ':' . Settings::get( 'maxmind_key' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP basic authentication.
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message */
			return self::failed( sprintf( __( 'The database could not be downloaded: %s', 'dealroot' ), $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $code || 403 === $code ) {
			return self::failed( __( 'MaxMind did not accept the account ID and license key. Check both in your MaxMind account under Manage license keys.', 'dealroot' ) );
		}

		$file = in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ? (string) wp_remote_retrieve_header( $response, 'location' ) : '';

		if ( '' === $file ) {
			/* translators: %s: HTTP status code */
			return self::failed( sprintf( __( 'The database could not be downloaded: MaxMind answered with status %s.', 'dealroot' ), $code ) );
		}

		$download = download_url( $file, 900 );

		if ( is_wp_error( $download ) ) {
			/* translators: %s: error message */
			return self::failed( sprintf( __( 'The database could not be downloaded: %s', 'dealroot' ), $download->get_error_message() ) );
		}

		$unpacked = $path . '.' . wp_generate_password( 8, false ) . '.new';
		$ok       = self::untar( $download, $unpacked );

		wp_delete_file( $download );

		try {
			$reader = $ok ? new Mmdb_Reader( $unpacked ) : null;
			$built  = $reader ? (int) ( $reader->metadata()['build_epoch'] ?? time() ) : 0;
			$ok     = $reader && $built > 0;
			unset( $reader );
		} catch ( \RuntimeException $e ) {
			$ok = false;
		}

		if ( ! $ok || ! rename( $unpacked, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Replaces the database in one step.
			wp_delete_file( $unpacked );
			return self::failed( __( 'The downloaded database could not be read.', 'dealroot' ) );
		}

		self::$reader = null;
		update_option(
			self::STATE,
			array(
				'built' => $built,
				'error' => '',
			),
			false
		);

		return true;
	}

	/**
	 * Copies the .mmdb file out of a .tar.gz archive, reading it piece by piece, so the about
	 * 70 MB never sit in memory at once.
	 *
	 * @param string $source Archive.
	 * @param string $target Database file.
	 * @return bool
	 */
	private static function untar( $source, $target ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- Streams the archive, which WP_Filesystem would load into memory.
		$in = function_exists( 'gzopen' ) ? gzopen( $source, 'rb' ) : false;

		if ( ! $in ) {
			return false;
		}

		$found = false;

		while ( ! $found ) {
			$header = gzread( $in, 512 );

			if ( false === $header || strlen( $header ) < 512 || '' === trim( $header, "\0" ) ) {
				break;
			}

			$name   = rtrim( substr( $header, 345, 155 ), "\0" ) . rtrim( substr( $header, 0, 100 ), "\0" );
			$size   = (int) octdec( trim( substr( $header, 124, 12 ), "\0 " ) );
			$blocks = (int) ( ceil( $size / 512 ) * 512 );
			$type   = substr( $header, 156, 1 );

			if ( ( '0' === $type || "\0" === $type ) && '.mmdb' === substr( $name, -5 ) ) {
				$out  = fopen( $target, 'wb' );
				$left = $size;

				while ( $out && $left > 0 ) {
					$chunk = gzread( $in, min( 1048576, $left ) );

					if ( false === $chunk || '' === $chunk ) {
						break;
					}

					fwrite( $out, $chunk );
					$left -= strlen( $chunk );
				}

				if ( $out ) {
					fclose( $out );
				}

				$found = 0 === $left;
				break;
			}

			// Another file of the archive, such as the license: skipped.
			while ( $blocks > 0 ) {
				$skip = gzread( $in, min( 1048576, $blocks ) );

				if ( false === $skip || '' === $skip ) {
					break 2;
				}

				$blocks -= strlen( $skip );
			}
		}

		gzclose( $in );
		// phpcs:enable

		return $found;
	}

	/**
	 * Keeps the reason a download failed for the settings screen.
	 *
	 * @param string $message Reason.
	 * @return bool False.
	 */
	private static function failed( $message ) {
		$state          = get_option( self::STATE, array() );
		$state          = is_array( $state ) ? $state : array();
		$state['error'] = $message;

		update_option( self::STATE, $state, false );

		return false;
	}
}
