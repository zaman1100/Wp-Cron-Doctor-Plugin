<?php

defined( 'ABSPATH' ) || exit;

/**
 * Records how every due cron hook ran: duration, memory, and whether it finished.
 *
 * Instrumentation is attached only inside genuine cron requests and only for the hooks that
 * are actually due, so normal page loads pay nothing. If PHP dies inside a hook the shutdown
 * handler records which hook it was and the fatal error message.
 */
final class WP_Cron_Doctor_Execution_Logger {
	const MAX_ENTRIES = 300;

	private $stack    = array();
	private $buffer   = array();
	private $attached = array();

	public function register() {
		add_action( 'wp_loaded', array( $this, 'attach' ), 99999 );
		add_action( 'shutdown', array( $this, 'flush' ), 1 );
	}

	public function attach() {
		if ( ! defined( 'DOING_CRON' ) || ! DOING_CRON || ! WP_Cron_Doctor_Config::get( 'log_enabled' ) ) {
			return;
		}
		$ready = function_exists( 'wp_get_ready_cron_jobs' ) ? wp_get_ready_cron_jobs() : array();
		foreach ( (array) $ready as $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( array_keys( $hooks ) as $hook ) {
				if ( isset( $this->attached[ $hook ] ) ) {
					continue;
				}
				$this->attached[ $hook ] = true;
				add_action( $hook, array( $this, 'start' ), -99999, 0 );
				add_action( $hook, array( $this, 'end' ), 99999, 0 );
			}
		}
	}

	public function start() {
		$this->stack[] = array(
			'hook' => current_filter(),
			'time' => microtime( true ),
			'mem'  => memory_get_usage(),
		);
	}

	public function end() {
		$hook = current_filter();
		for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
			if ( $this->stack[ $i ]['hook'] === $hook ) {
				$entry = $this->stack[ $i ];
				array_splice( $this->stack, $i, 1 );
				$this->buffer[] = $this->entry( $hook, 'ok', $entry, '' );
				return;
			}
		}
	}

	public function flush() {
		if ( ! empty( $this->stack ) ) {
			$error   = error_get_last();
			$fatal   = $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true );
			// Keep only the first line: PHP appends a long stack trace to uncaught errors.
			$first   = $fatal ? strtok( wp_strip_all_tags( $error['message'] ), "\n" ) : '';
			$message = $fatal ? $first . ' (' . wp_basename( $error['file'] ) . ':' . (int) $error['line'] . ')' : '';
			foreach ( $this->stack as $open ) {
				$this->buffer[] = $this->entry( $open['hook'], $fatal ? 'fatal' : 'incomplete', $open, $message );
			}
			$this->stack = array();
		}
		if ( empty( $this->buffer ) ) {
			return;
		}
		$log = self::get_log();
		$log = array_merge( array_reverse( $this->buffer ), $log );
		$log = array_slice( $log, 0, self::MAX_ENTRIES );
		update_option( WP_Cron_Doctor_State::LOG_OPTION, $log, false );
		$this->buffer = array();
	}

	private function entry( $hook, $status, $open, $message ) {
		return array(
			't'  => time(),
			'h'  => $hook,
			'ms' => (int) round( ( microtime( true ) - $open['time'] ) * 1000 ),
			'kb' => max( 0, (int) round( ( memory_get_usage() - $open['mem'] ) / 1024 ) ),
			's'  => $status,
			'm'  => substr( $message, 0, 300 ),
		);
	}

	public static function get_log() {
		$log = get_option( WP_Cron_Doctor_State::LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Failed hooks in the last 24 hours as hook => failure count.
	 */
	public static function recent_failures() {
		$since    = time() - DAY_IN_SECONDS;
		$failures = array();
		foreach ( self::get_log() as $entry ) {
			if ( isset( $entry['t'], $entry['s'], $entry['h'] ) && $entry['t'] >= $since && 'ok' !== $entry['s'] ) {
				$failures[ $entry['h'] ] = isset( $failures[ $entry['h'] ] ) ? $failures[ $entry['h'] ] + 1 : 1;
			}
		}
		arsort( $failures );
		return $failures;
	}

	/**
	 * Per-hook aggregates computed from the log.
	 */
	public static function stats() {
		$stats = array();
		foreach ( self::get_log() as $entry ) {
			if ( ! isset( $entry['h'], $entry['t'], $entry['s'], $entry['ms'] ) ) {
				continue;
			}
			$hook = $entry['h'];
			if ( ! isset( $stats[ $hook ] ) ) {
				$stats[ $hook ] = array(
					'hook'     => $hook,
					'runs'     => 0,
					'failures' => 0,
					'total_ms' => 0,
					'max_ms'   => 0,
					'last'     => 0,
				);
			}
			++$stats[ $hook ]['runs'];
			$stats[ $hook ]['total_ms'] += (int) $entry['ms'];
			$stats[ $hook ]['max_ms']    = max( $stats[ $hook ]['max_ms'], (int) $entry['ms'] );
			$stats[ $hook ]['last']      = max( $stats[ $hook ]['last'], (int) $entry['t'] );
			if ( 'ok' !== $entry['s'] ) {
				++$stats[ $hook ]['failures'];
			}
		}
		foreach ( $stats as &$row ) {
			$row['avg_ms'] = $row['runs'] ? (int) round( $row['total_ms'] / $row['runs'] ) : 0;
		}
		unset( $row );
		uasort(
			$stats,
			static function ( $a, $b ) {
				return array( $b['failures'], $b['max_ms'] ) <=> array( $a['failures'], $a['max_ms'] );
			}
		);
		return array_values( $stats );
	}
}
