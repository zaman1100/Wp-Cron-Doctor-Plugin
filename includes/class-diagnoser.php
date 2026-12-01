<?php

defined( 'ABSPATH' ) || exit;

/**
 * Turns raw facts into findings with a severity: critical, warning, info or ok.
 */
final class WP_Cron_Doctor_Diagnoser {
	const SEVERITY_ORDER = array(
		'critical' => 0,
		'warning'  => 1,
		'info'     => 2,
		'ok'       => 3,
	);

	public function diagnose( $cron, $scheduler ) {
		$findings = array();
		$now      = time();
		$stale    = WP_Cron_Doctor_Config::stale_seconds();
		$disabled = ! empty( $cron['disabled'] );

		$last_event = isset( $cron['heartbeat_event'] ) ? (int) $cron['heartbeat_event'] : 0;
		$activated  = isset( $cron['activated_at'] ) ? (int) $cron['activated_at'] : 0;
		$cron_alive = $last_event && ( $now - $last_event ) <= $stale;

		// 1. Is cron actually executing anything? (the plugin's own hourly event is the proof).
		if ( $last_event && ! $cron_alive ) {
			$findings[] = $this->not_running( $disabled, 'critical', $now - $last_event );
		} elseif ( ! $last_event && $activated && ( $now - $activated ) > $stale ) {
			$findings[] = $this->not_running( $disabled, 'warning', 0 );
		}

		// 2. Cron mode information.
		if ( $disabled && $cron_alive ) {
			$findings[] = $this->finding(
				'DISABLE_WP_CRON',
				__( 'The visitor-triggered WordPress cron runner is disabled, and a server-side runner is working.', 'wp-cron-doctor' ),
				__( 'Nothing to do. Keep the server cron job in place; removing it would stop all scheduled tasks.', 'wp-cron-doctor' ),
				'info'
			);
		}
		if ( ! empty( $cron['alternate'] ) ) {
			$findings[] = $this->finding(
				'ALTERNATE_WP_CRON',
				__( 'ALTERNATE_WP_CRON is enabled, so cron runs through a redirect on normal page requests.', 'wp-cron-doctor' ),
				__( 'This is only needed when loopback requests fail. If loopbacks work, a server cron job is more reliable.', 'wp-cron-doctor' ),
				'info'
			);
		}

		// 3. Overdue events.
		$overdue_count = isset( $cron['total_overdue'] ) ? absint( $cron['total_overdue'] ) : 0;
		if ( $overdue_count > 0 ) {
			$oldest_ts  = isset( $cron['oldest_overdue_ts'] ) ? (int) $cron['oldest_overdue_ts'] : 0;
			$oldest_age = $oldest_ts ? max( 0, $now - $oldest_ts ) : 0;
			$severity   = $oldest_age >= 15 * MINUTE_IN_SECONDS ? 'warning' : 'info';
			$findings[] = $this->finding(
				'OVERDUE_EVENTS',
				sprintf(
					/* translators: 1: number of overdue events, 2: how long the oldest one has been waiting. */
					_n( '%1$d scheduled event is overdue (oldest: %2$s).', '%1$d scheduled events are overdue (oldest: %2$s).', $overdue_count, 'wp-cron-doctor' ),
					$overdue_count,
					$oldest_age ? human_time_diff( $now - $oldest_age, $now ) : __( 'just now', 'wp-cron-doctor' )
				),
				__( 'Verify that wp-cron.php is being triggered regularly, then use the Events tab to find the affected hooks.', 'wp-cron-doctor' ),
				$severity
			);
		}

		// 4. Crashed runs.
		if ( ! empty( $cron['stuck_locks'] ) ) {
			$findings[] = $this->finding(
				'STUCK_LOCKS',
				__( 'A cron run started more than 15 minutes ago and never released its lock.', 'wp-cron-doctor' ),
				__( 'WordPress ignores locks older than WP_CRON_LOCK_TIMEOUT, so this is not blocking cron, but it means a run crashed, usually from a fatal error or timeout inside one scheduled hook. Check the Activity tab and the PHP error log.', 'wp-cron-doctor' ),
				'warning'
			);
		}
		if ( ! empty( $cron['recent_failures'] ) ) {
			$hooks      = array_slice( array_keys( $cron['recent_failures'] ), 0, 3 );
			$findings[] = $this->finding(
				'EVENT_FAILURES',
				sprintf(
					/* translators: %s is a list of hook names. */
					__( 'Scheduled hooks crashed or did not finish in the last 24 hours: %s.', 'wp-cron-doctor' ),
					implode( ', ', $hooks )
				),
				__( 'A fatal error inside a hook can stop every event queued behind it. Open the Activity tab for details and fix or disable the owning plugin.', 'wp-cron-doctor' ),
				'warning'
			);
		}

		// 5. Loopback.
		$loopback = isset( $cron['loopback'] ) && is_array( $cron['loopback'] ) ? $cron['loopback'] : array( 'ok' => true );
		if ( empty( $loopback['ok'] ) ) {
			$severity = 'critical';
			if ( $disabled ) {
				$severity = $cron_alive ? 'info' : 'warning';
			} elseif ( $cron_alive ) {
				$severity = 'warning';
			}
			$findings[] = $this->finding(
				'LOOPBACK_FAILURE',
				$this->loopback_symptom( $loopback ),
				$this->loopback_fix( $loopback, $disabled ),
				$severity
			);
		}
		if ( ! empty( $cron['maintenance'] ) ) {
			$findings[] = $this->finding(
				'MAINTENANCE_MODE',
				__( 'A .maintenance file is present, so WordPress answers requests with a maintenance page.', 'wp-cron-doctor' ),
				__( 'If no update is running, delete the stale .maintenance file from the WordPress root; cron requests are failing while it exists.', 'wp-cron-doctor' ),
				'warning'
			);
		}

		// 6. Things that change cron behaviour.
		if ( ! empty( $cron['cron_filters'] ) ) {
			$blocking   = array_keys( array_filter( $cron['cron_filters'], array( $this, 'is_blocking' ) ) );
			$names      = array_keys( $cron['cron_filters'] );
			$findings[] = $this->finding(
				'CRON_FILTERS',
				sprintf(
					/* translators: %s is a list of filter names. */
					__( 'Code on this site filters cron internals: %s.', 'wp-cron-doctor' ),
					implode( ', ', $names )
				),
				__( 'Some caching, security or performance plugins replace or short-circuit cron. If events are not running, disable them one by one to find the culprit.', 'wp-cron-doctor' ),
				$blocking ? 'warning' : 'info'
			);
		}

		// 7. Cron array hygiene.
		$total_events = isset( $cron['total_events'] ) ? (int) $cron['total_events'] : 0;
		$bytes        = isset( $cron['cron_bytes'] ) ? (int) $cron['cron_bytes'] : 0;
		if ( $total_events > 1000 || $bytes > 512 * KB_IN_BYTES ) {
			$findings[] = $this->finding(
				'CRON_BLOAT',
				sprintf(
					/* translators: 1: number of events, 2: size of the cron option. */
					__( 'The cron option holds %1$s events (%2$s). It is loaded on every request.', 'wp-cron-doctor' ),
					number_format_i18n( $total_events ),
					size_format( $bytes )
				),
				__( 'Remove orphaned and duplicate events from the Events tab, and look for a plugin that schedules a new event on every request.', 'wp-cron-doctor' ),
				'warning'
			);
		}
		if ( ! empty( $cron['duplicates'] ) ) {
			$extra      = array_sum( $cron['duplicates'] );
			$findings[] = $this->finding(
				'DUPLICATE_EVENTS',
				sprintf(
					/* translators: 1: number of redundant events, 2: number of hooks. */
					_n( '%1$d redundant duplicate recurring event across %2$d hook.', '%1$d redundant duplicate recurring events across %2$d hooks.', $extra, 'wp-cron-doctor' ),
					$extra,
					count( $cron['duplicates'] )
				),
				__( 'Duplicates make a task run several times per interval. Delete the extra copies in the Events tab.', 'wp-cron-doctor' ),
				$extra >= 5 ? 'warning' : 'info'
			);
		}
		if ( ! empty( $cron['invalid_schedules'] ) ) {
			$findings[] = $this->finding(
				'INVALID_SCHEDULE',
				sprintf(
					/* translators: %s is a list of hook names. */
					__( 'Recurring events use a schedule that is no longer registered: %s.', 'wp-cron-doctor' ),
					implode( ', ', array_slice( array_keys( $cron['invalid_schedules'] ), 0, 3 ) )
				),
				__( 'The plugin that registered this schedule was deactivated or changed. These events will not be rescheduled after they run; delete them or reactivate the plugin.', 'wp-cron-doctor' ),
				'warning'
			);
		}
		if ( ! empty( $cron['orphans'] ) ) {
			$findings[] = $this->finding(
				'ORPHAN_EVENTS',
				sprintf(
					/* translators: %d is the number of hooks without a callback. */
					_n( '%d scheduled hook has no code attached to it.', '%d scheduled hooks have no code attached to them.', count( $cron['orphans'] ), 'wp-cron-doctor' ),
					count( $cron['orphans'] )
				),
				__( 'These are usually left behind by removed plugins. Review them in the Events tab; some hooks are only registered in specific contexts, so check before deleting.', 'wp-cron-doctor' ),
				'info'
			);
		}

		// 8. Action Scheduler.
		if ( ! empty( $scheduler['available'] ) ) {
			$problems = (int) $scheduler['past_due'] + (int) $scheduler['failed'] + (int) $scheduler['stuck'];
			if ( $problems > 0 ) {
				$parts = array();
				if ( $scheduler['past_due'] ) {
					/* translators: %d is a number of actions. */
					$parts[] = sprintf( __( '%d past due', 'wp-cron-doctor' ), $scheduler['past_due'] );
				}
				if ( $scheduler['failed'] ) {
					/* translators: %d is a number of actions. */
					$parts[] = sprintf( __( '%d failed in the last 7 days', 'wp-cron-doctor' ), $scheduler['failed'] );
				}
				if ( $scheduler['stuck'] ) {
					/* translators: %d is a number of actions. */
					$parts[] = sprintf( __( '%d stuck in progress', 'wp-cron-doctor' ), $scheduler['stuck'] );
				}
				$suffix = ! empty( $scheduler['failed_hooks'] ) ? ' ' . sprintf(
					/* translators: %s is a list of hook names. */
					__( 'Most failures: %s.', 'wp-cron-doctor' ),
					implode( ', ', array_keys( $scheduler['failed_hooks'] ) )
				) : '';
				$findings[] = $this->finding(
					'ACTION_SCHEDULER',
					sprintf(
						/* translators: %s is a comma separated list such as "3 past due, 2 failed". */
						__( 'Action Scheduler: %s.', 'wp-cron-doctor' ),
						implode( ', ', $parts )
					) . $suffix,
					__( 'Review Tools > Scheduled Actions, fix the failing hooks, and make sure a reliable runner (server cron or WP-CLI) processes the queue.', 'wp-cron-doctor' ),
					'warning'
				);
			}
		}

		$findings = apply_filters( 'wp_cron_doctor_findings', $findings, $cron, $scheduler );

		$has_problem = false;
		foreach ( $findings as $finding ) {
			if ( in_array( $finding['severity'], array( 'critical', 'warning' ), true ) ) {
				$has_problem = true;
				break;
			}
		}
		if ( ! $has_problem ) {
			$findings[] = $this->finding(
				'HEALTHY',
				__( 'No cron problems were detected.', 'wp-cron-doctor' ),
				__( 'Continue normal monitoring.', 'wp-cron-doctor' ),
				'ok'
			);
		}

		usort(
			$findings,
			static function ( $a, $b ) {
				$order = WP_Cron_Doctor_Diagnoser::SEVERITY_ORDER;
				$oa    = isset( $order[ $a['severity'] ] ) ? $order[ $a['severity'] ] : 9;
				$ob    = isset( $order[ $b['severity'] ] ) ? $order[ $b['severity'] ] : 9;
				return $oa <=> $ob;
			}
		);

		return $findings;
	}

