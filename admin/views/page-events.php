<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$paged  = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
// phpcs:enable
if ( ! in_array( $filter, array( 'all', 'overdue', 'orphan', 'recurring', 'single' ), true ) ) {
	$filter = 'all';
}
$counts = WP_Cron_Doctor_Event_Manager::counts();
$result = WP_Cron_Doctor_Event_Manager::query(
	array(
		'filter' => $filter,
		's'      => $search,
		'paged'  => $paged,
	)
);
$labels = array(
	'all'       => __( 'All', 'wp-cron-doctor' ),
	'overdue'   => __( 'Overdue', 'wp-cron-doctor' ),
	'orphan'    => __( 'No callback', 'wp-cron-doctor' ),
	'recurring' => __( 'Recurring', 'wp-cron-doctor' ),
	'single'    => __( 'Single', 'wp-cron-doctor' ),
);
$return = WP_Cron_Doctor_Admin_Page::url(
	'events',
	array_filter(
		array(
			'filter' => 'all' === $filter ? '' : $filter,
			's'      => $search,
			'paged'  => $result['paged'] > 1 ? $result['paged'] : '',
		)
	)
);
$now = time();
?>
<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Scheduled events', 'wp-cron-doctor' ); ?></h2>

<ul class="subsubsub">
	<?php
	$links = array();
	foreach ( $labels as $slug => $label ) {
		$links[] = sprintf(
			'<li><a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a></li>',
			esc_url( WP_Cron_Doctor_Admin_Page::url( 'events', array_filter( array( 'filter' => 'all' === $slug ? '' : $slug, 's' => $search ) ) ) ),
			$slug === $filter ? ' class="current" aria-current="page"' : '',
			esc_html( $label ),
			esc_html( number_format_i18n( $counts[ $slug ] ) )
		);
	}
	echo wp_kses_post( implode( ' | ', $links ) );
	?>
</ul>

<form method="get" class="search-box wp-cron-doctor-search">
	<input type="hidden" name="page" value="<?php echo esc_attr( WP_Cron_Doctor_Admin_Page::SLUG ); ?>">
	<input type="hidden" name="tab" value="events">
	<?php if ( 'all' !== $filter ) : ?>
		<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
	<?php endif; ?>
	<label class="screen-reader-text" for="wpcd-event-search"><?php esc_html_e( 'Search hooks or plugins', 'wp-cron-doctor' ); ?></label>
	<input type="search" id="wpcd-event-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search hook or plugin…', 'wp-cron-doctor' ); ?>">
	<input type="submit" class="button" value="<?php esc_attr_e( 'Search', 'wp-cron-doctor' ); ?>">
</form>

<?php if ( 'orphan' === $filter && $counts['orphan'] ) : ?>
	<div class="notice notice-info inline">
		<p><?php esc_html_e( 'These hooks have no code attached in this request. They usually come from removed plugins, but a hook registered only in a specific context (for example only on the front end) can look orphaned. Review before cleaning.', 'wp-cron-doctor' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'wp_cron_doctor_event' ); ?>
			<input type="hidden" name="action" value="wp_cron_doctor_event">
			<input type="hidden" name="do" value="clean_orphans">
			<input type="hidden" name="return" value="<?php echo esc_url( $return ); ?>">
			<p><button type="submit" class="button" data-confirm="<?php esc_attr_e( 'Delete every event whose hook has no callback?', 'wp-cron-doctor' ); ?>"><?php esc_html_e( 'Remove all orphaned events', 'wp-cron-doctor' ); ?></button></p>
		</form>
	</div>
<?php endif; ?>

