<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'filehost_settings' );
delete_transient( 'filehost_stats' );
wp_clear_scheduled_hook( 'filehost_sync' );
// Post meta is kept: posts keep their players, and attachments keep their FileHost codes.