	/**
	 * 0-100 health score. Only critical and warning findings meaningfully reduce it.
	 */
	public function score( $findings ) {
		$score = 100;
		foreach ( $findings as $finding ) {
			switch ( $finding['severity'] ) {
				case 'critical':
					$score -= 35;
					break;
				case 'warning':
					$score -= 12;
					break;
				case 'info':
					$score -= 1;
					break;
			}
		}
		return max( 0, min( 100, $score ) );
	}

	public function is_blocking( $weight ) {
		return 'block' === $weight;
	}

	private function not_running( $disabled, $severity, $age ) {
		if ( $disabled ) {
			return $this->finding(
				'SERVER_CRON_MISSING',
				$age
					? sprintf(
						/* translators: %s is a time span such as "5 hours". */
						__( 'DISABLE_WP_CRON is set, but nothing has run scheduled events for %s.', 'wp-cron-doctor' ),
						human_time_diff( time() - $age )
					)
					: __( 'DISABLE_WP_CRON is set, but no scheduled event has run since Cron Doctor was activated.', 'wp-cron-doctor' ),
				__( 'The visitor-triggered runner is off, so a server cron job must call wp-cron.php (or run "wp cron event run --due-now") every few minutes. See the Tools tab for a ready-made crontab line.', 'wp-cron-doctor' ),
				$severity
			);
		}
		return $this->finding(
			'CRON_NOT_RUNNING',
			$age
				? sprintf(
					/* translators: %s is a time span such as "5 hours". */
					__( 'WP-Cron has not executed Cron Doctor\'s hourly check for %s.', 'wp-cron-doctor' ),
					human_time_diff( time() - $age )
				)
				: __( 'No scheduled event has run since Cron Doctor was activated.', 'wp-cron-doctor' ),
			__( 'Cron only runs when the site is visited. On low-traffic sites, or if loopback requests fail, set up a server cron job (see the Tools tab).', 'wp-cron-doctor' ),
			$severity
		);
	}

