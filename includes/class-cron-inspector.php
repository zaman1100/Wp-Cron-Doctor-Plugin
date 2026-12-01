<?php

defined( 'ABSPATH' ) || exit;

/**
 * Reads the cron array and the runtime signals and returns raw facts (no judgement).
 */
final class WP_Cron_Doctor_Cron_Inspector {
	const MAX_GROUPS         = 20;
	const MAX_SAMPLE         = 10;
	const LOOPBACK_CACHE_KEY = 'wp_cron_doctor_loopback';
	const LOOPBACK_CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * @param array $opts {
	 *     @type int  $loopback_timeout Seconds to wait for the loopback request.
	 *     @type bool $force_loopback   Bypass the 5 minute loopback cache.
	 * }
	 */
	public function inspect( $opts = array() ) {
		$opts      = wp_parse_args(
			$opts,
			array(
				'loopback_timeout' => 5,
				'force_loopback'   => false,
			)
		);
		$crons     = _get_cron_array();
		$crons     = is_array( $crons ) ? $crons : array();
		$now       = time();
		$grace     = WP_Cron_Doctor_Config::grace_seconds();
		$schedules = wp_get_schedules();

		$total_events  = 0;
		$total_overdue = 0;
		$oldest        = 0;
		$groups        = array();
		$seen          = array();
		$invalid       = array();
		$has_callback  = array();
		$orphans       = array();

		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			$timestamp = (int) $timestamp;
			foreach ( $hooks as $hook => $events ) {
				if ( ! is_array( $events ) ) {
					continue;
				}
				if ( ! isset( $has_callback[ $hook ] ) ) {
					$has_callback[ $hook ] = (bool) has_action( $hook );
				}
				foreach ( $events as $sig => $event ) {
					++$total_events;
					$schedule = isset( $event['schedule'] ) ? $event['schedule'] : false;

					if ( ! $has_callback[ $hook ] ) {
						$orphans[ $hook ] = isset( $orphans[ $hook ] ) ? $orphans[ $hook ] + 1 : 1;
					}
					if ( $schedule ) {
						if ( ! isset( $schedules[ $schedule ] ) ) {
							$invalid[ $hook ] = isset( $invalid[ $hook ] ) ? $invalid[ $hook ] + 1 : 1;
						}
						$key          = $hook . '|' . $sig;
						$seen[ $key ] = isset( $seen[ $key ] ) ? $seen[ $key ] + 1 : 1;
					}
					if ( $timestamp < $now - $grace ) {
						++$total_overdue;
						if ( ! $oldest || $timestamp < $oldest ) {
							$oldest = $timestamp;
						}
						if ( ! isset( $groups[ $hook ] ) ) {
							$groups[ $hook ] = array(
								'hook'      => $hook,
								'count'     => 0,
								'oldest_ts' => $timestamp,
								'schedule'  => $schedule,
							);
						}
						++$groups[ $hook ]['count'];
						if ( $timestamp < $groups[ $hook ]['oldest_ts'] ) {
							$groups[ $hook ]['oldest_ts'] = $timestamp;
						}
					}
				}
			}
		}

		$duplicates = array();
		foreach ( $seen as $key => $count ) {
			if ( $count > 1 ) {
				$hook                = strstr( $key, '|', true );
				$duplicates[ $hook ] = ( isset( $duplicates[ $hook ] ) ? $duplicates[ $hook ] : 0 ) + $count - 1;
			}
		}

		uasort(
			$groups,
			static function ( $a, $b ) {
				return $a['oldest_ts'] <=> $b['oldest_ts'];
			}
		);

		$heartbeat = new WP_Cron_Doctor_Heartbeat();

