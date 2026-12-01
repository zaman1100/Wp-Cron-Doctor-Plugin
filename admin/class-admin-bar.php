<?php

defined( 'ABSPATH' ) || exit;

/**
 * A small indicator in the admin bar that only appears when something needs attention.
 * It reads the tiny autoloaded badge option, so it adds no query.
 */
final class WP_Cron_Doctor_Admin_Bar {
	public function register() {
		add_action( 'admin_bar_menu', array( $this, 'node' ), 90 );
	}

	public function node( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$badge = WP_Cron_Doctor_State::get_badge();
		if ( empty( $badge ) ) {
			return;
		}
		$status = isset( $badge['status'] ) ? $badge['status'] : 'ok';
		$stale  = WP_Cron_Doctor_State::is_stale( isset( $badge['timestamp'] ) ? $badge['timestamp'] : 0 );
		if ( 'ok' === $status && ! $stale ) {
			return;
		}
		$colors = array(
			'critical' => '#d63638',
			'warning'  => '#dba617',
			'ok'       => '#787c82',
		);
		$color  = $colors[ $status ] ?? '#787c82';
		if ( $stale && 'critical' !== $status ) {
			$color = '#dba617';
		}
		$label = $stale ? __( 'Cron monitor stale', 'wp-cron-doctor' ) : ( 'critical' === $status ? __( 'Cron problem', 'wp-cron-doctor' ) : __( 'Cron warning', 'wp-cron-doctor' ) );
		$bar->add_node(
			array(
				'id'    => 'wp-cron-doctor',
				'title' => '<span style="display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:6px;background:' . esc_attr( $color ) . '"></span>' . esc_html( $label ),
				'href'  => admin_url( 'tools.php?page=wp-cron-doctor' ),
				'meta'  => array( 'title' => __( 'Open Cron Doctor', 'wp-cron-doctor' ) ),
			)
		);
	}
}