	private function loopback_symptom( $loopback ) {
		$status = isset( $loopback['status'] ) ? (int) $loopback['status'] : 0;
		$kind   = isset( $loopback['kind'] ) ? $loopback['kind'] : 'error';
		switch ( $kind ) {
			case 'timeout':
				return __( 'The loopback request to wp-cron.php timed out.', 'wp-cron-doctor' );
			case 'dns':
				return __( 'The server cannot resolve its own domain name for the loopback request.', 'wp-cron-doctor' );
			case 'ssl':
				return __( 'The loopback request to wp-cron.php failed an SSL/TLS handshake.', 'wp-cron-doctor' );
			case 'connect':
				return __( 'The loopback request to wp-cron.php could not connect.', 'wp-cron-doctor' );
			case 'auth':
				return __( 'wp-cron.php answered 401: the site is behind HTTP authentication.', 'wp-cron-doctor' );
			case 'blocked':
				return __( 'wp-cron.php answered 403: a firewall, security plugin or server rule blocks the request.', 'wp-cron-doctor' );
			case 'missing':
				return __( 'wp-cron.php answered 404: the file is missing or its URL is rewritten.', 'wp-cron-doctor' );
			case 'rate_limited':
				return __( 'wp-cron.php answered 429: the request is being rate limited.', 'wp-cron-doctor' );
			case 'unavailable':
				return __( 'wp-cron.php answered 503: the site is in maintenance mode or temporarily unavailable.', 'wp-cron-doctor' );
		}
		if ( $status ) {
			/* translators: %d is an HTTP status code. */
			return sprintf( __( 'The loopback request to wp-cron.php returned HTTP %d.', 'wp-cron-doctor' ), $status );
		}
		return __( 'A loopback request to wp-cron.php failed.', 'wp-cron-doctor' );
	}