<table class="widefat striped wp-cron-doctor-events">
	<thead><tr>
		<th><?php esc_html_e( 'Hook', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Owner', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Schedule', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Next run', 'wp-cron-doctor' ); ?></th>
		<th><?php esc_html_e( 'Arguments', 'wp-cron-doctor' ); ?></th>
		<th class="col-actions"><?php esc_html_e( 'Actions', 'wp-cron-doctor' ); ?></th>
	</tr></thead>
	<tbody>
	<?php if ( empty( $result['rows'] ) ) : ?>
		<tr><td colspan="6"><?php esc_html_e( 'No events match.', 'wp-cron-doctor' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $result['rows'] as $row ) : ?>
		<?php $owners = WP_Cron_Doctor_Source_Resolver::for_hook( $row['hook'] ); ?>
		<tr>
			<td>
				<code><?php echo esc_html( $row['hook'] ); ?></code>
				<?php if ( $row['overdue'] ) : ?><span class="wp-cron-doctor-badge is-warning"><?php esc_html_e( 'OVERDUE', 'wp-cron-doctor' ); ?></span><?php endif; ?>
				<?php if ( $row['orphan'] ) : ?><span class="wp-cron-doctor-badge is-neutral"><?php esc_html_e( 'NO CALLBACK', 'wp-cron-doctor' ); ?></span><?php endif; ?>
				<?php if ( $row['invalid'] ) : ?><span class="wp-cron-doctor-badge is-critical"><?php esc_html_e( 'BAD SCHEDULE', 'wp-cron-doctor' ); ?></span><?php endif; ?>
			</td>
			<td><?php echo $owners ? esc_html( implode( ', ', $owners ) ) : '&mdash;'; ?></td>
			<td>
				<?php
				if ( $row['schedule'] ) {
					echo esc_html( $row['label'] ? $row['label'] : $row['schedule'] );
				} else {
					esc_html_e( 'Single event', 'wp-cron-doctor' );
				}
				?>
			</td>
			<td title="<?php echo esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['timestamp'] ) ); ?>">
				<?php
				if ( $row['timestamp'] <= $now ) {
					/* translators: %s is a time span. */
					echo esc_html( sprintf( __( '%s ago', 'wp-cron-doctor' ), human_time_diff( $row['timestamp'], $now ) ) );
				} else {
					/* translators: %s is a time span. */
					echo esc_html( sprintf( __( 'in %s', 'wp-cron-doctor' ), human_time_diff( $now, $row['timestamp'] ) ) );
				}
				?>
			</td>
			<td><?php echo esc_html( WP_Cron_Doctor_Event_Manager::format_args( $row['args'] ) ); ?></td>
			<td class="col-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp-cron-doctor-inline-form">
					<?php wp_nonce_field( 'wp_cron_doctor_event' ); ?>
					<input type="hidden" name="action" value="wp_cron_doctor_event">
					<input type="hidden" name="ts" value="<?php echo esc_attr( $row['timestamp'] ); ?>">
					<input type="hidden" name="hook" value="<?php echo esc_attr( $row['hook'] ); ?>">
					<input type="hidden" name="sig" value="<?php echo esc_attr( $row['sig'] ); ?>">
					<input type="hidden" name="return" value="<?php echo esc_url( $return ); ?>">
					<button type="submit" name="do" value="run" class="button button-small"><?php esc_html_e( 'Run now', 'wp-cron-doctor' ); ?></button>
					<button type="submit" name="do" value="delete" class="button button-small button-link-delete" data-confirm="<?php esc_attr_e( 'Delete this scheduled event?', 'wp-cron-doctor' ); ?>"><?php esc_html_e( 'Delete', 'wp-cron-doctor' ); ?></button>
					<?php if ( $row['orphan'] ) : ?>
						<button type="submit" name="do" value="delete_hook" class="button button-small button-link-delete" data-confirm="<?php esc_attr_e( 'Delete every event for this hook?', 'wp-cron-doctor' ); ?>"><?php esc_html_e( 'Delete all', 'wp-cron-doctor' ); ?></button>
					<?php endif; ?>
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<?php if ( $result['pages'] > 1 ) : ?>
	<div class="tablenav bottom"><div class="tablenav-pages">
		<?php
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $result['paged'],
					'total'     => $result['pages'],
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
				)
			)
		);
		?>
	</div></div>
<?php endif; ?>
