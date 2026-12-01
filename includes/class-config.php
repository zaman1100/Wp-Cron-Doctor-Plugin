<?php

defined( 'ABSPATH' ) || exit;

/**
 * Central access to plugin settings and their defaults.
 */
final class WP_Cron_Doctor_Config {
	const OPTION = 'wp_cron_doctor_settings';

	public static function defaults() {
		return array(
			'alerts_enabled' => false,
			'digest_enabled' => false,
			'alert_email'    => '',
			'extra_emails'   => '',
			'webhook_url'    => '',
			'ping_url'       => '',
			'health_token'   => '',
			'cooldown'       => 24,
			'history_length' => 90,
			'grace_minutes'  => 5,
			'stale_hours'    => 3,
			'log_enabled'    => true,
			'mask_args'      => true,
		);
	}

	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array_merge( self::defaults(), $stored );
	}

	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Every address that should receive alert emails.
	 *
	 * @return string[]
	 */
	public static function recipients() {
		$primary = (string) self::get( 'alert_email' );
		$list    = array( '' !== $primary ? $primary : (string) get_option( 'admin_email' ) );
		$extras  = preg_split( '/[\s,;]+/', (string) self::get( 'extra_emails' ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $extras as $extra ) {
			$list[] = $extra;
		}
		$clean = array();
		foreach ( $list as $address ) {
			$address = sanitize_email( $address );
			if ( is_email( $address ) ) {
				$clean[ strtolower( $address ) ] = $address;
			}
		}
		return array_values( $clean );
	}

	public static function grace_seconds() {
		return max( 1, (int) self::get( 'grace_minutes' ) ) * MINUTE_IN_SECONDS;
	}

	public static function stale_seconds() {
		return max( 1, (int) self::get( 'stale_hours' ) ) * HOUR_IN_SECONDS;
	}
}
