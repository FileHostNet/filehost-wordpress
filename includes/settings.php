<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function filehost_defaults() {
	return array(
		'api_key'          => '',
		'base_url'         => 'https://filehost.net',
		'folder'           => '',
		'width'            => 640,
		'height'           => 360,
		'responsive'       => 1,
		'dead_link_remove' => 0,
	);
}

function filehost_option( $name ) {
	$options = wp_parse_args( (array) get_option( 'filehost_settings', array() ), filehost_defaults() );

	return isset( $options[ $name ] ) ? $options[ $name ] : null;
}

function filehost_base_url() {
	$base = untrailingslashit( (string) filehost_option( 'base_url' ) );

	return $base !== '' ? $base : 'https://filehost.net';
}

add_action(
	'admin_menu',
	static function () {
		add_options_page( __( 'FileHost', 'filehost-video' ), __( 'FileHost', 'filehost-video' ), 'manage_options', 'filehost', 'filehost_settings_page' );
	}
);

add_action(
	'admin_init',
	static function () {
		register_setting( 'filehost', 'filehost_settings', array( 'sanitize_callback' => 'filehost_sanitize_settings' ) );
	}
);

function filehost_sanitize_settings( $input ) {
	$old   = wp_parse_args( (array) get_option( 'filehost_settings', array() ), filehost_defaults() );
	$input = (array) $input;
	$key   = isset( $input['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $input['api_key'] ) ) ) : '';
	$base  = isset( $input['base_url'] ) ? esc_url_raw( trim( (string) wp_unslash( $input['base_url'] ) ) ) : '';

	$out = array(
		// An empty field keeps the saved key (the field is never filled back in).
		'api_key'          => $key !== '' ? $key : $old['api_key'],
		'base_url'         => $base !== '' && preg_match( '#^https?://#i', $base ) ? untrailingslashit( $base ) : 'https://filehost.net',
		'folder'           => isset( $input['folder'] ) ? sanitize_text_field( wp_unslash( $input['folder'] ) ) : '',
		'width'            => max( 160, min( 3840, (int) ( isset( $input['width'] ) ? $input['width'] : 640 ) ) ),
		'height'           => max( 90, min( 2160, (int) ( isset( $input['height'] ) ? $input['height'] : 360 ) ) ),
		'responsive'       => empty( $input['responsive'] ) ? 0 : 1,
		'dead_link_remove' => empty( $input['dead_link_remove'] ) ? 0 : 1,
	);

	if ( ! empty( $input['forget_key'] ) ) {
		$out['api_key'] = '';
	}

	if ( $out['api_key'] !== '' && ( $out['api_key'] !== $old['api_key'] || $out['base_url'] !== $old['base_url'] ) ) {
		$check = ( new FileHost_API( $out['api_key'], $out['base_url'] ) )->account_info();

		if ( is_wp_error( $check ) ) {
			add_settings_error( 'filehost_settings', 'filehost_key', sprintf( /* translators: %s: error message from FileHost.net */ __( 'The API key was not accepted: %s', 'filehost-video' ), $check->get_error_message() ) );
			$out['api_key'] = $old['api_key'];
		} else {
			add_settings_error( 'filehost_settings', 'filehost_key', __( 'Connected to FileHost.net.', 'filehost-video' ), 'success' );
		}
	}

	delete_transient( 'filehost_stats' );

	return $out;
}

function filehost_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$key     = (string) filehost_option( 'api_key' );
	$folders = $key !== '' ? FileHost_API::instance()->folders( '' ) : array();
	?>
	<div class="wrap filehost-wrap">
		<h1><?php esc_html_e( 'FileHost', 'filehost-video' ); ?></h1>
		<?php settings_errors( 'filehost_settings' ); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'filehost' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="filehost_api_key"><?php esc_html_e( 'API key', 'filehost-video' ); ?></label></th>
					<td>
						<input type="password" id="filehost_api_key" name="filehost_settings[api_key]" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $key !== '' ? str_repeat( '*', 8 ) . substr( $key, -4 ) : '' ); ?>">
						<a class="button" href="<?php echo esc_url( filehost_base_url() . '/dashboard/settings/api' ); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Settings > API Access on FileHost.net', 'filehost-video' ); ?>"><?php esc_html_e( 'Get a key', 'filehost-video' ); ?></a>
						<?php if ( $key !== '' ) : ?>
							<label class="filehost-inline"><input type="checkbox" name="filehost_settings[forget_key]" value="1"> <?php esc_html_e( 'Remove key', 'filehost-video' ); ?></label>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="filehost_folder"><?php esc_html_e( 'Upload folder', 'filehost-video' ); ?></label></th>
					<td>
						<select id="filehost_folder" name="filehost_settings[folder]">
							<option value=""><?php esc_html_e( 'Top level', 'filehost-video' ); ?></option>
							<?php if ( is_array( $folders ) && ! empty( $folders['folders'] ) ) : ?>
								<?php foreach ( $folders['folders'] as $folder ) : ?>
									<option value="<?php echo esc_attr( $folder['fld_id'] ); ?>" <?php selected( filehost_option( 'folder' ), $folder['fld_id'] ); ?>><?php echo esc_html( $folder['name'] ); ?></option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Player size', 'filehost-video' ); ?></th>
					<td>
						<input type="number" min="160" max="3840" name="filehost_settings[width]" value="<?php echo esc_attr( filehost_option( 'width' ) ); ?>" class="small-text"> x
						<input type="number" min="90" max="2160" name="filehost_settings[height]" value="<?php echo esc_attr( filehost_option( 'height' ) ); ?>" class="small-text">
						<label class="filehost-inline"><input type="checkbox" name="filehost_settings[responsive]" value="1" <?php checked( filehost_option( 'responsive' ), 1 ); ?>> <?php esc_html_e( 'Full width', 'filehost-video' ); ?></label>
					</td>
				</tr>
				<?php if ( filehost_dooplay_active() ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Dead players', 'filehost-video' ); ?></th>
					<td><label><input type="checkbox" name="filehost_settings[dead_link_remove]" value="1" <?php checked( filehost_option( 'dead_link_remove' ), 1 ); ?>> <?php esc_html_e( 'Remove FileHost players whose video is gone', 'filehost-video' ); ?></label></td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><label for="filehost_base_url"><?php esc_html_e( 'Site address', 'filehost-video' ); ?></label></th>
					<td><input type="url" id="filehost_base_url" name="filehost_settings[base_url]" value="<?php echo esc_attr( filehost_base_url() ); ?>" class="regular-text"></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/* ---- Dashboard widget: views and earnings ---- */

add_action(
	'wp_dashboard_setup',
	static function () {
		if ( current_user_can( 'manage_options' ) && filehost_option( 'api_key' ) !== '' ) {
			wp_add_dashboard_widget( 'filehost_stats', __( 'FileHost.net', 'filehost-video' ), 'filehost_dashboard_widget' );
		}
	}
);

function filehost_dashboard_widget() {
	$data = get_transient( 'filehost_stats' );

	if ( ! is_array( $data ) ) {
		$api   = FileHost_API::instance();
		$stats = $api->account_stats( 7 );
		$info  = $api->account_info();
		$data  = array(
			'error'   => is_wp_error( $stats ) ? $stats->get_error_message() : ( is_wp_error( $info ) ? $info->get_error_message() : '' ),
			'days'    => is_array( $stats ) ? $stats : array(),
			'balance' => is_array( $info ) && isset( $info['balance'] ) ? (float) $info['balance'] : 0.0,
		);
		set_transient( 'filehost_stats', $data, 15 * MINUTE_IN_SECONDS );
	}

	if ( $data['error'] !== '' ) {
		echo '<p>' . esc_html( $data['error'] ) . '</p>';

		return;
	}

	$views  = 0;
	$earned = 0.0;
	$today  = array(
		'views'        => 0,
		'profit_total' => 0,
	);

	foreach ( $data['days'] as $day ) {
		$views  += (int) $day['views'];
		$earned += (float) $day['profit_total'];
		$today   = $day;
	}

	$cells = array(
		array( __( 'Today', 'filehost-video' ), number_format_i18n( (int) $today['views'] ), '$' . number_format_i18n( (float) $today['profit_total'], 2 ) ),
		array( __( '7 days', 'filehost-video' ), number_format_i18n( $views ), '$' . number_format_i18n( $earned, 2 ) ),
	);
	echo '<table class="widefat striped filehost-stats"><thead><tr><th></th><th>' . esc_html__( 'Views', 'filehost-video' ) . '</th><th>' . esc_html__( 'Earned', 'filehost-video' ) . '</th></tr></thead><tbody>';

	foreach ( $cells as $row ) {
		echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td><td>' . esc_html( $row[2] ) . '</td></tr>';
	}

	echo '</tbody></table><p>' . esc_html__( 'Balance', 'filehost-video' ) . ': <strong>$' . esc_html( number_format_i18n( $data['balance'], 2 ) ) . '</strong> &middot; <a href="' . esc_url( filehost_base_url() . '/dashboard' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open FileHost.net', 'filehost-video' ) . '</a></p>';
}
