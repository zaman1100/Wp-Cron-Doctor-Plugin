<?php

defined( 'ABSPATH' ) || exit;

/**
 * Manage and monitor cron health from the command line.
 *
 * ## EXAMPLES
 *
 *     wp cron-doctor status
 *     wp cron-doctor check          # exit code 0 = ok, 1 = warning, 2 = critical
 *     wp cron-doctor events --overdue
 *     wp cron-doctor clean --orphans --yes
 */
final class WP_Cron_Doctor_CLI {
	/**
	 * Runs a fresh diagnosis and prints the findings.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or yaml. Default table.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function status( $args, $assoc_args ) {
		( new WP_Cron_Doctor_Recorder() )->record( 'manual' );
		$state = WP_Cron_Doctor_State::get_state();
		$this->print_state( $state, $assoc_args );
	}

	/**
	 * Runs a diagnosis, records it, and exits with a monitoring-friendly code.
	 *
	 * Exit codes: 0 ok, 1 warning, 2 critical.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function check( $args, $assoc_args ) {
		( new WP_Cron_Doctor_Recorder() )->record( 'auto' );
		$state = WP_Cron_Doctor_State::get_state();
		$this->print_state( $state, $assoc_args );
		$codes = array(
			'ok'       => 0,
			'warning'  => 1,
			'critical' => 2,
		);
		$code  = isset( $codes[ $state['status'] ] ) ? $codes[ $state['status'] ] : 0;
		if ( $code ) {
			WP_CLI::halt( $code );
		}
	}

	/**
	 * Lists scheduled events with their owners.
	 *
	 * ## OPTIONS
	 *
	 * [--overdue]
	 * : Only overdue events.
	 *
	 * [--orphans]
	 * : Only events whose hook has no callbacks.
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml. Default table.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function events( $args, $assoc_args ) {
		$filter = 'all';
		if ( ! empty( $assoc_args['overdue'] ) ) {
			$filter = 'overdue';
		} elseif ( ! empty( $assoc_args['orphans'] ) ) {
			$filter = 'orphan';
		}
		$page  = 1;
		$items = array();
		do {
			$result = WP_Cron_Doctor_Event_Manager::query(
				array(
					'filter' => $filter,
					'paged'  => $page,
				)
			);
			foreach ( $result['rows'] as $row ) {
				$items[] = array(
					'hook'     => $row['hook'],
					'next_run' => gmdate( 'Y-m-d H:i:s', $row['timestamp'] ),
					'schedule' => $row['schedule'] ? $row['schedule'] : 'single',
					'owner'    => implode( ', ', WP_Cron_Doctor_Source_Resolver::for_hook( $row['hook'] ) ),
					'overdue'  => $row['overdue'] ? 'yes' : 'no',
				);
			}
			++$page;
		} while ( $page <= $result['pages'] );

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		WP_CLI\Utils\format_items( $format, $items, array( 'hook', 'next_run', 'schedule', 'owner', 'overdue' ) );
	}

	/**
	 * Removes clutter from the cron array.
	 *
	 * ## OPTIONS
	 *
	 * [--orphans]
	 * : Delete every event whose hook has no callbacks. Hooks registered only in some contexts can look orphaned, so review first with "events --orphans".
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function clean( $args, $assoc_args ) {
		if ( empty( $assoc_args['orphans'] ) ) {
			WP_CLI::error( 'Nothing to clean. Pass --orphans.' );
		}
		$hooks = WP_Cron_Doctor_Event_Manager::orphan_hooks();
		if ( empty( $hooks ) ) {
			WP_CLI::success( 'No orphaned hooks found.' );
			return;
		}
		WP_CLI::confirm( sprintf( 'Delete all events for %d hook(s): %s?', count( $hooks ), implode( ', ', $hooks ) ), $assoc_args );
		$removed = 0;
		foreach ( $hooks as $hook ) {
			$removed += WP_Cron_Doctor_Event_Manager::delete_hook( $hook );
		}
		WP_CLI::success( sprintf( 'Removed %d event(s).', $removed ) );
	}

	/**
	 * Prints the support report as JSON.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function report( $args, $assoc_args ) {
		WP_CLI::print_value( WP_Cron_Doctor_Report::build(), array( 'format' => 'json' ) );
	}

	private function print_state( $state, $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		if ( in_array( $format, array( 'json', 'yaml' ), true ) ) {
			WP_CLI::print_value( $state, array( 'format' => $format ) );
			return;
		}
		WP_CLI::log( sprintf( 'Status: %s   Health score: %d/100', strtoupper( $state['status'] ), $state['score'] ) );
		$items = array();
		foreach ( $state['findings'] as $finding ) {
			$items[] = array(
				'severity' => $finding['severity'],
				'code'     => $finding['code'],
				'symptom'  => $finding['symptom'],
			);
		}
		WP_CLI\Utils\format_items( 'table', $items, array( 'severity', 'code', 'symptom' ) );
	}
}
