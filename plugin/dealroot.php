<?php
/**
 * Plugin Name:       Dealroot: Lead Tracking, UTM & GCLID Attribution
 * Plugin URI:        https://dealroot.net/docs/
 * Description:       See where every lead comes from, follow it to a sale, and get notified the moment it arrives.
 * Version:           1.8.0
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Author:            Dealroot
 * Author URI:        https://dealroot.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dealroot
 * Domain Path:       /languages
 *
 * @package Dealroot
 */

defined( 'ABSPATH' ) || exit;

define( 'DEALROOT_VERSION', '1.8.0' );
define( 'DEALROOT_FILE', __FILE__ );
define( 'DEALROOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'DEALROOT_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Dealroot\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );
		$dir      = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file     = DEALROOT_DIR . 'includes/' . $dir . 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

/*
 * The translations that come with the plugin go first: they hold every text of this release,
 * while the language packs of WordPress.org catch up later, and the texts they do not have yet
 * would show in English.
 */
add_filter(
	'lang_dir_for_domain',
	static function ( $path, $domain, $locale ) {
		if ( 'dealroot' === $domain && is_readable( DEALROOT_DIR . 'languages/dealroot-' . $locale . '.mo' ) ) {
			return DEALROOT_DIR . 'languages/';
		}

		return $path;
	},
	10,
	3
);

register_activation_hook( __FILE__, array( 'Dealroot\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Dealroot\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Dealroot\\Plugin', 'instance' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DEALROOT_FILE, true );
		}
	}
);
