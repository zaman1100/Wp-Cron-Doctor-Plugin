<?php

defined( 'ABSPATH' ) || exit;

final class WP_Cron_Doctor_Plugin {
	const VERSION_OPTION = 'wp_cron_doctor_db_version';

	private static $instance;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->load_classes();
		$this->register_hooks();
	}

	private function load_classes() {
		$classes = array(
			'class-config.php',
			'class-state.php',
			'class-environment.php',
			'class-heartbeat.php',
			'class-execution-logger.php',
			'class-cron-inspector.php',
			'class-scheduler-inspector.php',
			'class-diagnoser.php',
			'class-recorder.php',
			'class-alerter.php',
			'class-source-resolver.php',
			'class-event-manager.php',
			'class-report.php',
			'class-site-health.php',
			'class-rest.php',
		);
		foreach ( $classes as $class ) {
			require_once WP_CRON_DOCTOR_PATH . 'includes/' . $class;
		}

		if ( is_admin() ) {
			foreach ( array( 'class-admin-page.php', 'class-dashboard-widget.php', 'class-settings.php', 'class-network-page.php' ) as $file ) {
				require_once WP_CRON_DOCTOR_PATH . 'admin/' . $file;
			}
		}
		require_once WP_CRON_DOCTOR_PATH . 'admin/class-admin-bar.php';

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once WP_CRON_DOCTOR_PATH . 'includes/class-cli.php';
		}
	}

	private function register_hooks() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_filter( 'cron_schedules', array( $this, 'add_weekly_schedule' ) );
		add_action( 'admin_init', array( $this, 'admin_housekeeping' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WP_CRON_DOCTOR_FILE ), array( $this, 'action_links' ) );

		( new WP_Cron_Doctor_Heartbeat() )->register();
		( new WP_Cron_Doctor_Execution_Logger() )->register();
		( new WP_Cron_Doctor_Recorder() )->register();
		( new WP_Cron_Doctor_Alerter() )->register();
		( new WP_Cron_Doctor_Site_Health() )->register();
		( new WP_Cron_Doctor_REST() )->register();
		( new WP_Cron_Doctor_Admin_Bar() )->register();

		if ( is_admin() ) {
			( new WP_Cron_Doctor_Admin_Page() )->register();
			( new WP_Cron_Doctor_Dashboard_Widget() )->register();
			( new WP_Cron_Doctor_Settings() )->register();
			( new WP_Cron_Doctor_Network_Page() )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'cron-doctor', 'WP_Cron_Doctor_CLI' );
		}
	}

	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'tools.php?page=wp-cron-doctor' ) ) . '">' . esc_html__( 'Cron Doctor', 'wp-cron-doctor' ) . '</a>'
		);
		return $links;
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'wp-cron-doctor', false, dirname( plugin_basename( WP_CRON_DOCTOR_FILE ) ) . '/languages' );
	}

	public function add_weekly_schedule( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'wp-cron-doctor' ),
			);
		}
		return $schedules;
	}

	/**
	 * Cheap, admin-only housekeeping:
	 *  - runs the upgrade routine once per version (an autoloaded option, no extra query);
	 *  - re-creates missing events only on the plugin's own screens;
	 *  - if the monitor has gone stale (it normally runs hourly from cron) runs a check from the
	 *    admin request, throttled, so a dead cron cannot silence the monitor.
	 */
	public function admin_housekeeping() {
		if ( get_option( self::VERSION_OPTION ) !== WP_CRON_DOCTOR_VERSION ) {
			self::install();
		}
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		$on_plugin_screen = isset( $_GET['page'] ) && 'wp-cron-doctor' === $_GET['page'];
		if ( $on_plugin_screen ) {
			self::ensure_events();
		}
		if ( WP_Cron_Doctor_State::is_stale() && ! get_transient( 'wp_cron_doctor_stale_lock' ) ) {
			set_transient( 'wp_cron_doctor_stale_lock', 1, 15 * MINUTE_IN_SECONDS );
			( new WP_Cron_Doctor_Recorder() )->record( 'manual', array( 'loopback_timeout' => 3 ) );
		}
	}

	public static function ensure_events() {
		if ( ! wp_next_scheduled( 'wp_cron_doctor_hourly' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'wp_cron_doctor_hourly' );
		}
		if ( ! wp_next_scheduled( 'wp_cron_doctor_weekly_digest' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'wp_cron_doctor_weekly_digest' );
		}
	}

	/**
	 * Idempotent install / upgrade routine.
	 */
	public static function install() {
		self::ensure_events();

		// v1.x used a daily snapshot event; the hourly check replaces it.
		wp_clear_scheduled_hook( 'wp_cron_doctor_daily_snapshot' );

		if ( ! get_option( WP_Cron_Doctor_Heartbeat::OPTION_ACTIVE ) ) {
			update_option( WP_Cron_Doctor_Heartbeat::OPTION_ACTIVE, time(), true );
		}

		// The full state is only needed in admin: stop autoloading it on every request.
		$state = get_option( WP_Cron_Doctor_State::STATE_OPTION, null );
		if ( is_array( $state ) && ! empty( $state ) ) {
			// update_option() ignores an autoload change when the value is unchanged, so flip it explicitly.
			if ( function_exists( 'wp_set_option_autoload' ) ) {
				wp_set_option_autoload( WP_Cron_Doctor_State::STATE_OPTION, false );
			} else {
				delete_option( WP_Cron_Doctor_State::STATE_OPTION );
				add_option( WP_Cron_Doctor_State::STATE_OPTION, $state, '', 'no' );
			}
			WP_Cron_Doctor_State::update_state( $state ); // Also creates the small autoloaded badge.
		}

		// Options replaced by the new heartbeat and alert state.
		delete_option( 'wp_cron_doctor_last_heartbeat' );
		delete_option( 'wp_cron_doctor_last_alert' );

		update_option( self::VERSION_OPTION, WP_CRON_DOCTOR_VERSION, true );
	}

	public static function activate( $network_wide = false ) {
		self::install();
		// A first check shortly after activation also proves that cron can run at all.
		wp_schedule_single_event( time() + 30, 'wp_cron_doctor_hourly' );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'wp_cron_doctor_hourly' );
		wp_clear_scheduled_hook( 'wp_cron_doctor_weekly_digest' );
		wp_clear_scheduled_hook( 'wp_cron_doctor_daily_snapshot' );
	}
}
