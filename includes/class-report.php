<?php

defined( 'ABSPATH' ) || exit;

/**
 * Builds a support report that is safe to paste into a ticket: no secrets, no event arguments.
 */
final class WP_Cron_Doctor_Report {
	public static function build() {
		$settings = WP_Cron_Doctor_Config::all();
		foreach ( array( 'health_token', 'webhook_url', 'ping_url', 'alert_email', 'extra_emails' ) as $secret ) {
			$settings[ $secret ] = '' === (string) $settings[ $secret ] ? '' : '[set]';
		}

		$hooks = array();
		foreach ( WP_Cron_Doctor_Event_Manager::all() as $row ) {
			if ( ! isset( $hooks[ $row['hook'] ] ) ) {
				$hooks[ $row['hook'] ] = array(
					'count'    => 0,
					'schedule' => $row['schedule'],
					'overdue'  => 0,
					'orphan'   => $row['orphan'],
					'owner'    => WP_Cron_Doctor_Source_Resolver::for_hook( $row['hook'] ),
				);
			}
			++$hooks[ $row['hook'] ]['count'];
			if ( $row['overdue'] ) {
				++$hooks[ $row['hook'] ]['overdue'];
			}
		}

		return array(
			'generated_at' => gmdate( 'c' ),
			'plugin'       => WP_CRON_DOCTOR_VERSION,
			'environment'  => WP_Cron_Doctor_Environment::collect(),
			'settings'     => $settings,
			'state'        => WP_Cron_Doctor_State::get_state(),
			'history'      => array_slice( WP_Cron_Doctor_State::get_history(), 0, 30 ),
			'heartbeat'    => array(
				'last_event'   => ( new WP_Cron_Doctor_Heartbeat() )->get_last_event(),
				'last_request' => ( new WP_Cron_Doctor_Heartbeat() )->get_last_request(),
				'activated_at' => ( new WP_Cron_Doctor_Heartbeat() )->get_activated_at(),
			),
			'hooks'        => $hooks,
			'hook_stats'   => WP_Cron_Doctor_Execution_Logger::stats(),
			'recent_runs'  => array_slice( WP_Cron_Doctor_Execution_Logger::get_log(), 0, 50 ),
		);
	}
}
