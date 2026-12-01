<?php

defined( 'ABSPATH' ) || exit;

/**
 * Lists and manages individual scheduled events.
 */
final class WP_Cron_Doctor_Event_Manager {
	const PER_PAGE = 50;

	/**
	 * Flattened event list.
	 *
	 * @return array[]
	 */
	public static function all() {
		$crons = _get_cron_array();
		$rows  = array();
		if ( ! is_array( $crons ) ) {
			return $rows;
		}
		$schedules = wp_get_schedules();
		$now       = time();
		$grace     = WP_Cron_Doctor_Config::grace_seconds();
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $events ) {
				if ( ! is_array( $events ) ) {
					continue;
				}
				foreach ( $events as $sig => $event ) {
					$schedule = isset( $event['schedule'] ) ? $event['schedule'] : false;
					$rows[]   = array(
						'timestamp' => (int) $timestamp,
						'hook'      => (string) $hook,
						'sig'       => (string) $sig,
						'schedule'  => $schedule,
						'interval'  => $schedule && isset( $schedules[ $schedule ]['interval'] ) ? (int) $schedules[ $schedule ]['interval'] : 0,
						'label'     => $schedule && isset( $schedules[ $schedule ]['display'] ) ? $schedules[ $schedule ]['display'] : '',
						'args'      => isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array(),
						'overdue'   => (int) $timestamp < $now - $grace,
						'orphan'    => ! has_action( $hook ),
						'invalid'   => $schedule && ! isset( $schedules[ $schedule ] ),
					);
				}
			}
		}
		return $rows;
	}

	/**
	 * @param array $args { filter: all|overdue|orphan|recurring|single; s: search; paged: int }
	 * @return array { rows, total, pages, paged }
	 */
	public static function query( $args = array() ) {
		$args   = wp_parse_args(
			$args,
			array(
				'filter' => 'all',
				's'      => '',
				'paged'  => 1,
			)
		);
		$search = strtolower( trim( (string) $args['s'] ) );
		$rows   = array();
		foreach ( self::all() as $row ) {
			switch ( $args['filter'] ) {
				case 'overdue':
					if ( ! $row['overdue'] ) {
						continue 2;
					}
					break;
				case 'orphan':
					if ( ! $row['orphan'] ) {
						continue 2;
					}
					break;
				case 'recurring':
					if ( ! $row['schedule'] ) {
						continue 2;
					}
					break;
				case 'single':
					if ( $row['schedule'] ) {
						continue 2;
					}
					break;
			}
			if ( '' !== $search && false === strpos( strtolower( $row['hook'] ), $search ) ) {
				$owners = strtolower( implode( ' ', WP_Cron_Doctor_Source_Resolver::for_hook( $row['hook'] ) ) );
				if ( false === strpos( $owners, $search ) ) {
					continue;
				}
			}
			$rows[] = $row;
		}
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $pages, max( 1, (int) $args['paged'] ) );
		return array(
			'rows'  => array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE ),
			'total' => $total,
			'pages' => $pages,
			'paged' => $paged,
		);
	}

	public static function counts() {
		$counts = array(
			'all'       => 0,
			'overdue'   => 0,
			'orphan'    => 0,
			'recurring' => 0,
			'single'    => 0,
		);
		foreach ( self::all() as $row ) {
			++$counts['all'];
			$counts[ $row['schedule'] ? 'recurring' : 'single' ]++;
			if ( $row['overdue'] ) {
				++$counts['overdue'];
			}
			if ( $row['orphan'] ) {
				++$counts['orphan'];
			}
		}
		return $counts;
	}

	public static function find( $timestamp, $hook, $sig ) {
		$crons = _get_cron_array();
		if ( is_array( $crons ) && isset( $crons[ $timestamp ][ $hook ][ $sig ] ) ) {
			return $crons[ $timestamp ][ $hook ][ $sig ];
		}
		return null;
	}

	/**
	 * Queues the event to run immediately, then pokes the cron runner.
	 *
	 * @return string 'queued', 'moved' or 'missing' / 'failed'.
	 */
	public static function run_now( $timestamp, $hook, $sig ) {
		$event = self::find( (int) $timestamp, $hook, $sig );
		if ( ! $event ) {
			return 'missing';
		}
		$args   = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
		$result = wp_schedule_single_event( time(), $hook, $args );
		if ( true === $result ) {
			spawn_cron();
			return 'queued';
		}
		// WordPress refuses an identical event within 10 minutes: move the existing one to "now".
		wp_unschedule_event( (int) $timestamp, $hook, $args );
		$schedule = isset( $event['schedule'] ) ? $event['schedule'] : false;
		$moved    = $schedule ? wp_schedule_event( time(), $schedule, $hook, $args ) : wp_schedule_single_event( time(), $hook, $args );
		if ( $moved ) {
			spawn_cron();
			return 'moved';
		}
		return 'failed';
	}

	public static function delete( $timestamp, $hook, $sig ) {
		$event = self::find( (int) $timestamp, $hook, $sig );
		if ( ! $event ) {
			return false;
		}
		$args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
		return false !== wp_unschedule_event( (int) $timestamp, $hook, $args );
	}

	public static function delete_hook( $hook ) {
		$count = wp_unschedule_hook( $hook );
		return is_int( $count ) ? $count : 0;
	}

	/**
	 * Hooks with no callbacks. Used by "clean orphans".
	 *
	 * @return string[]
	 */
	public static function orphan_hooks() {
		$hooks = array();
		foreach ( self::all() as $row ) {
			if ( $row['orphan'] ) {
				$hooks[ $row['hook'] ] = true;
			}
		}
		return array_keys( $hooks );
	}

	/**
	 * Display value for args. Masked by default because they can contain personal data.
	 */
	public static function format_args( $args ) {
		if ( empty( $args ) ) {
			return '';
		}
		if ( WP_Cron_Doctor_Config::get( 'mask_args' ) ) {
			/* translators: %d is the number of arguments. */
			return sprintf( _n( '%d argument (hidden)', '%d arguments (hidden)', count( $args ), 'wp-cron-doctor' ), count( $args ) );
		}
		$json = wp_json_encode( $args );
		return strlen( $json ) > 120 ? substr( $json, 0, 117 ) . '...' : $json;
	}
}
