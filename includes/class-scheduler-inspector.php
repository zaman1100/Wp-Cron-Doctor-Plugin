<?php

defined( 'ABSPATH' ) || exit;

/**
 * Inspects Action Scheduler (WooCommerce and many plugins use it) when it is present.
 */
final class WP_Cron_Doctor_Scheduler_Inspector {
	const FAILED_WINDOW = 7 * DAY_IN_SECONDS;
	const CAP           = 100;

	public function inspect() {
		$empty = array(
			'available'    => false,
			'past_due'     => 0,
			'failed'       => 0,
			'stuck'        => 0,
			'capped'       => false,
			'failed_hooks' => array(),
		);
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return $empty;
		}

		$now       = time();
		$capped    = false;
		$past_due  = $this->count(
			array(
				'status'       => 'pending',
				'date'         => $now - 5 * MINUTE_IN_SECONDS,
				'date_compare' => '<=',
			),
			$capped
		);
		$failed    = $this->count(
			array(
				'status'       => 'failed',
				'date'         => $now - self::FAILED_WINDOW,
				'date_compare' => '>=',
			),
			$capped
		);
		$stuck     = $this->count(
			array(
				'status'       => 'in-progress',
				'date'         => $now - 15 * MINUTE_IN_SECONDS,
				'date_compare' => '<=',
			),
			$capped
		);

		return array(
			'available'    => true,
			'past_due'     => $past_due,
			'failed'       => $failed,
			'stuck'        => $stuck,
			'capped'       => $capped,
			'failed_hooks' => $failed > 0 ? $this->failed_hooks( $now ) : array(),
		);
	}

	/**
	 * Uses the store's real COUNT query when available; otherwise falls back to a capped id list.
	 */
	private function count( $args, &$capped ) {
		try {
			if ( class_exists( 'ActionScheduler' ) && method_exists( 'ActionScheduler', 'store' ) ) {
				$store = ActionScheduler::store();
				if ( $store && method_exists( $store, 'query_actions' ) ) {
					return (int) $store->query_actions( $args, 'count' );
				}
			}
			$args['per_page'] = self::CAP;
			$ids              = as_get_scheduled_actions( $args, 'ids' );
			$count            = is_array( $ids ) ? count( $ids ) : 0;
			if ( $count >= self::CAP ) {
				$capped = true;
			}
			return $count;
		} catch ( Throwable $e ) {
			return 0;
		}
	}

	private function failed_hooks( $now ) {
		try {
			$actions = as_get_scheduled_actions(
				array(
					'status'       => 'failed',
					'date'         => $now - self::FAILED_WINDOW,
					'date_compare' => '>=',
					'per_page'     => 50,
				),
				'OBJECT'
			);
		} catch ( Throwable $e ) {
			return array();
		}
		$hooks = array();
		foreach ( (array) $actions as $action ) {
			if ( is_object( $action ) && method_exists( $action, 'get_hook' ) ) {
				$hook           = (string) $action->get_hook();
				$hooks[ $hook ] = isset( $hooks[ $hook ] ) ? $hooks[ $hook ] + 1 : 1;
			}
		}
		arsort( $hooks );
		return array_slice( $hooks, 0, 5, true );
	}
}
