<?php
defined( 'ABSPATH' ) || exit;

$env      = WP_Cron_Doctor_Environment::collect();
$cron_url = $env['cron_url'];
$path     = untrailingslashit( ABSPATH );
$snippets = array(
	'wpconfig' => array(
		__( '1. Turn off the visitor-triggered runner (wp-config.php)', 'wp-cron-doctor' ),
		"define( 'DISABLE_WP_CRON', true );",
	),
	'http'     => array(
		__( '2a. Crontab entry using HTTP (works on any host)', 'wp-cron-doctor' ),
		'*/5 * * * * curl -fsS -o /dev/null "' . $cron_url . '?doing_wp_cron"',
	),
	'cli'      => array(
		__( '2b. Crontab entry using WP-CLI (faster, no web server involved)', 'wp-cron-doctor' ),
		'*/5 * * * * cd ' . $path . ' && wp cron event run --due-now >/dev/null 2>&1',
	),
);
$token    = (string) WP_Cron_Doctor_Config::get( 'health_token' );
?>
<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Set up a reliable server cron', 'wp-cron-doctor' ); ?></h2>
<p class="description"><?php esc_html_e( 'WP-Cron only runs when someone visits the site. A real cron job running every 5 minutes is more precise and avoids slowing visitors down. Add step 2 first, confirm the Status tab shows events running, then do step 1.', 'wp-cron-doctor' ); ?></p>
<div class="wp-cron-doctor-snippets">
	<?php foreach ( $snippets as $key => $snippet ) : ?>
		<div class="wp-cron-doctor-snippet">
			<div class="wp-cron-doctor-snippet__head">
				<strong><?php echo esc_html( $snippet[0] ); ?></strong>
				<button type="button" class="button button-small" data-copy="#wpcd-snippet-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Copy', 'wp-cron-doctor' ); ?></button>
			</div>
			<pre id="wpcd-snippet-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $snippet[1] ); ?></pre>
		</div>
	<?php endforeach; ?>
</div>
<p class="description"><?php esc_html_e( 'On shared hosting, add the crontab line in your control panel (cPanel, Plesk, hPanel…) under “Cron Jobs”. Managed hosts often provide a built-in setting instead.', 'wp-cron-doctor' ); ?></p>

<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Monitoring integrations', 'wp-cron-doctor' ); ?></h2>
<table class="widefat striped wp-cron-doctor-kv">
	<tbody>
		<tr>
			<th scope="row"><?php esc_html_e( 'Health endpoint', 'wp-cron-doctor' ); ?></th>
			<td>
				<?php if ( '' === $token ) : ?>
					<?php esc_html_e( 'Disabled.', 'wp-cron-doctor' ); ?> <a href="<?php echo esc_url( WP_Cron_Doctor_Admin_Page::url( 'settings' ) ); ?>"><?php esc_html_e( 'Enable in Settings', 'wp-cron-doctor' ); ?></a>
				<?php else : ?>
					<code><?php echo esc_html( add_query_arg( 'token', $token, rest_url( 'wp-cron-doctor/v1/health' ) ) ); ?></code>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'WP-CLI', 'wp-cron-doctor' ); ?></th>
			<td><code>wp cron-doctor status</code> · <code>wp cron-doctor check</code> · <code>wp cron-doctor events --overdue</code> · <code>wp cron-doctor clean --orphans</code> · <code>wp cron-doctor report</code></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Hooks for developers', 'wp-cron-doctor' ); ?></th>
			<td><code>wp_cron_doctor_findings</code> (filter) · <code>wp_cron_doctor_snapshot_recorded</code> · <code>wp_cron_doctor_alert_sent</code> (actions)</td>
		</tr>
	</tbody>
</table>

<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Environment', 'wp-cron-doctor' ); ?></h2>
<?php
$yes = __( 'Yes', 'wp-cron-doctor' );
$no  = __( 'No', 'wp-cron-doctor' );
$rows = array(
	__( 'WordPress', 'wp-cron-doctor' )                => $env['wordpress'],
	__( 'PHP', 'wp-cron-doctor' )                      => $env['php'],
	__( 'Memory limit', 'wp-cron-doctor' )             => $env['memory_limit'],
	__( 'Max execution time', 'wp-cron-doctor' )       => $env['max_execution'] . ' s',
	__( 'Persistent object cache', 'wp-cron-doctor' )  => $env['object_cache'] ? $yes : $no,
	__( 'Multisite', 'wp-cron-doctor' )                => $env['multisite'] ? $yes : $no,
	'DISABLE_WP_CRON'                                  => $env['cron_disabled'] ? $yes : $no,
	'ALTERNATE_WP_CRON'                                => $env['cron_alternate'] ? $yes : $no,
	'WP_CRON_LOCK_TIMEOUT'                             => $env['lock_timeout'] . ' s',
	__( 'wp-cron.php present', 'wp-cron-doctor' )      => $env['cron_file'] ? $yes : $no,
	__( 'Maintenance file present', 'wp-cron-doctor' ) => $env['maintenance_file'] ? $yes : $no,
	__( 'Cron filters in use', 'wp-cron-doctor' )      => $env['cron_filters'] ? implode( ', ', $env['cron_filters'] ) : __( 'None', 'wp-cron-doctor' ),
	__( 'Time zone', 'wp-cron-doctor' )                => $env['timezone'],
);
?>
<table class="widefat striped wp-cron-doctor-kv"><tbody>
	<?php foreach ( $rows as $label => $value ) : ?>
		<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
	<?php endforeach; ?>
</tbody></table>

<h2 class="wp-cron-doctor-heading"><?php esc_html_e( 'Support report', 'wp-cron-doctor' ); ?></h2>
<p class="description"><?php esc_html_e( 'A JSON file with the diagnosis, environment, hook list and recent runs. Event arguments, emails, URLs and tokens are left out, so it is safe to attach to a support ticket.', 'wp-cron-doctor' ); ?></p>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'wp_cron_doctor_report' ); ?>
	<input type="hidden" name="action" value="wp_cron_doctor_report">
	<?php submit_button( __( 'Download report', 'wp-cron-doctor' ), 'secondary', 'submit', false ); ?>
</form>
