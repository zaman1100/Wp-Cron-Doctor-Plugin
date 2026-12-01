<?php
defined( 'ABSPATH' ) || exit;

$state = WP_Cron_Doctor_State::get_state();
if ( empty( $state ) ) {
	( new WP_Cron_Doctor_Recorder() )->record( 'manual' );
	$state = WP_Cron_Doctor_State::get_state();
}
$cron_status = isset( $state['status'] ) ? $state['status'] : 'ok';
$score       = isset( $state['score'] ) ? (int) $state['score'] : 100;
$summary     = isset( $state['summary'] ) && is_array( $state['summary'] ) ? $state['summary'] : array();
$checked     = isset( $state['timestamp'] ) ? (int) $state['timestamp'] : 0;
$is_stale    = WP_Cron_Doctor_State::is_stale( $checked );
$settings    = WP_Cron_Doctor_Config::all();

$last_event = isset( $summary['last_cron_event'] ) ? (int) $summary['last_cron_event'] : 0;
$as_ok      = ! empty( $summary['action_scheduler_available'] );
$as_total   = (int) ( isset( $summary['action_scheduler_past_due'] ) ? $summary['action_scheduler_past_due'] : 0 )
	+ (int) ( isset( $summary['action_scheduler_failed'] ) ? $summary['action_scheduler_failed'] : 0 )
	+ (int) ( isset( $summary['action_scheduler_stuck'] ) ? $summary['action_scheduler_stuck'] : 0 );
$overdue    = (int) ( isset( $summary['overdue_events'] ) ? $summary['overdue_events'] : 0 );
$locks      = (int) ( isset( $summary['stuck_locks'] ) ? $summary['stuck_locks'] : 0 );
$loopback   = ! empty( $summary['loopback_ok'] );
$disabled   = ! empty( $summary['cron_disabled'] );
$total_ev   = (int) ( isset( $summary['total_events'] ) ? $summary['total_events'] : 0 );
$bytes      = (int) ( isset( $summary['cron_bytes'] ) ? $summary['cron_bytes'] : 0 );
$failures   = WP_Cron_Doctor_Execution_Logger::recent_failures();
$stale_secs = WP_Cron_Doctor_Config::stale_seconds();
$alive      = $last_event && ( time() - $last_event ) <= $stale_secs;

$headline = array(
	'ok'       => __( 'Cron is healthy', 'wp-cron-doctor' ),
	'warning'  => __( 'Cron needs attention', 'wp-cron-doctor' ),
	'critical' => __( 'Cron has a critical problem', 'wp-cron-doctor' ),
);
$cards    = array(
	array(
		'label' => __( 'Scheduled events run', 'wp-cron-doctor' ),
		'value' => $last_event ? sprintf( /* translators: %s is a time span. */ __( '%s ago', 'wp-cron-doctor' ), human_time_diff( $last_event ) ) : __( 'Not seen yet', 'wp-cron-doctor' ),
		'tone'  => $last_event ? ( $alive ? 'ok' : 'critical' ) : 'neutral',
		'hint'  => __( 'Last time the hourly check executed from cron', 'wp-cron-doctor' ),
	),
	array(
		'label' => __( 'Overdue events', 'wp-cron-doctor' ),
		'value' => number_format_i18n( $overdue ),
		'tone'  => $overdue > 0 ? 'warning' : 'ok',
		'hint'  => '',
	),
	array(
		'label' => __( 'Loopback request', 'wp-cron-doctor' ),
		'value' => $loopback ? __( 'Working', 'wp-cron-doctor' ) : __( 'Failed', 'wp-cron-doctor' ),
		'tone'  => $loopback ? 'ok' : ( $disabled ? 'warning' : 'critical' ),
		'hint'  => '',
	),
	array(
		'label' => __( 'Cron trigger', 'wp-cron-doctor' ),
		'value' => $disabled ? __( 'Server cron', 'wp-cron-doctor' ) : __( 'Visitor-triggered', 'wp-cron-doctor' ),
		'tone'  => 'neutral',
		'hint'  => '',
	),
	array(
		'label' => __( 'Crashed hooks (24h)', 'wp-cron-doctor' ),
		'value' => number_format_i18n( count( $failures ) + $locks ),
		'tone'  => ( count( $failures ) + $locks ) > 0 ? 'warning' : 'ok',
		'hint'  => '',
	),
	array(
		'label' => __( 'Action Scheduler', 'wp-cron-doctor' ),
		'value' => $as_ok ? ( $as_total ? sprintf( /* translators: %d is a number of actions. */ _n( '%d problem', '%d problems', $as_total, 'wp-cron-doctor' ), $as_total ) : __( 'Healthy', 'wp-cron-doctor' ) ) : __( 'Not installed', 'wp-cron-doctor' ),
		'tone'  => $as_ok ? ( $as_total ? 'warning' : 'ok' ) : 'neutral',
		'hint'  => '',
	),
	array(
		'label' => __( 'Cron array', 'wp-cron-doctor' ),
		'value' => sprintf( /* translators: 1: number of events, 2: size. */ __( '%1$s events · %2$s', 'wp-cron-doctor' ), number_format_i18n( $total_ev ), size_format( $bytes ) ),
		'tone'  => ( $total_ev > 1000 || $bytes > 512 * KB_IN_BYTES ) ? 'warning' : 'neutral',
		'hint'  => '',
	),
	array(
		'label' => __( 'Clutter', 'wp-cron-doctor' ),
		'value' => sprintf( /* translators: 1: number of duplicates, 2: number of orphan hooks. */ __( '%1$d duplicates · %2$d orphans', 'wp-cron-doctor' ), (int) ( isset( $summary['duplicates'] ) ? $summary['duplicates'] : 0 ), (int) ( isset( $summary['orphan_hooks'] ) ? $summary['orphan_hooks'] : 0 ) ),
		'tone'  => ( ! empty( $summary['duplicates'] ) || ! empty( $summary['orphan_hooks'] ) ) ? 'warning' : 'ok',
		'hint'  => '',
	),
);
?>
<?php if ( $is_stale ) : ?>
	<div class="notice notice-warning inline wp-cron-doctor-stale">
		<p>
			<strong><?php esc_html_e( 'The monitor is stale.', 'wp-cron-doctor' ); ?></strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s is a time span. */
					__( 'The hourly check last ran %s ago. This usually means WP-Cron is not running. The numbers below were refreshed from this admin page.', 'wp-cron-doctor' ),
					human_time_diff( $checked )
				)
			);
			?>
		</p>
	</div>
