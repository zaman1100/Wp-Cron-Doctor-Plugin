<?php

defined( 'ABSPATH' ) || exit;

/**
 * Persistence for the latest diagnosis, the history and a tiny autoloaded "badge".
 *
 * The full state is stored with autoload disabled so it is never loaded on front-end
 * requests. Only the small badge (status + timestamp + score) is autoloaded, which lets the
 * admin bar and other lightweight consumers avoid an extra query.
 */
final class WP_Cron_Doctor_State {
	const STATE_OPTION   = 'wp_cron_doctor_state';
	const HISTORY_OPTION = 'wp_cron_doctor_history';
	const BADGE_OPTION   = 'wp_cron_doctor_badge';
	const ALERT_OPTION   = 'wp_cron_doctor_alert_state';
	const LOG_OPTION     = 'wp_cron_doctor_exec_log';

	public static function get_state() {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	public static function update_state( $state ) {
		update_option( self::STATE_OPTION, $state, false );
		update_option(
			self::BADGE_OPTION,
			array(
				'status'    => isset( $state['status'] ) ? $state['status'] : 'ok',
				'timestamp' => isset( $state['timestamp'] ) ? (int) $state['timestamp'] : time(),
				'score'     => isset( $state['score'] ) ? (int) $state['score'] : 100,
			),
			true
		);
	}

	public static function get_badge() {
		$badge = get_option( self::BADGE_OPTION, array() );
		return is_array( $badge ) ? $badge : array();
	}

	public static function get_history() {
		$history = get_option( self::HISTORY_OPTION, array() );
		return is_array( $history ) ? $history : array();
	}

	public static function update_history( $history ) {
		update_option( self::HISTORY_OPTION, $history, false );
	}

	/**
	 * True when the monitor itself has not produced a diagnosis recently.
	 *
	 * The hourly check is a cron event, so a stale monitor is itself strong evidence that
	 * cron is not running.
	 */
	public static function is_stale( $timestamp = null ) {
		if ( null === $timestamp ) {
			$badge     = self::get_badge();
			$timestamp = isset( $badge['timestamp'] ) ? (int) $badge['timestamp'] : 0;
		}
		if ( ! $timestamp ) {
			return false; // Nothing recorded yet: not stale, just new.
		}
		return ( time() - (int) $timestamp ) > WP_Cron_Doctor_Config::stale_seconds();
	}
}