	private function loopback_fix( $loopback, $disabled ) {
		$kind = isset( $loopback['kind'] ) ? $loopback['kind'] : 'error';
		$fix  = __( 'Allow loopback HTTP requests and verify DNS, firewall and SSL settings.', 'wp-cron-doctor' );
		switch ( $kind ) {
			case 'timeout':
				$fix = __( 'Check for a slow server, a firewall dropping the site\'s own IP, or a hosts file that points the domain somewhere unreachable.', 'wp-cron-doctor' );
				break;
			case 'dns':
				$fix = __( 'Add the domain to the server\'s hosts file (pointing to 127.0.0.1 or the server IP) or ask the host to fix DNS resolution from inside the server.', 'wp-cron-doctor' );
				break;
			case 'ssl':
				$fix = __( 'Renew or complete the SSL certificate chain, or make sure the server can validate its own certificate.', 'wp-cron-doctor' );
				break;
			case 'connect':
				$fix = __( 'The server cannot reach its own public address. Ask the host to allow loopback connections or use a server cron job.', 'wp-cron-doctor' );
				break;
			case 'auth':
				$fix = __( 'Exclude /wp-cron.php from HTTP basic authentication (common on staging sites) or use a server cron job with credentials.', 'wp-cron-doctor' );
				break;
			case 'blocked':
				$fix = __( 'Allow requests to /wp-cron.php from the server\'s own IP in the WAF, Cloudflare rules, security plugin or .htaccess.', 'wp-cron-doctor' );
				break;
			case 'missing':
				$fix = __( 'Restore wp-cron.php in the WordPress root and check rewrite rules that might intercept it.', 'wp-cron-doctor' );
				break;
			case 'rate_limited':
				$fix = __( 'Whitelist the server\'s own IP in the rate limiter or move to a server cron job with a sensible interval.', 'wp-cron-doctor' );
				break;
			case 'unavailable':
				$fix = __( 'Disable maintenance mode or remove a stale .maintenance file; confirm the server is not overloaded.', 'wp-cron-doctor' );
				break;
		}
		if ( $disabled ) {
			$fix .= ' ' . __( 'Because DISABLE_WP_CRON is set, this only matters if your server cron job uses HTTP.', 'wp-cron-doctor' );
		}
		return $fix;
	}

	private function finding( $code, $symptom, $suggestion, $severity ) {
		return array(
			'code'       => $code,
			'symptom'    => $symptom,
			'suggestion' => $suggestion,
			'severity'   => $severity,
		);
	}
}
