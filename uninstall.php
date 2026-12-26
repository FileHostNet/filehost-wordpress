<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Options, transients and the cron event of the current site. */
function filehost_uninstall_site() {
	$options = (array) get_option( 'filehost_settings', array() );

	if ( ! empty( $options['api_key'] ) ) {
		delete_transient( 'filehost_wait_' . md5( (string) $options['api_key'] ) );
	}

	delete_option( 'filehost_settings' );
	delete_transient( 'filehost_stats' );
	delete_transient( 'filehost_folders' );
	wp_clear_scheduled_hook( 'filehost_sync' );
	// Post meta is kept: posts keep their players, and attachments keep their FileHost codes.
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $filehost_site ) {
		switch_to_blog( $filehost_site );
		filehost_uninstall_site();
		restore_current_blog();
	}
} else {
	filehost_uninstall_site();
}
