<?php
/**
 * Removes the plugin's options, tokens and cached data.
 * Job data saved on Gravity Forms entries is kept.
 *
 * @package WPJobAdder
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wpja_settings' );
delete_option( 'wpja_tokens' );
delete_option( 'wpja_cache_version' );
delete_option( 'wpja_connection_alert_sent' );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of this plugin's transients.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_wpja_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_wpja_' ) . '%'
	)
);
