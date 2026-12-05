<?php
/**
 * Keeps the small requests of the tracker light.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Puts a must-use plugin in place that loads only Dealroot for the requests a page sends while
 * it is open: the visit, the live view, clicks, form statistics and pieces of a recording. In a
 * shop each of them would otherwise load the shop, the theme and every other plugin, which takes
 * a second or two of the server for every page view.
 */
class Light_Requests {

	const FILE    = 'dealroot-light.php';
	const VERSION = '1';
	const OPTION  = 'dealroot_light_requests';

	/**
	 * Puts the file in place or brings it up to date; does nothing when it is.
	 */
	public static function maybe_install() {
		if ( self::VERSION === get_option( self::OPTION ) && file_exists( self::target() ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Copies the file to the must-use plugins, unless the site turned it off.
	 */
	public static function install() {
		/**
		 * Whether the requests of the tracker load only Dealroot.
		 *
		 * @param bool $light True to keep them light.
		 */
		if ( ! apply_filters( 'dealroot_light_requests', true ) || ( defined( 'DEALROOT_FULL_REQUESTS' ) && DEALROOT_FULL_REQUESTS ) ) {
			self::remove();
			return;
		}

		$filesystem = self::filesystem();

		if ( ! $filesystem ) {
			return;
		}

		if ( ! $filesystem->is_dir( WPMU_PLUGIN_DIR ) && ! wp_mkdir_p( WPMU_PLUGIN_DIR ) ) {
			return;
		}

		$source = DEALROOT_DIR . 'includes/light/' . self::FILE;

		if ( $filesystem->copy( $source, self::target(), true, FS_CHMOD_FILE ) ) {
			update_option( self::OPTION, self::VERSION, true );
		} else {
			// Not writable: tried again with the next update, not on every page.
			update_option( self::OPTION, self::VERSION . '-failed', true );
		}
	}

	/**
	 * Takes the file away, when Dealroot is deactivated or removed.
	 */
	public static function remove() {
		delete_option( self::OPTION );

		if ( ! file_exists( self::target() ) ) {
			return;
		}

		$filesystem = self::filesystem();

		if ( $filesystem ) {
			$filesystem->delete( self::target() );
		}
	}

	/**
	 * Whether the file is in place, for the health screen.
	 *
	 * @return bool
	 */
	public static function active() {
		return file_exists( self::target() );
	}

	/**
	 * Path of the must-use plugin.
	 *
	 * @return string
	 */
	private static function target() {
		return trailingslashit( WPMU_PLUGIN_DIR ) . self::FILE;
	}

	/**
	 * The filesystem, only when files can be written directly; never asks for FTP details.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( 'direct' !== get_filesystem_method( array(), WP_CONTENT_DIR ) || ! WP_Filesystem() ) {
			return null;
		}

		global $wp_filesystem;

		return $wp_filesystem;
	}
}
