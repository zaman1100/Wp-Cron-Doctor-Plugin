<?php

defined( 'ABSPATH' ) || exit;

final class WP_Cron_Doctor_Admin_Page {
	const SLUG = 'wp-cron-doctor';

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_wp_cron_doctor_event', array( $this, 'handle_event_action' ) );
		add_action( 'admin_post_wp_cron_doctor_report', array( $this, 'handle_report' ) );
	}

	public function menu() {
		add_management_page(
			__( 'Cron Doctor', 'wp-cron-doctor' ),
			__( 'Cron Doctor', 'wp-cron-doctor' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	public static function tabs() {
		return array(
			'status'   => __( 'Status', 'wp-cron-doctor' ),
			'events'   => __( 'Events', 'wp-cron-doctor' ),
			'activity' => __( 'Activity', 'wp-cron-doctor' ),
			'history'  => __( 'History', 'wp-cron-doctor' ),
			'tools'    => __( 'Tools', 'wp-cron-doctor' ),
			'settings' => __( 'Settings', 'wp-cron-doctor' ),
		);
	}

	public static function url( $tab = 'status', $extra = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$extra
			),
			admin_url( 'tools.php' )
		);
	}

	public function assets( $hook ) {
		if ( ! in_array( $hook, array( 'tools_page_wp-cron-doctor', 'index.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'wp-cron-doctor-admin', WP_CRON_DOCTOR_URL . 'admin/assets/admin.css', array(), WP_CRON_DOCTOR_VERSION );
		if ( 'tools_page_wp-cron-doctor' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_script( 'wp-cron-doctor-admin', WP_CRON_DOCTOR_URL . 'admin/assets/admin.js', array( 'wp-a11y' ), WP_CRON_DOCTOR_VERSION, true );
		wp_localize_script(
			'wp-cron-doctor-admin',
			'wpCronDoctor',
			array(
				'restUrl'      => rest_url( 'wp-cron-doctor/v1/' ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'errorMessage' => __( 'Could not refresh the diagnosis. Please try again.', 'wp-cron-doctor' ),
				'refreshing'   => __( 'Refreshing…', 'wp-cron-doctor' ),
				'refreshed'    => __( 'Diagnosis updated.', 'wp-cron-doctor' ),
				'copied'       => __( 'Copied', 'wp-cron-doctor' ),
				'rateLimited'  => __( 'Please wait a few seconds before refreshing again.', 'wp-cron-doctor' ),
			)
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wp-cron-doctor' ) );
		}
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This read-only parameter selects a display tab.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'status';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'status';
		}
		?>
		<div class="wrap wp-cron-doctor">
			<h1><?php esc_html_e( 'WP Cron Doctor', 'wp-cron-doctor' ); ?></h1>
			<?php $this->render_notice(); ?>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Cron Doctor sections', 'wp-cron-doctor' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( $slug ) ); ?>"<?php echo $slug === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div id="wp-cron-doctor-app">
				<?php include WP_CRON_DOCTOR_PATH . 'admin/views/page-' . $tab . '.php'; ?>
			</div>
		</div>
		<?php
	}

	private function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only result codes.
		if ( empty( $_GET['cd_notice'] ) ) {
			return;
		}
		$code  = sanitize_key( wp_unslash( $_GET['cd_notice'] ) );
		$count = isset( $_GET['cd_n'] ) ? absint( $_GET['cd_n'] ) : 0;
		// phpcs:enable
		$messages = array(
			'run_queued'     => array( 'success', __( 'The event was queued and will run within moments.', 'wp-cron-doctor' ) ),
			'run_moved'      => array( 'success', __( 'The event was moved to run now.', 'wp-cron-doctor' ) ),
			'run_failed'     => array( 'error', __( 'The event could not be queued. It may no longer exist.', 'wp-cron-doctor' ) ),
			'deleted'        => array( 'success', __( 'The event was deleted.', 'wp-cron-doctor' ) ),
			'delete_failed'  => array( 'error', __( 'The event could not be deleted. It may already be gone.', 'wp-cron-doctor' ) ),
			/* translators: %d is the number of events. */
			'hook_deleted'   => array( 'success', sprintf( _n( 'Deleted %d event.', 'Deleted %d events.', $count, 'wp-cron-doctor' ), $count ) ),
			/* translators: %d is the number of events. */
			'orphans_clean'  => array( 'success', sprintf( _n( 'Removed %d orphaned event.', 'Removed %d orphaned events.', $count, 'wp-cron-doctor' ), $count ) ),
		);
		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
	}

	/**
	 * Single endpoint for the destructive event actions. Everything is POST + nonce + capability.
	 */
	public function handle_event_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-cron-doctor' ), 403 );
		}
		check_admin_referer( 'wp_cron_doctor_event' );

		$do        = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$timestamp = isset( $_POST['ts'] ) ? absint( $_POST['ts'] ) : 0;
		$hook      = isset( $_POST['hook'] ) ? sanitize_text_field( wp_unslash( $_POST['hook'] ) ) : '';
		$sig       = isset( $_POST['sig'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['sig'] ) ) ) : '';
		$notice    = array( 'cd_notice' => 'run_failed' );

		switch ( $do ) {
			case 'run':
				$result = WP_Cron_Doctor_Event_Manager::run_now( $timestamp, $hook, $sig );
				if ( 'queued' === $result || 'moved' === $result ) {
					$notice = array( 'cd_notice' => 'run_' . $result );
				}
				break;
			case 'delete':
				$notice = array( 'cd_notice' => WP_Cron_Doctor_Event_Manager::delete( $timestamp, $hook, $sig ) ? 'deleted' : 'delete_failed' );
				break;
			case 'delete_hook':
				$notice = array(
					'cd_notice' => 'hook_deleted',
					'cd_n'      => WP_Cron_Doctor_Event_Manager::delete_hook( $hook ),
				);
				break;
			case 'clean_orphans':
				$removed = 0;
				foreach ( WP_Cron_Doctor_Event_Manager::orphan_hooks() as $orphan_hook ) {
					$removed += WP_Cron_Doctor_Event_Manager::delete_hook( $orphan_hook );
				}
				$notice = array(
					'cd_notice' => 'orphans_clean',
					'cd_n'      => $removed,
				);
				break;
		}

		$back = isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : '';
		if ( '' === $back || 0 !== strpos( $back, admin_url( 'tools.php' ) ) ) {
			$back = self::url( 'events' );
		}
		wp_safe_redirect( add_query_arg( $notice, remove_query_arg( array( 'cd_notice', 'cd_n' ), $back ) ) );
		exit;
	}

	public function handle_report() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-cron-doctor' ), 403 );
		}
		check_admin_referer( 'wp_cron_doctor_report' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cron-doctor-report-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo wp_json_encode( WP_Cron_Doctor_Report::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}
}
