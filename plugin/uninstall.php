<?php
/**
 * Removes plugin data when the user chose to.
 *
 * @package Dealroot
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$dealroot_settings = get_option( 'dealroot_settings', array() );

// The location database is downloaded data, not data of the site; it always goes.
$dealroot_uploads = wp_upload_dir( null, false );
if ( ! empty( $dealroot_uploads['basedir'] ) ) {
	$dealroot_folder = trailingslashit( $dealroot_uploads['basedir'] ) . 'dealroot/';
	$dealroot_files  = array_merge( array( 'dbip-city-lite.mmdb', 'GeoLite2-City.mmdb' ), array_map( 'basename', (array) glob( $dealroot_folder . 'postcodes-*.json' ) ) );

	foreach ( $dealroot_files as $dealroot_file ) {
		if ( file_exists( $dealroot_folder . $dealroot_file ) ) {
			wp_delete_file( $dealroot_folder . $dealroot_file );
		}
	}
}
// The must-use plugin that keeps the requests of the tracker light.
if ( defined( 'WPMU_PLUGIN_DIR' ) && file_exists( WPMU_PLUGIN_DIR . '/dealroot-light.php' ) ) {
	wp_delete_file( WPMU_PLUGIN_DIR . '/dealroot-light.php' );
}
delete_option( 'dealroot_light_requests' );

delete_option( 'dealroot_geo_database' );
delete_option( 'dealroot_geo_maxmind' );
delete_option( 'dealroot_postcodes' );
delete_option( 'dealroot_ai' );
delete_option( 'dealroot_outcome_asked' );
wp_unschedule_hook( 'dealroot_ai_analyze' );
wp_unschedule_hook( 'dealroot_ai_confirm' );
wp_unschedule_hook( 'dealroot_telegram_draft' );
wp_clear_scheduled_hook( 'dealroot_ai_ideas' );
wp_clear_scheduled_hook( 'dealroot_impact_monthly' );
wp_unschedule_hook( 'dealroot_remind_waiting' );
wp_clear_scheduled_hook( 'dealroot_morning' );
wp_unschedule_hook( 'dealroot_telegram_translate' );
wp_unschedule_hook( 'dealroot_telegram_voice' );
wp_unschedule_hook( 'dealroot_telegram_text' );
wp_unschedule_hook( 'dealroot_telegram_follow_up' );
delete_option( 'dealroot_impact_sent' );
wp_clear_scheduled_hook( 'dealroot_form_alarm' );
wp_clear_scheduled_hook( 'dealroot_outcome_check' );
delete_option( 'dealroot_form_alarm' );
delete_option( 'dealroot_mail_state' );
delete_option( 'dealroot_away' );
delete_option( 'dealroot_reply_style' );
delete_option( 'dealroot_inbox' );
delete_option( 'dealroot_visits_generation' );
delete_option( 'dealroot_ai_ideas' );
delete_option( 'dealroot_sheets' );
delete_option( 'dealroot_sheets_seen' );
delete_option( 'dealroot_sources_filled' );
delete_option( 'dealroot_search' );
delete_option( 'dealroot_search_terms_filled' );
delete_option( 'dealroot_bench' );
delete_option( 'dealroot_bench_result' );
delete_option( 'dealroot_voice_off' );
wp_clear_scheduled_hook( 'dealroot_bench_weekly' );
delete_transient( 'dealroot_search_access' );
delete_option( 'dealroot_shop_orders_since' );
delete_post_meta_by_key( '_dealroot_order' );
delete_transient( 'dealroot_sheets_access' );
wp_unschedule_hook( 'dealroot_send_sheets' );
wp_unschedule_hook( 'dealroot_sheets_pull' );
wp_unschedule_hook( 'dealroot_fill_source' );
wp_unschedule_hook( 'dealroot_fill_sources' );
wp_unschedule_hook( 'dealroot_search_lookup' );
wp_unschedule_hook( 'dealroot_fill_search_terms' );

// Telegram stops calling the site.
$dealroot_bot = get_option( 'dealroot_telegram_bot' );
if ( $dealroot_bot && ! empty( $dealroot_settings['telegram_token'] ) && preg_match( '/^\d+:[A-Za-z0-9_-]+$/', (string) $dealroot_settings['telegram_token'] ) ) {
	wp_remote_post( 'https://api.telegram.org/bot' . $dealroot_settings['telegram_token'] . '/deleteWebhook', array( 'timeout' => 5 ) );
}
delete_option( 'dealroot_telegram_bot' );
wp_clear_scheduled_hook( 'dealroot_geo_update' );
wp_clear_scheduled_hook( 'dealroot_geo_maxmind_update' );
wp_clear_scheduled_hook( 'dealroot_postcodes_update' );

if ( empty( $dealroot_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dealroot_leads, {$wpdb->prefix}dealroot_events, {$wpdb->prefix}dealroot_visits, {$wpdb->prefix}dealroot_forms, {$wpdb->prefix}dealroot_live, {$wpdb->prefix}dealroot_messages, {$wpdb->prefix}dealroot_oauth_tokens, {$wpdb->prefix}dealroot_oauth_clients" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

delete_option( 'dealroot_settings' );
delete_option( 'dealroot_db_version' );
delete_option( 'dealroot_forms' );
delete_option( 'dealroot_form_scan' );
delete_option( 'dealroot_form_scan_pages' );
delete_metadata( 'user', 0, 'dealroot_per_page', '', true );
delete_metadata( 'user', 0, 'dealroot_report', '', true );
delete_option( 'dealroot_onboarding_dismissed' );
delete_option( 'dealroot_forms_found' );
delete_option( 'dealroot_jotform' );
delete_option( 'dealroot_setup' );
delete_metadata( 'user', 0, 'dealroot_hide_first_steps', '', true );
delete_metadata( 'user', 0, 'dealroot_ask_history', '', true );
delete_metadata( 'user', 0, 'dealroot_ask_last', '', true );

// Rate limits and cached figures; they would expire on their own.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_dealroot_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_dealroot_' ) . '%'
	)
);

wp_clear_scheduled_hook( 'dealroot_daily_cleanup' );
wp_clear_scheduled_hook( 'dealroot_weekly_digest' );
