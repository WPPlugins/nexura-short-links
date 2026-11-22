<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package Nexura_Short_Links
 */
// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
$nexura_short_links_settings = get_option( 'nexura_settings', array() );
// Only remove data if the user has explicitly checked the "Remove Data on Uninstall" option
if ( isset( $nexura_short_links_settings['remove_data_uninstall'] ) && 1 == $nexura_short_links_settings['remove_data_uninstall'] ) {
	global $wpdb;
	// Drop custom tables
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nexura_links" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nexura_clicks" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nexura_groups" );
	// Delete plugin options
	delete_option( 'nexura_settings' );
	delete_option( 'nexura_db_version' );
	delete_option( 'nexura_digest_last_sent' );
	// Clear scheduled cron jobs
	wp_clear_scheduled_hook( 'nexura_email_digest_cron' );
}
