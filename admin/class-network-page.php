<?php

defined( 'ABSPATH' ) || exit;

/**
 * Multisite overview: the cron health of every site in one table.
 */
final class WP_Cron_Doctor_Network_Page {
	public function register() {
		if ( ! is_multisite() ) {
			return;
		}
		add_action( 'network_admin_menu', array( $this, 'menu' ) );
	}

	public function menu() {
		add_submenu_page(
			'settings.php',
			__( 'Cron Doctor', 'wp-cron-doctor' ),
			__( 'Cron Doctor', 'wp-cron-doctor' ),
			'manage_network_options',
			'wp-cron-doctor-network',
			array( $this, 'render' )
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wp-cron-doctor' ) );
		}
		wp_enqueue_style( 'wp-cron-doctor-admin', WP_CRON_DOCTOR_URL . 'admin/assets/admin.css', array(), WP_CRON_DOCTOR_VERSION );
		$sites = get_sites(
			array(
				'number'  => 200,
				'orderby' => 'path',
			)
		);
		?>
		<div class="wrap wp-cron-doctor">
			<h1><?php esc_html_e( 'Cron Doctor — network overview', 'wp-cron-doctor' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Shows the latest stored diagnosis for each site. Sites where the plugin is not active or has not run yet show no data.', 'wp-cron-doctor' ); ?></p>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Site', 'wp-cron-doctor' ); ?></th>
					<th><?php esc_html_e( 'Status', 'wp-cron-doctor' ); ?></th>
					<th><?php esc_html_e( 'Score', 'wp-cron-doctor' ); ?></th>
					<th><?php esc_html_e( 'Last check', 'wp-cron-doctor' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $sites as $site ) : ?>
					<?php
					$blog_id = (int) $site->blog_id;
					switch_to_blog( $blog_id );
					$badge = WP_Cron_Doctor_State::get_badge();
					$name  = get_bloginfo( 'name' );
					$link  = admin_url( 'tools.php?page=wp-cron-doctor' );
					restore_current_blog();
					$status = isset( $badge['status'] ) ? $badge['status'] : '';
					$ts     = isset( $badge['timestamp'] ) ? (int) $badge['timestamp'] : 0;
					?>
					<tr>
						<td><strong><?php echo esc_html( $name ? $name : $site->domain . $site->path ); ?></strong><br><span class="description"><?php echo esc_html( $site->domain . $site->path ); ?></span></td>
						<td><?php echo $status ? '<span class="wp-cron-doctor-badge is-' . esc_attr( $status ) . '">' . esc_html( strtoupper( $status ) ) . '</span>' : '&mdash;'; ?></td>
						<td><?php echo isset( $badge['score'] ) ? esc_html( (int) $badge['score'] ) : '&mdash;'; ?></td>
						<td><?php echo $ts ? esc_html( sprintf( /* translators: %s is a time span. */ __( '%s ago', 'wp-cron-doctor' ), human_time_diff( $ts ) ) ) : '&mdash;'; ?></td>
						<td><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open', 'wp-cron-doctor' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