<?php endif; ?>

<?php if ( empty( $settings['alerts_enabled'] ) ) : ?>
	<div class="notice notice-info inline">
		<p>
			<?php esc_html_e( 'Alerts are off, so nobody will be told when cron breaks.', 'wp-cron-doctor' ); ?>
			<a href="<?php echo esc_url( WP_Cron_Doctor_Admin_Page::url( 'settings' ) ); ?>"><?php esc_html_e( 'Turn on alerts', 'wp-cron-doctor' ); ?></a>
		</p>
	</div>
<?php endif; ?>

<div class="wp-cron-doctor-status status-<?php echo esc_attr( $cron_status ); ?>">
	<div class="wp-cron-doctor-score" style="--cd-score: <?php echo esc_attr( $score ); ?>;" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d is a health score from 0 to 100. */ __( 'Health score %d out of 100', 'wp-cron-doctor' ), $score ) ); ?>">
		<span><?php echo esc_html( $score ); ?></span>
	</div>
	<div class="wp-cron-doctor-status__text">
		<h2><?php echo esc_html( isset( $headline[ $cron_status ] ) ? $headline[ $cron_status ] : $headline['ok'] ); ?></h2>
		<p>
			<?php
			if ( $checked ) {
				/* translators: %s is a human-readable time difference, for example "5 mins". */
				echo esc_html( sprintf( __( 'Last checked %s ago.', 'wp-cron-doctor' ), human_time_diff( $checked ) ) );
			}
			?>
		</p>
		<p id="wp-cron-doctor-refresh-error" class="wp-cron-doctor-error" role="alert" hidden></p>
	</div>
	<button type="button" class="button button-primary" id="wp-cron-doctor-refresh"><span class="dashicons dashicons-update" aria-hidden="true"></span> <span class="wp-cron-doctor-refresh__label"><?php esc_html_e( 'Refresh diagnosis', 'wp-cron-doctor' ); ?></span></button>
</div>

<div class="wp-cron-doctor-cards">
	<?php foreach ( $cards as $card ) : ?>
		<div class="wp-cron-doctor-card is-<?php echo esc_attr( $card['tone'] ); ?>"<?php echo $card['hint'] ? ' title="' . esc_attr( $card['hint'] ) . '"' : ''; ?>>
			<span class="wp-cron-doctor-card__label"><?php echo esc_html( $card['label'] ); ?></span>
			<strong class="wp-cron-doctor-card__value"><?php echo esc_html( $card['value'] ); ?></strong>
		</div>
	<?php endforeach; ?>
</div>

<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Findings', 'wp-cron-doctor' ); ?></h2>
<table class="widefat striped wp-cron-doctor-findings">
	<thead>
		<tr><th class="col-severity"><?php esc_html_e( 'Severity', 'wp-cron-doctor' ); ?></th><th><?php esc_html_e( 'Symptom', 'wp-cron-doctor' ); ?></th><th><?php esc_html_e( 'Suggested fix', 'wp-cron-doctor' ); ?></th></tr>
	</thead>
	<tbody>
	<?php foreach ( isset( $state['findings'] ) ? $state['findings'] : array() as $finding ) : ?>
		<tr>
			<td><span class="wp-cron-doctor-badge is-<?php echo esc_attr( $finding['severity'] ); ?>"><?php echo esc_html( strtoupper( $finding['severity'] ) ); ?></span></td>
			<td><?php echo esc_html( $finding['symptom'] ); ?></td>
			<td><?php echo esc_html( $finding['suggestion'] ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<?php $groups = isset( $state['overdue_groups'] ) && is_array( $state['overdue_groups'] ) ? $state['overdue_groups'] : array(); ?>
<?php if ( ! empty( $groups ) ) : ?>
	<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Overdue events by hook', 'wp-cron-doctor' ); ?></h2>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Hook', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Owner', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Events', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Oldest is overdue for', 'wp-cron-doctor' ); ?></th>
			<th><?php esc_html_e( 'Schedule', 'wp-cron-doctor' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $groups as $group ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( WP_Cron_Doctor_Admin_Page::url( 'events', array( 's' => $group['hook'] ) ) ); ?>"><code><?php echo esc_html( $group['hook'] ); ?></code></a></td>
				<td><?php echo esc_html( implode( ', ', WP_Cron_Doctor_Source_Resolver::for_hook( $group['hook'] ) ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $group['count'] ) ); ?></td>
				<td><?php echo esc_html( human_time_diff( (int) $group['oldest_ts'] ) ); ?></td>
				<td><?php echo esc_html( $group['schedule'] ? $group['schedule'] : __( 'Single event', 'wp-cron-doctor' ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $overdue > array_sum( wp_list_pluck( $groups, 'count' ) ) ) : ?>
		<p class="description"><?php esc_html_e( 'Only the 20 oldest hooks are shown. Use the Events tab to see everything.', 'wp-cron-doctor' ); ?></p>
	<?php endif; ?>
<?php endif; ?>
