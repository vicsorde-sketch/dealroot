<?php
/**
 * Plugin Name: Dealroot light requests
 * Description: Loads only Dealroot for the small requests its tracker sends while a visitor reads a page, so they do not wait for the shop, the theme and every other plugin. Put here by Dealroot and removed when it is deactivated.
 * Version:     1
 * Author:      Dealroot
 * License:     GPL-2.0-or-later
 *
 * @package Dealroot
 */

defined( 'ABSPATH' ) || exit;

( static function () {
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification -- Only compared with a fixed pattern.
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : '';
	$route  = isset( $_GET['rest_route'] ) ? (string) $_GET['rest_route'] : (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH );
	// phpcs:enable

	// The visit, the live view, clicks, form statistics and pieces of a recording; a sent form
	// still loads everything, as other plugins may act on a new lead.
	if ( 'POST' !== $method || ! preg_match( '#/dealroot(?:-pro)?/v1/(?:visit|live|click|contact|form|screen)/?$#', $route ) ) {
		return;
	}

	if ( defined( 'DEALROOT_FULL_REQUESTS' ) && DEALROOT_FULL_REQUESTS ) {
		return;
	}

	$ours = static function ( $file ) {
		return 0 === strpos( (string) $file, 'dealroot' );
	};

	add_filter(
		'option_active_plugins',
		static function ( $plugins ) use ( $ours ) {
			return is_array( $plugins ) ? array_values( array_filter( $plugins, $ours ) ) : $plugins;
		},
		PHP_INT_MAX
	);

	add_filter(
		'site_option_active_sitewide_plugins',
		static function ( $plugins ) use ( $ours ) {
			return is_array( $plugins ) ? array_filter( $plugins, $ours, ARRAY_FILTER_USE_KEY ) : $plugins;
		},
		PHP_INT_MAX
	);

	// No theme either: its functions are of no use to these requests.
	add_filter( 'template_directory', '__return_empty_string', PHP_INT_MAX );
	add_filter( 'stylesheet_directory', '__return_empty_string', PHP_INT_MAX );
} )();
