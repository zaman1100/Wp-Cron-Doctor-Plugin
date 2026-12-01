<?php

defined( 'ABSPATH' ) || exit;

/**
 * Tracks proof that WP-Cron really runs.
 *
 * Two independent signals are kept:
 *  - last_event:   the plugin's own hourly event executed (the strongest proof).
 *  - last_request: a genuine wp-cron.php request finished (the plugin's own loopback test is
 *                  excluded, otherwise the diagnosis would mask the very failure it looks for).
 */
final class WP_Cron_Doctor_Heartbeat {
	const OPTION_EVENT    = 'wp_cron_doctor_last_event';
	const OPTION_REQUEST  = 'wp_cron_doctor_last_request';
	const OPTION_ACTIVE   = 'wp_cron_doctor_activated_at';
	const LOOPBACK_TOKEN  = 'wp-cron-doctor-loopback-check';
	const REQUEST_THROTTLE = 300;

	public function register() {
		add_action( 'shutdown', array( $this, 'stamp_request' ) );
		add_action( 'wp_cron_doctor_hourly', array( $this, 'stamp_event' ), 5 );
	}

	public function stamp_request() {
		if ( ! defined( 'DOING_CRON' ) || ! DOING_CRON ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares a marker, no data is used.
		if ( isset( $_GET['doing_wp_cron'] ) && self::LOOPBACK_TOKEN === $_GET['doing_wp_cron'] ) {
			return;
		}
		$last = (int) get_option( self::OPTION_REQUEST, 0 );
		if ( time() - $last < self::REQUEST_THROTTLE ) {
			return;
		}
		update_option( self::OPTION_REQUEST, time(), false );
	}

	public function stamp_event() {
		update_option( self::OPTION_EVENT, time(), false );
	}

	public function get_last_request() {
		return (int) get_option( self::OPTION_REQUEST, 0 );
	}

	public function get_last_event() {
		return (int) get_option( self::OPTION_EVENT, 0 );
	}

	public function get_activated_at() {
		return (int) get_option( self::OPTION_ACTIVE, 0 );
	}
}
