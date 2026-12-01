<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes everything the plugin stored on one site.
 */
function wp_cron_doctor_uninstall_site() {
	$options = array(
		'wp_cron_doctor_state',
		'wp_cron_doctor_history',
		'wp_cron_doctor_settings',
		'wp_cron_doctor_badge',
		'wp_cron_doctor_alert_state',
		'wp_cron_doctor_exec_log',
		'wp_cron_doctor_db_version',
		'wp_cron_doctor_last_event',
		'wp_cron_doctor_last_request',
		'wp_cron_doctor_activated_at',
		// Legacy (1.x) options.
		'wp_cron_doctor_last_alert',
		'wp_cron_doctor_weekly_digest',
		'wp_cron_doctor_last_heartbeat',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	foreach ( array( 'wp_cron_doctor_loopback', 'wp_cron_doctor_record_lock', 'wp_cron_doctor_stale_lock' ) as $transient ) {
		delete_transient( $transient );
	}
	foreach ( array( 'wp_cron_doctor_hourly', 'wp_cron_doctor_daily_snapshot', 'wp_cron_doctor_weekly_digest' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wp_cron_doctor_site_id ) {
		switch_to_blog( $wp_cron_doctor_site_id );
		wp_cron_doctor_uninstall_site();
		restore_current_blog();
	}
} else {
	wp_cron_doctor_uninstall_site();
}
