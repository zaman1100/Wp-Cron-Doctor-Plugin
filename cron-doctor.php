<?php
/**
 * Plugin Name: WP Cron Doctor
 * Plugin URI:  https://github.com/zaman1100/wp-cron-doctor
 * Description: Monitors WordPress cron, explains failures, manages scheduled events and sends actionable alerts.
 * Version:     2.0.0
 * Author:      zaman1100
 * Author URI:  https://github.com/zaman1100
 * Text Domain: wp-cron-doctor
 * Domain Path: /languages
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP:      7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_CRON_DOCTOR_VERSION', '2.0.0' );
define( 'WP_CRON_DOCTOR_FILE', __FILE__ );
define( 'WP_CRON_DOCTOR_PATH', plugin_dir_path( __FILE__ ) );
define( 'WP_CRON_DOCTOR_URL', plugin_dir_url( __FILE__ ) );

require_once WP_CRON_DOCTOR_PATH . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'WP_Cron_Doctor_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WP_Cron_Doctor_Plugin', 'deactivate' ) );

WP_Cron_Doctor_Plugin::instance();
