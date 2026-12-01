<?php

defined( 'ABSPATH' ) || exit;

/**
 * Collects environment facts that commonly explain cron problems.
 */
final class WP_Cron_Doctor_Environment {
	/**
	 * Filters that other code can use to change or block cron behaviour.
	 *
	 * @return array<string,string> filter => severity weight ('block' or 'info').
	 */
	public static function watched_filters() {
		return array(
			'pre_get_ready_cron_jobs' => 'block',
			'pre_schedule_event'      => 'block',
			'pre_reschedule_event'    => 'block',
			'pre_unschedule_event'    => 'block',
			'pre_option_cron'         => 'block',
			'cron_request'            => 'info',
		);
	}

	public static function active_cron_filters() {
		$found = array();
		foreach ( self::watched_filters() as $filter => $weight ) {
			if ( has_filter( $filter ) ) {
				$found[ $filter ] = $weight;
			}
		}
		return $found;
	}

	public static function collect() {
		global $wp_version;
		return array(
			'wordpress'        => isset( $wp_version ) ? $wp_version : '',
			'php'              => PHP_VERSION,
			'memory_limit'     => (string) ini_get( 'memory_limit' ),
			'max_execution'    => (string) ini_get( 'max_execution_time' ),
			'object_cache'     => function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache(),
			'multisite'        => is_multisite(),
			'cron_disabled'    => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'cron_alternate'   => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'lock_timeout'     => defined( 'WP_CRON_LOCK_TIMEOUT' ) ? (int) WP_CRON_LOCK_TIMEOUT : 60,
			'cron_file'        => file_exists( ABSPATH . 'wp-cron.php' ),
			'maintenance_file' => file_exists( ABSPATH . '.maintenance' ),
			'cron_filters'     => array_keys( self::active_cron_filters() ),
			'wp_debug'         => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'timezone'         => wp_timezone_string(),
			'cron_url'         => site_url( 'wp-cron.php' ),
		);
	}
}
