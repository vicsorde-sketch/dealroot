<?php
/**
 * The MCP server of Dealroot over stdio, for clients that start a command instead of calling a URL.
 *
 * Reads one JSON-RPC message per line and answers on its own line, through the same endpoint the
 * plugin serves over HTTP. Run it as a user who may see the leads:
 *
 *     wp eval-file stdio.php --user=admin
 *
 * Over SSH this connects a local assistant to a live site without an application password:
 *
 *     ssh example.com wp --path=/var/www/html eval-file stdio.php --user=admin
 *
 * @package Dealroot
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WP_CLI' ) ) {
	exit( 1 );
}

if ( ! function_exists( 'wp_get_abilities' ) || ! class_exists( '\Dealroot\MCP' ) ) {
	fwrite( STDERR, "Dealroot and WordPress 6.9 or later are needed.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A stream, not a file.
	exit( 1 );
}

$route = '/dealroot/v1/mcp';

// Stdout carries nothing but answers, so PHP notices go to stderr.
ini_set( 'display_errors', 'stderr' ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- Keeps the protocol stream clean.

for ( $line = fgets( STDIN ); false !== $line; $line = fgets( STDIN ) ) {
	$line = trim( $line );

	if ( '' === $line ) {
		continue;
	}

	$request = new WP_REST_Request( 'POST', $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( $line );

	$response = rest_do_request( $request );
	$data     = rest_get_server()->response_to_data( $response, false );

	// A notification gets no answer.
	if ( 202 === $response->get_status() || null === $data ) {
		continue;
	}

	fwrite( STDOUT, wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A stream, not a file.
	fflush( STDOUT );
}
