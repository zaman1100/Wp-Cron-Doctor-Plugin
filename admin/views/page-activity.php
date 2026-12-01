<?php
defined( 'ABSPATH' ) || exit;

$log     = WP_Cron_Doctor_Execution_Logger::get_log();
$stats   = WP_Cron_Doctor_Execution_Logger::stats();
$enabled = (bool) WP_Cron_Doctor_Config::get( 'log_enabled' );
$status_labels = array(
	'ok'         => array( 'ok', __( 'OK', 'wp-cron-doctor' ) ),
	'fatal'      => array( 'critical', __( 'FATAL ERROR', 'wp-cron-doctor' ) ),
	'incomplete' => array( 'warning', __( 'DID NOT FINISH', 'wp-cron-doctor' ) ),
);
?>
<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Cron activity', 'wp-cron-doctor' ); ?></h2>

<?php if ( ! $enabled ) : ?>
	<div class="notice notice-warning inline"><p>
		<?php esc_html_e( 'The execution log is turned off.', 'wp-cron-doctor' ); ?>
		<a href="<?php echo esc_url( WP_Cron_Doctor_Admin_Page::url( 'settings' ) ); ?>"><?php esc_html_e( 'Enable it in Settings', 'wp-cron-doctor' ); ?></a>
	</p></div>
<?php endif; ?>

<?php if ( empty( $log ) ) : ?>
	<div class="wp-cron-doctor-empty">
		<span class="dashicons dashicons-clock" aria-hidden="true"></span>
		<p><?php esc_html_e( 'Nothing recorded yet. Every time WP-Cron runs a due hook, its duration, memory use and outcome are logged here. If a hook crashes PHP, you will see which one and why.', 'wp-cron-doctor' ); ?></p>
	</div>
<?php else : ?>
	<h3><?php esc_html_e( 'Per hook', 'wp-cron-doctor' ); ?></h3>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Hook', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Owner', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Runs', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Failures', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Average', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Slowest', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Last run', 'wp-cron-doctor' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( array_slice( $stats, 0, 50 ) as $row ) : ?>
			<tr>
				<td><code><?php echo esc_html( $row['hook'] ); ?></code></td>
				<td><?php echo esc_html( implode( ', ', WP_Cron_Doctor_Source_Resolver::for_hook( $row['hook'] ) ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $row['runs'] ) ); ?></td>
				<td><?php echo $row['failures'] ? '<span class="wp-cron-doctor-badge is-critical">' . esc_html( number_format_i18n( $row['failures'] ) ) . '</span>' : '0'; ?></td>
				<td><?php echo esc_html( number_format_i18n( $row['avg_ms'] ) ); ?> ms</td>
				<td><?php echo esc_html( number_format_i18n( $row['max_ms'] ) ); ?> ms</td>
				<td><?php echo esc_html( sprintf( /* translators: %s is a time span. */ __( '%s ago', 'wp-cron-doctor' ), human_time_diff( $row['last'] ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h3><?php esc_html_e( 'Recent runs', 'wp-cron-doctor' ); ?></h3>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'When', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Hook', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Result', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Duration', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Memory', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Details', 'wp-cron-doctor' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( array_slice( $log, 0, 60 ) as $entry ) : ?>
			<?php $label = isset( $status_labels[ $entry['s'] ] ) ? $status_labels[ $entry['s'] ] : array( 'neutral', strtoupper( $entry['s'] ) ); ?>
			<tr>
				<td title="<?php echo esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry['t'] ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s is a time span. */ __( '%s ago', 'wp-cron-doctor' ), human_time_diff( $entry['t'] ) ) ); ?></td>
				<td><code><?php echo esc_html( $entry['h'] ); ?></code></td>
				<td><span class="wp-cron-doctor-badge is-<?php echo esc_attr( $label[0] ); ?>"><?php echo esc_html( $label[1] ); ?></span></td>
				<td><?php echo esc_html( number_format_i18n( $entry['ms'] ) ); ?> ms</td>
				<td><?php echo esc_html( size_format( (int) $entry['kb'] * 1024 ) ); ?></td>
				<td><?php echo esc_html( $entry['m'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
