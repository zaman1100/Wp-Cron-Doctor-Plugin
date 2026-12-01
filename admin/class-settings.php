<?php

defined( 'ABSPATH' ) || exit;

final class WP_Cron_Doctor_Settings {
	const OPTION = WP_Cron_Doctor_Config::OPTION;
	const GROUP  = 'wp_cron_doctor';

	public function register() {
		add_action( 'admin_init', array( $this, 'settings' ) );
	}

	public function settings() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => WP_Cron_Doctor_Config::defaults(),
			)
		);

		add_settings_section( 'wp_cron_doctor_alerts', __( 'Alerts', 'wp-cron-doctor' ), array( $this, 'alerts_intro' ), self::GROUP );
		add_settings_section( 'wp_cron_doctor_monitoring', __( 'Monitoring', 'wp-cron-doctor' ), array( $this, 'monitoring_intro' ), self::GROUP );
		add_settings_section( 'wp_cron_doctor_data', __( 'Logging and privacy', 'wp-cron-doctor' ), null, self::GROUP );

		$fields = array(
			'alerts_enabled' => array( __( 'Enable alerts', 'wp-cron-doctor' ), 'wp_cron_doctor_alerts', 'checkbox', __( 'Notify me when a cron problem appears, gets worse, or is resolved', 'wp-cron-doctor' ) ),
			'alert_email'    => array( __( 'Alert email', 'wp-cron-doctor' ), 'wp_cron_doctor_alerts', 'email', __( 'Leave empty to use the site admin email.', 'wp-cron-doctor' ) ),
			'extra_emails'   => array( __( 'Additional recipients', 'wp-cron-doctor' ), 'wp_cron_doctor_alerts', 'text', __( 'Comma separated email addresses.', 'wp-cron-doctor' ) ),
			'webhook_url'    => array( __( 'Webhook URL', 'wp-cron-doctor' ), 'wp_cron_doctor_alerts', 'url', __( 'Slack, Discord or any endpoint that accepts a JSON POST. HTTPS only.', 'wp-cron-doctor' ) ),
			'cooldown'       => array( __( 'Reminder interval (hours)', 'wp-cron-doctor' ), 'wp_cron_doctor_alerts', 'number', __( 'How often to repeat an unchanged alert (1–168). New problems are reported immediately.', 'wp-cron-doctor' ), 1, 168 ),
			'digest_enabled' => array( __( 'Weekly digest', 'wp-cron-doctor' ), 'wp_cron_doctor_alerts', 'checkbox', __( 'Send a weekly summary email', 'wp-cron-doctor' ) ),
			'stale_hours'    => array( __( 'Monitor is stale after (hours)', 'wp-cron-doctor' ), 'wp_cron_doctor_monitoring', 'number', __( 'The check runs hourly. If it has not run for this long, cron is treated as stopped (1–48).', 'wp-cron-doctor' ), 1, 48 ),
			'grace_minutes'  => array( __( 'Overdue grace period (minutes)', 'wp-cron-doctor' ), 'wp_cron_doctor_monitoring', 'number', __( 'An event counts as overdue only after this long (1–120). Raise it on low-traffic sites.', 'wp-cron-doctor' ), 1, 120 ),
			'ping_url'       => array( __( 'Heartbeat ping URL', 'wp-cron-doctor' ), 'wp_cron_doctor_monitoring', 'url', __( 'Pinged after every hourly check. Use a dead-man’s-switch service (Healthchecks.io, Uptime Kuma) that alerts you when pings stop.', 'wp-cron-doctor' ) ),
			'health_token'   => array( __( 'Health endpoint', 'wp-cron-doctor' ), 'wp_cron_doctor_monitoring', 'token', '' ),
			'log_enabled'    => array( __( 'Execution log', 'wp-cron-doctor' ), 'wp_cron_doctor_data', 'checkbox', __( 'Record duration, memory and failures of each cron hook (shown in the Activity tab)', 'wp-cron-doctor' ) ),
			'mask_args'      => array( __( 'Hide event arguments', 'wp-cron-doctor' ), 'wp_cron_doctor_data', 'checkbox', __( 'Do not show scheduled event arguments in the admin (they can contain personal data)', 'wp-cron-doctor' ) ),
			'history_length' => array( __( 'History length (days)', 'wp-cron-doctor' ), 'wp_cron_doctor_data', 'number', __( 'Maximum 365.', 'wp-cron-doctor' ), 1, 365 ),
		);
		foreach ( $fields as $key => $field ) {
			add_settings_field(
				$key,
				$field[0],
				array( $this, 'render_field' ),
				self::GROUP,
				$field[1],
				array(
					'key'         => $key,
					'type'        => $field[2],
					'description' => $field[3],
					'min'         => isset( $field[4] ) ? $field[4] : null,
					'max'         => isset( $field[5] ) ? $field[5] : null,
					'label_for'   => 'token' === $field[2] || 'checkbox' === $field[2] ? '' : 'wpcd-' . $key,
				)
			);
		}
	}

	public function alerts_intro() {
		echo '<p class="description">' . esc_html__( 'Alerts are state based: you get one message when a problem appears, another if a new problem is added, a reminder if nothing changes, and a recovery message when it is fixed.', 'wp-cron-doctor' ) . '</p>';
	}

	public function monitoring_intro() {
		echo '<p class="description">' . esc_html__( 'WP-Cron runs the monitor, so a dead cron can also silence it. The heartbeat ping and health endpoint let an external service notice that.', 'wp-cron-doctor' ) . '</p>';
	}

	public function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$existing = WP_Cron_Doctor_Config::all();
		$output   = array();

		$email                    = isset( $input['alert_email'] ) ? sanitize_email( $input['alert_email'] ) : '';
		$output['alert_email']    = is_email( $email ) ? $email : '';
		$extras                   = preg_split( '/[\s,;]+/', isset( $input['extra_emails'] ) ? (string) $input['extra_emails'] : '', -1, PREG_SPLIT_NO_EMPTY );
		$extras                   = array_filter( array_map( 'sanitize_email', (array) $extras ), 'is_email' );
		$output['extra_emails']   = implode( ', ', array_unique( $extras ) );
		$output['alerts_enabled'] = ! empty( $input['alerts_enabled'] );
		$output['digest_enabled'] = ! empty( $input['digest_enabled'] );
		$output['log_enabled']    = ! empty( $input['log_enabled'] );
		$output['mask_args']      = ! empty( $input['mask_args'] );
		$output['cooldown']       = isset( $input['cooldown'] ) ? min( 168, max( 1, absint( $input['cooldown'] ) ) ) : 24;
		$output['history_length'] = isset( $input['history_length'] ) ? min( 365, max( 1, absint( $input['history_length'] ) ) ) : 90;
		$output['stale_hours']    = isset( $input['stale_hours'] ) ? min( 48, max( 1, absint( $input['stale_hours'] ) ) ) : 3;
		$output['grace_minutes']  = isset( $input['grace_minutes'] ) ? min( 120, max( 1, absint( $input['grace_minutes'] ) ) ) : 5;

		foreach ( array( 'webhook_url', 'ping_url' ) as $url_key ) {
			$url                 = isset( $input[ $url_key ] ) ? esc_url_raw( trim( (string) $input[ $url_key ] ), array( 'https' ) ) : '';
			$output[ $url_key ] = $url;
		}

		// WordPress runs this callback twice when the option does not exist yet (update_option then
		// add_option), so a value that is already sanitised must survive a second pass unchanged.
		$token = (string) $existing['health_token'];
		if ( isset( $input['health_token'] ) && preg_match( '/^[A-Za-z0-9]{16,64}$/', (string) $input['health_token'] ) ) {
			$token = (string) $input['health_token'];
		}
		$action = isset( $input['token_action'] ) ? sanitize_key( $input['token_action'] ) : 'keep';
		if ( 'regenerate' === $action || ( 'enable' === $action && '' === $token ) ) {
			$token = wp_generate_password( 32, false, false );
		} elseif ( 'disable' === $action ) {
			$token = '';
		}
		$output['health_token'] = $token;

		return $output;
	}

	public function render_field( $args ) {
		$key      = $args['key'];
		$settings = WP_Cron_Doctor_Config::all();
		$value    = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$name     = self::OPTION . '[' . $key . ']';
		$id       = 'wpcd-' . $key;
		$desc     = $args['description'];

		switch ( $args['type'] ) {
			case 'checkbox':
				printf(
					'<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>',
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_html( $desc )
				);
				return;
			case 'number':
				printf(
					'<input type="number" id="%1$s" min="%2$d" max="%3$d" name="%4$s" value="%5$d" class="small-text"> <p class="description">%6$s</p>',
					esc_attr( $id ),
					(int) $args['min'],
					(int) $args['max'],
					esc_attr( $name ),
					(int) $value,
					esc_html( $desc )
				);
				return;
			case 'token':
				$this->render_token_field( $value );
				return;
			default:
				printf(
					'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text" %5$s> <p class="description">%6$s</p>',
					esc_attr( $args['type'] ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					'email' === $args['type'] ? 'placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '"' : '',
					esc_html( $desc )
				);
		}
	}

	private function render_token_field( $token ) {
		$name = self::OPTION . '[token_action]';
		if ( '' !== $token ) {
			$url = add_query_arg( 'token', $token, rest_url( 'wp-cron-doctor/v1/health' ) );
			printf( '<input type="text" readonly class="large-text code" value="%s" onfocus="this.select()">', esc_attr( $url ) );
		}
		?>
		<p>
			<select name="<?php echo esc_attr( $name ); ?>">
				<option value="keep"><?php echo '' === $token ? esc_html__( 'Disabled (keep)', 'wp-cron-doctor' ) : esc_html__( 'Enabled (keep)', 'wp-cron-doctor' ); ?></option>
				<?php if ( '' === $token ) : ?>
					<option value="enable"><?php esc_html_e( 'Enable and generate a token', 'wp-cron-doctor' ); ?></option>
				<?php else : ?>
					<option value="regenerate"><?php esc_html_e( 'Generate a new token', 'wp-cron-doctor' ); ?></option>
					<option value="disable"><?php esc_html_e( 'Disable', 'wp-cron-doctor' ); ?></option>
				<?php endif; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'A secret URL for uptime monitors. It returns HTTP 200 when cron is healthy and 503 when critical or when the monitor itself is stale. Add &strict=1 to also fail on warnings. Only a status word and score are exposed.', 'wp-cron-doctor' ); ?></p>
		<?php
	}
}
