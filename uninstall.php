<?php
/**
 * Removes the plugin's table and settings when it is deleted from the Plugins screen.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lsc_leads" ); // phpcs:ignore WordPress.DB
delete_option( 'lsc_settings' );
delete_option( 'lsc_db_version' );