		return array(
			'disabled'          => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'alternate'         => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'total_events'      => $total_events,
			'cron_bytes'        => strlen( maybe_serialize( $crons ) ),
			'total_overdue'     => $total_overdue,
			'oldest_overdue_ts' => $oldest,
			'overdue_groups'    => array_slice( array_values( $groups ), 0, self::MAX_GROUPS ),
			'overdue_hooks'     => count( $groups ),
			'duplicates'        => $duplicates,
			'invalid_schedules' => $invalid,
			'orphans'           => $orphans,
			'stuck_locks'       => $this->stuck_locks( $now ),
			'cron_filters'      => WP_Cron_Doctor_Environment::active_cron_filters(),
			'maintenance'       => file_exists( ABSPATH . '.maintenance' ),
			'loopback'          => $this->loopback( (int) $opts['loopback_timeout'], (bool) $opts['force_loopback'] ),
			'heartbeat_event'   => $heartbeat->get_last_event(),
			'heartbeat_request' => $heartbeat->get_last_request(),
			'activated_at'      => $heartbeat->get_activated_at(),
			'recent_failures'   => WP_Cron_Doctor_Execution_Logger::recent_failures(),
		);
	}

	/**
	 * A lock that outlives WP_CRON_LOCK_TIMEOUT by a wide margin means a run died part-way.
	 * WordPress itself ignores such a lock, so it is a symptom, not a blocker.
	 */
	private function stuck_locks( $now ) {
		$stuck = array();
		$lock  = get_transient( 'doing_cron' );
		if ( is_numeric( $lock ) ) {
			$lock_timestamp = (float) $lock;
			if ( $lock_timestamp > 0 && $now - $lock_timestamp > 15 * MINUTE_IN_SECONDS ) {
				$stuck[] = array(
					'timestamp' => (int) $lock_timestamp,
					'age'       => (int) ( $now - $lock_timestamp ),
				);
			}
		}
		return $stuck;
	}

	private function loopback( $timeout, $force ) {
		if ( ! $force ) {
			$cached = get_transient( self::LOOPBACK_CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['ok'] ) ) {
				return $cached;
			}
		}

		$response = wp_remote_get(
			add_query_arg( 'doing_wp_cron', WP_Cron_Doctor_Heartbeat::LOOPBACK_TOKEN, site_url( 'wp-cron.php' ) ),
			array(
				'timeout'   => max( 1, $timeout ),
				'blocking'  => true,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
			)
		);

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
			$result  = array(
				'ok'      => false,
				'kind'    => self::classify_error( $message ),
				'status'  => 0,
				'message' => $message,
			);
		} else {
			$status = (int) wp_remote_retrieve_response_code( $response );
			$result = array(
				'ok'      => $status >= 200 && $status < 400,
				'kind'    => $status >= 200 && $status < 400 ? 'ok' : self::classify_status( $status ),
				'status'  => $status,
				'message' => '',
			);
		}
		$result['checked_at'] = time();

		set_transient( self::LOOPBACK_CACHE_KEY, $result, self::LOOPBACK_CACHE_TTL );
		return $result;
	}

	public static function classify_error( $message ) {
		$message = strtolower( (string) $message );
		if ( false !== strpos( $message, 'curl error 28' ) || false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'timeout' ) ) {
			return 'timeout';
		}
		if ( false !== strpos( $message, 'curl error 6' ) || false !== strpos( $message, 'resolve host' ) || false !== strpos( $message, 'getaddrinfo' ) ) {
			return 'dns';
		}
		if ( false !== strpos( $message, 'curl error 60' ) || false !== strpos( $message, 'curl error 35' ) || false !== strpos( $message, 'ssl' ) ) {
			return 'ssl';
		}
		if ( false !== strpos( $message, 'curl error 7' ) || false !== strpos( $message, 'connection refused' ) || false !== strpos( $message, 'failed to connect' ) ) {
			return 'connect';
		}
		return 'error';
	}

	public static function classify_status( $status ) {
		switch ( (int) $status ) {
			case 401:
				return 'auth';
			case 403:
				return 'blocked';
			case 404:
				return 'missing';
			case 429:
				return 'rate_limited';
			case 503:
				return 'unavailable';
			default:
				return $status >= 500 ? 'server_error' : 'http_error';
		}
	}
}
