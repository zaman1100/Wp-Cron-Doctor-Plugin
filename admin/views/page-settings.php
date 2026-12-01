<?php
defined( 'ABSPATH' ) || exit;

// Pages outside the Settings menu do not print "Settings saved." on their own.
settings_errors();
?>
<form method="post" action="options.php" class="wp-cron-doctor-settings">
	<?php
	settings_fields( 'wp_cron_doctor' );
	do_settings_sections( 'wp_cron_doctor' );
	submit_button();
	?>
</form>
