<?php

defined( 'ABSPATH' ) || exit;

/**
 * Runs a diagnosis and stores the result.
 *
 * Modes:
 *  - auto:   scheduled check. Updates state, appends to history when something changed (or
 *            once a day), and lets alerts/pings fire.
 *  - manual: a person pressed "Refresh". Updates state only, so repeated clicks cannot
 *            fill the history, and no alerts are sent.
 */
final class WP_Cron_Doctor_Recorder {
	const MAX_HISTORY_LENGTH = 365;
	const DAILY_POINT        = 20 * HOUR_IN_SECONDS;

	public function register() {
		add_action( 'wp_cron_doctor_hourly', array( $this, 'run_scheduled' ), 10 );
	}

	public function run_scheduled() {
		$this->record( 'auto' );
	}

	/**
	 * @param string $mode          'auto' or 'manual'.
	 * @param array  $inspect_opts  Options passed to the cron inspector.
	 * @return array The snapshot.
	 */
	public function record( $mode = 'auto', $inspect_opts = array() ) {
		$previous  = WP_Cron_Doctor_State::get_state();
		$cron      = ( new WP_Cron_Doctor_Cron_Inspector() )->inspect( 'manual' === $mode ? array_merge( array( 'force_loopback' => true ), $inspect_opts ) : $inspect_opts );
		$scheduler = ( new WP_Cron_Doctor_Scheduler_Inspector() )->inspect();
		$diagnoser = new WP_Cron_Doctor_Diagnoser();
		$findings  = $diagnoser->diagnose( $cron, $scheduler );
		$status    = $this->status_from_findings( $findings );
		$score     = $diagnoser->score( $findings );
		$now       = time();

		$snapshot = array(
			'timestamp'        => $now,
			'status'           => $status,
			'score'            => $score,
			'overdue'          => absint( $cron['total_overdue'] ),
			'action_scheduler' => $scheduler['available'] ? (int) $scheduler['past_due'] + (int) $scheduler['failed'] + (int) $scheduler['stuck'] : null,
			'findings'         => wp_list_pluck( $findings, 'code' ),
		);

		$state = array(
			'timestamp'      => $now,
			'status'         => $status,
			'score'          => $score,
			'mode'           => $mode,
			'summary'        => array(
				'overdue_events'             => absint( $cron['total_overdue'] ),
				'total_events'               => (int) $cron['total_events'],
				'cron_bytes'                 => (int) $cron['cron_bytes'],
				'stuck_locks'                => count( $cron['stuck_locks'] ),
				'action_scheduler_past_due'  => (int) $scheduler['past_due'],
				'action_scheduler_failed'    => (int) $scheduler['failed'],
				'action_scheduler_stuck'     => (int) $scheduler['stuck'],
				'action_scheduler_available' => (bool) $scheduler['available'],
				'last_cron_event'            => (int) $cron['heartbeat_event'],
				'last_cron_request'          => (int) $cron['heartbeat_request'],
				'loopback_ok'                => ! empty( $cron['loopback']['ok'] ),
				'loopback_kind'              => isset( $cron['loopback']['kind'] ) ? $cron['loopback']['kind'] : '',
				'cron_disabled'              => ! empty( $cron['disabled'] ),
				'duplicates'                 => array_sum( $cron['duplicates'] ),
				'orphan_hooks'               => count( $cron['orphans'] ),
			),
			'overdue_groups' => $cron['overdue_groups'],
			'findings'       => $findings,
		);

		WP_Cron_Doctor_State::update_state( $state );

		if ( 'auto' === $mode ) {
			$this->append_history( $snapshot );
		}

		/**
		 * Fires after every diagnosis.
		 *
		 * @param array  $snapshot Compact snapshot.
		 * @param array  $state    Full state that was stored.
		 * @param array  $previous Previous full state (empty on the first run).
		 * @param string $mode     'auto' or 'manual'.
		 */
		do_action( 'wp_cron_doctor_snapshot_recorded', $snapshot, $state, $previous, $mode );

		return $snapshot;
	}

	private function append_history( $snapshot ) {
		$history  = WP_Cron_Doctor_State::get_history();
		$latest   = reset( $history );
		$changed  = ! is_array( $latest )
			|| ! isset( $latest['status'], $latest['findings'], $latest['timestamp'] )
			|| $latest['status'] !== $snapshot['status']
			|| $latest['findings'] !== $snapshot['findings']
			|| ( $snapshot['timestamp'] - (int) $latest['timestamp'] ) >= self::DAILY_POINT;
		if ( ! $changed ) {
			return;
		}

		$length = min( self::MAX_HISTORY_LENGTH, max( 1, absint( WP_Cron_Doctor_Config::get( 'history_length' ) ) ) );
		$cutoff = $snapshot['timestamp'] - $length * DAY_IN_SECONDS;
		$keep   = array();
		foreach ( $history as $entry ) {
			if ( is_array( $entry ) && isset( $entry['timestamp'] ) && $entry['timestamp'] >= $cutoff ) {
				$keep[] = $entry;
			}
		}
		array_unshift( $keep, $snapshot );
		WP_Cron_Doctor_State::update_history( array_slice( $keep, 0, 2 * self::MAX_HISTORY_LENGTH ) );
	}

	/**
	 * Worst severity wins; info and ok never raise the status.
	 */
	public function status_from_findings( $findings ) {
		$status = 'ok';
		foreach ( $findings as $finding ) {
			if ( 'critical' === $finding['severity'] ) {
				return 'critical';
			}
			if ( 'warning' === $finding['severity'] ) {
				$status = 'warning';
			}
		}
		return $status;
	}
}
