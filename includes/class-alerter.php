<?php

defined( 'ABSPATH' ) || exit;

/**
 * Notifications: email, webhook (Slack/Discord compatible), dead-man's-switch ping and the weekly digest.
 *
 * Alerting is state based: a message is sent when a problem appears, when a new problem is
 * added, as a reminder after the cooldown, and once more when everything recovers.
 */
final class WP_Cron_Doctor_Alerter {
	public function register() {
		add_action( 'wp_cron_doctor_snapshot_recorded', array( $this, 'on_snapshot' ), 10, 4 );
		add_action( 'wp_cron_doctor_weekly_digest', array( $this, 'send_weekly_digest' ) );
	}

	public function on_snapshot( $snapshot, $state, $previous, $mode ) {
		if ( 'auto' !== $mode ) {
			return;
		}
		$this->ping();

		if ( ! WP_Cron_Doctor_Config::get( 'alerts_enabled' ) ) {
			return;
		}

		$alert = get_option( WP_Cron_Doctor_State::ALERT_OPTION, array() );
		$alert = wp_parse_args(
			is_array( $alert ) ? $alert : array(),
			array(
				'open'  => false,
				'codes' => array(),
				'sent'  => 0,
			)
		);
		$now   = time();

		$problems = array();
		foreach ( (array) $state['findings'] as $finding ) {
			if ( in_array( $finding['severity'], array( 'critical', 'warning' ), true ) ) {
				$problems[ $finding['code'] ] = $finding;
			}
		}
		$codes = array_keys( $problems );
		sort( $codes );

		if ( empty( $codes ) ) {
			if ( ! empty( $alert['open'] ) ) {
				$this->deliver(
					/* translators: %s is the site name. */
					sprintf( __( '[Cron Doctor] Recovered on %s', 'wp-cron-doctor' ), $this->site_name() ),
					__( 'Cron health is back to normal. No problems are currently detected.', 'wp-cron-doctor' ) . "\n\n" . admin_url( 'tools.php?page=wp-cron-doctor' )
				);
				update_option(
					WP_Cron_Doctor_State::ALERT_OPTION,
					array(
						'open'  => false,
						'codes' => array(),
						'sent'  => $now,
					),
					false
				);
			}
			return;
		}

		$cooldown = max( 1, absint( WP_Cron_Doctor_Config::get( 'cooldown' ) ) ) * HOUR_IN_SECONDS;
		$new      = array_diff( $codes, (array) $alert['codes'] );
		$due      = empty( $alert['open'] ) || ! empty( $new ) || ( $now - (int) $alert['sent'] ) >= $cooldown;
		if ( ! $due ) {
			return;
		}

		$lines = array();
		foreach ( $problems as $finding ) {
			$lines[] = '[' . strtoupper( $finding['severity'] ) . '] ' . wp_strip_all_tags( $finding['symptom'] ) . "\n    " . wp_strip_all_tags( $finding['suggestion'] );
		}
		$subject = sprintf(
			/* translators: 1: Cron health status, 2: Site name. */
			__( '[Cron Doctor] %1$s detected on %2$s', 'wp-cron-doctor' ),
			ucfirst( $state['status'] ),
			$this->site_name()
		);
		$body    = implode( "\n", $lines ) . "\n\n" . admin_url( 'tools.php?page=wp-cron-doctor' );

		if ( $this->deliver( $subject, $body ) ) {
			update_option(
				WP_Cron_Doctor_State::ALERT_OPTION,
				array(
					'open'  => true,
					'codes' => $codes,
					'sent'  => $now,
				),
				false
			);
			/**
			 * Fires after an alert was delivered.
			 *
			 * @param string[] $codes    Finding codes included in the alert.
			 * @param array    $problems Findings keyed by code.
			 */
			do_action( 'wp_cron_doctor_alert_sent', $codes, $problems );
		}
	}

	/**
	 * Sends to every configured channel. Returns true when at least one succeeded.
	 */
	public function deliver( $subject, $body ) {
		$sent       = false;
		$recipients = WP_Cron_Doctor_Config::recipients();
		if ( ! empty( $recipients ) && wp_mail( $recipients, $subject, $body ) ) {
			$sent = true;
		}
		$webhook = (string) WP_Cron_Doctor_Config::get( 'webhook_url' );
		if ( '' !== $webhook ) {
			$response = wp_safe_remote_post(
				$webhook,
				array(
					'timeout' => 8,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'text'    => $subject . "\n" . $body,
							'content' => $subject . "\n" . $body,
						)
					),
				)
			);
			if ( ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) < 300 ) {
				$sent = true;
			}
		}
		return $sent;
	}

	/**
	 * Dead-man's-switch: external monitors (Healthchecks.io, Uptime Kuma, ...) alert you when
	 * these pings stop, which is exactly what happens when WP-Cron itself dies.
	 */
	private function ping() {
		$url = (string) WP_Cron_Doctor_Config::get( 'ping_url' );
		if ( '' === $url ) {
			return;
		}
		wp_safe_remote_get(
			$url,
			array(
				'timeout'  => 5,
				'blocking' => false,
			)
		);
	}

	public function send_weekly_digest() {
		if ( ! WP_Cron_Doctor_Config::get( 'digest_enabled' ) ) {
			return;
		}
		$recipients = WP_Cron_Doctor_Config::recipients();
		if ( empty( $recipients ) ) {
			return;
		}
		$history = WP_Cron_Doctor_State::get_history();
		$state   = WP_Cron_Doctor_State::get_state();
		$subject = sprintf(
			/* translators: %s is the site name. */
			__( '[Cron Doctor] Weekly digest for %s', 'wp-cron-doctor' ),
			$this->site_name()
		);
		$body    = '';
		if ( ! empty( $state['status'] ) ) {
			$body .= sprintf(
				/* translators: 1: current status, 2: score out of 100. */
				__( 'Current status: %1$s (health score %2$d/100)', 'wp-cron-doctor' ),
				strtoupper( $state['status'] ),
				isset( $state['score'] ) ? (int) $state['score'] : 0
			) . "\n\n";
			foreach ( (array) $state['findings'] as $finding ) {
				if ( in_array( $finding['severity'], array( 'critical', 'warning' ), true ) ) {
					$body .= '- ' . wp_strip_all_tags( $finding['symptom'] ) . "\n";
				}
			}
			$body .= "\n";
		}
		$failures = WP_Cron_Doctor_Execution_Logger::recent_failures();
		if ( ! empty( $failures ) ) {
			$body .= __( 'Hooks that failed in the last 24 hours:', 'wp-cron-doctor' ) . ' ' . implode( ', ', array_keys( $failures ) ) . "\n\n";
		}
		$body .= __( 'Recent status changes:', 'wp-cron-doctor' ) . "\n";
		foreach ( array_slice( $history, 0, 7 ) as $snapshot ) {
			$body .= wp_date( 'Y-m-d H:i', $snapshot['timestamp'] ) . ' - ' . strtoupper( $snapshot['status'] ) . ' (' . absint( $snapshot['overdue'] ) . ' ' . __( 'overdue', 'wp-cron-doctor' ) . ")\n";
		}
		$body .= "\n" . admin_url( 'tools.php?page=wp-cron-doctor&tab=history' );
		wp_mail( $recipients, $subject, $body );
	}

	private function site_name() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}
}
