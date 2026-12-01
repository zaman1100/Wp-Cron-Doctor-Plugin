<?php
defined( 'ABSPATH' ) || exit;

$history = WP_Cron_Doctor_State::get_history();
$recent  = array_reverse( array_slice( $history, 0, 30 ) );
?>
<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Cron health history', 'wp-cron-doctor' ); ?></h2>
<p class="description"><?php esc_html_e( 'A point is recorded when the status or the set of findings changes, and at least once a day.', 'wp-cron-doctor' ); ?></p>
<?php if ( ! empty( $recent ) ) : ?>
	<div class="wp-cron-doctor-trend" role="img" aria-label="<?php esc_attr_e( 'Status of the last 30 history points, oldest first', 'wp-cron-doctor' ); ?>">
		<?php foreach ( $recent as $snapshot ) : ?>
			<span class="is-<?php echo esc_attr( $snapshot['status'] ); ?>" title="<?php echo esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $snapshot['timestamp'] ) . ' — ' . strtoupper( $snapshot['status'] ) ); ?>"></span>
		<?php endforeach; ?>
	</div>
<?php endif; ?>
<table class="widefat striped">
	<thead><tr>
		<th><?php esc_html_e( 'Date', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Status', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Score', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Overdue events', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Action Scheduler issues', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Findings', 'wp-cron-doctor' ); ?></th>
	</tr></thead>
	<tbody>
	<?php if ( empty( $history ) ) : ?>
		<tr><td colspan="6"><?php esc_html_e( 'No snapshots recorded yet.', 'wp-cron-doctor' ); ?></td></tr>
	<?php else : ?>
		<?php foreach ( array_slice( $history, 0, 100 ) as $snapshot ) : ?>
			<tr>
				<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $snapshot['timestamp'] ) ); ?></td>
				<td><span class="wp-cron-doctor-badge is-<?php echo esc_attr( $snapshot['status'] ); ?>"><?php echo esc_html( strtoupper( $snapshot['status'] ) ); ?></span></td>
				<td><?php echo isset( $snapshot['score'] ) ? esc_html( (int) $snapshot['score'] ) : '&mdash;'; ?></td>
				<td><?php echo esc_html( isset( $snapshot['overdue'] ) ? $snapshot['overdue'] : 0 ); ?></td>
				<td><?php echo isset( $snapshot['action_scheduler'] ) && null !== $snapshot['action_scheduler'] ? esc_html( $snapshot['action_scheduler'] ) : '&mdash;'; ?></td>
				<td><?php echo ! empty( $snapshot['findings'] ) ? '<code>' . esc_html( implode( ', ', $snapshot['findings'] ) ) . '</code>' : '&mdash;'; ?></td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	</tbody>
</table>
<?php if ( count( $history ) > 100 ) : ?>
	<p class="description"><?php esc_html_e( 'Showing the latest 100 points.', 'wp-cron-doctor' ); ?></p>
<?php endif; ?>
