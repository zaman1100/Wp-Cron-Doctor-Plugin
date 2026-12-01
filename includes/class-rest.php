<?php

defined( 'ABSPATH' ) || exit;

final class WP_Cron_Doctor_REST {
	const NS = 'wp-cron-doctor/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes() {
		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/history',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_history' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/record',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'record' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/health',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'health' ),
				'permission_callback' => '__return_true', // Protected by a secret token, see health().
				'args'                => array(
					'token'  => array(
						'type'     => 'string',
						'required' => false,
					),
					'strict' => array(
						'type'     => 'boolean',
						'required' => false,
						'default'  => false,
					),
				),
			)
		);
	}

	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	public function get_status() {
		return rest_ensure_response( WP_Cron_Doctor_State::get_state() );
	}

	public function get_history() {
		return rest_ensure_response( WP_Cron_Doctor_State::get_history() );
	}

	public function record() {
		// Manual refreshes are cheap to spam (each one makes a loopback request), so rate limit them.
		if ( get_transient( 'wp_cron_doctor_record_lock' ) ) {
			return new WP_Error( 'wp_cron_doctor_rate_limited', __( 'Please wait a few seconds before refreshing again.', 'wp-cron-doctor' ), array( 'status' => 429 ) );
		}
		set_transient( 'wp_cron_doctor_record_lock', 1, 10 );
		( new WP_Cron_Doctor_Recorder() )->record( 'manual' );
		return rest_ensure_response( WP_Cron_Doctor_State::get_state() );
	}

	/**
	 * Token-protected endpoint for uptime monitors.
	 *
	 * 200 = healthy (or warning unless strict=1), 503 = critical or the monitor itself is stale.
	 * Only a status word, score and age are returned.
	 */
	public function health( WP_REST_Request $request ) {
		$token = (string) WP_Cron_Doctor_Config::get( 'health_token' );
		$given = (string) $request->get_param( 'token' );
		if ( '' === $token || ! hash_equals( $token, $given ) ) {
			return new WP_Error( 'wp_cron_doctor_forbidden', __( 'Invalid token.', 'wp-cron-doctor' ), array( 'status' => 403 ) );
		}

		$badge  = WP_Cron_Doctor_State::get_badge();
		$ts     = isset( $badge['timestamp'] ) ? (int) $badge['timestamp'] : 0;
		$stale  = ! $ts || WP_Cron_Doctor_State::is_stale( $ts );
		$status = isset( $badge['status'] ) ? $badge['status'] : 'unknown';
		$strict = rest_sanitize_boolean( $request->get_param( 'strict' ) );

		$healthy = ! $stale && ( 'ok' === $status || ( 'warning' === $status && ! $strict ) );
		$data    = array(
			'status'    => $stale ? 'stale' : $status,
			'score'     => isset( $badge['score'] ) ? (int) $badge['score'] : null,
			'checked'   => $ts,
			'age'       => $ts ? time() - $ts : null,
			'healthy'   => $healthy,
		);
		$response = new WP_REST_Response( $data, $healthy ? 200 : 503 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
