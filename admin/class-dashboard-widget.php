<?php

defined( 'ABSPATH' ) || exit;

final class WP_Cron_Doctor_Dashboard_Widget {
	public function register() {
		add_action( 'wp_dashboard_setup', array( $this, 'setup' ) );
	}

	public function setup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'wp_cron_doctor_dashboard',
			__( 'Cron Doctor', 'wp-cron-doctor' ),
			array( $this, 'render' )
		);
	}

	public function render() {
		// Read-only: never run a diagnosis (and its loopback request) while the dashboard loads.
		$state  = WP_Cron_Doctor_State::get_state();
		$status = isset( $state['status'] ) ? $state['status'] : 'neutral';
		$stale  = ! empty( $state ) && WP_Cron_Doctor_State::is_stale( isset( $state['timestamp'] ) ? $state['timestamp'] : 0 );
		echo '<div class="wp-cron-doctor-dashboard status-' . esc_attr( $status ) . '">';
		echo '<span class="wp-cron-doctor-badge is-' . esc_attr( $status ) . '">' . esc_html( empty( $state ) ? __( 'NO DATA YET', 'wp-cron-doctor' ) : strtoupper( $status ) ) . '</span>';
		if ( isset( $state['score'] ) ) {
			echo ' <span class="wp-cron-doctor-dashboard__score">' . esc_html(
				sprintf(
					/* translators: %d is a health score from 0 to 100. */
					__( 'Health score %d/100', 'wp-cron-doctor' ),
					(int) $state['score']
				)
			) . '</span>';
		}
		if ( empty( $state ) ) {
			echo '<p>' . esc_html__( 'No snapshot yet. Open Cron Doctor to run the first diagnosis.', 'wp-cron-doctor' ) . '</p>';
		} else {
			$overdue = isset( $state['summary']['overdue_events'] ) ? (int) $state['summary']['overdue_events'] : 0;
			$checked = isset( $state['timestamp'] ) ? (int) $state['timestamp'] : time();
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: number of overdue events, 2: time since the last check. */
					__( '%1$s overdue · checked %2$s ago', 'wp-cron-doctor' ),
					number_format_i18n( $overdue ),
					human_time_diff( $checked )
				)
			) . '</p>';
			if ( $stale ) {
				echo '<p class="wp-cron-doctor-error">' . esc_html__( 'The hourly check has not run recently. WP-Cron itself may be stopped.', 'wp-cron-doctor' ) . '</p>';
			}
		}
		echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=wp-cron-doctor' ) ) . '">' . esc_html__( 'View Cron Doctor', 'wp-cron-doctor' ) . '</a></p>';
		echo '</div>';
	}
}
