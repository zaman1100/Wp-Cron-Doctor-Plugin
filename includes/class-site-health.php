<?php

defined( 'ABSPATH' ) || exit;

final class WP_Cron_Doctor_Site_Health {
	public function register() {
		add_filter( 'site_status_tests', array( $this, 'register_test' ) );
	}

	public function register_test( $tests ) {
		$tests['direct']['wp_cron_doctor'] = array(
			'label' => __( 'Cron Doctor', 'wp-cron-doctor' ),
			'test'  => array( $this, 'test' ),
		);
		return $tests;
	}

	public function test() {
		// Prefer the stored diagnosis so opening Site Health does not run a blocking loopback request.
		$state = WP_Cron_Doctor_State::get_state();
		if ( empty( $state ) || WP_Cron_Doctor_State::is_stale( isset( $state['timestamp'] ) ? $state['timestamp'] : 0 ) ) {
			( new WP_Cron_Doctor_Recorder() )->record( 'manual' );
			$state = WP_Cron_Doctor_State::get_state();
		}
		$status   = isset( $state['status'] ) ? $state['status'] : 'ok';
		$findings = isset( $state['findings'] ) ? $state['findings'] : array();

		$labels = array(
			'ok'       => 'good',
			'warning'  => 'recommended',
			'critical' => 'critical',
		);

		$items = '';
		foreach ( $findings as $finding ) {
			if ( 'info' === $finding['severity'] ) {
				continue;
			}
			$items .= '<li><strong>' . esc_html( $finding['symptom'] ) . '</strong> ' . esc_html( $finding['suggestion'] ) . '</li>';
		}

		return array(
			'label'       => 'ok' === $status ? __( 'WordPress cron is working', 'wp-cron-doctor' ) : __( 'WordPress cron needs attention', 'wp-cron-doctor' ),
			'status'      => isset( $labels[ $status ] ) ? $labels[ $status ] : 'recommended',
			'badge'       => array(
				'label' => __( 'Performance', 'wp-cron-doctor' ),
				'color' => 'blue',
			),
			'description' => '<ul>' . $items . '</ul>',
			'actions'     => sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( admin_url( 'tools.php?page=wp-cron-doctor' ) ),
				esc_html__( 'Open Cron Doctor', 'wp-cron-doctor' )
			),
			'test'        => 'wp_cron_doctor',
		);
	}
}
