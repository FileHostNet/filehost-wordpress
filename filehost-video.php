<?php
/**
 * Plugin Name:       FileHost Video
 * Plugin URI:        https://filehost.net/integrations
 * Description:       Host your videos on FileHost.net and embed them anywhere: uploads from wp-admin, a video block, a media picker, link embeds, Media Library offload and DooPlay / Psyplay players.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            FileHost.net
 * Author URI:        https://filehost.net
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       filehost-video
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FILEHOST_VERSION', '1.0.2' );
define( 'FILEHOST_FILE', __FILE__ );
define( 'FILEHOST_DIR', plugin_dir_path( __FILE__ ) );
define( 'FILEHOST_URL', plugin_dir_url( __FILE__ ) );

require_once FILEHOST_DIR . 'includes/helpers.php';
require_once FILEHOST_DIR . 'includes/class-filehost-api.php';
require_once FILEHOST_DIR . 'includes/settings.php';
require_once FILEHOST_DIR . 'includes/embed.php';
require_once FILEHOST_DIR . 'includes/ajax.php';
require_once FILEHOST_DIR . 'includes/admin.php';
require_once FILEHOST_DIR . 'includes/offload.php';
require_once FILEHOST_DIR . 'includes/cron.php';
require_once FILEHOST_DIR . 'includes/dooplay.php';

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'filehost-video', false, dirname( plugin_basename( FILEHOST_FILE ) ) . '/languages' );
	}
);

register_activation_hook( __FILE__, 'filehost_activate' );
register_deactivation_hook( __FILE__, 'filehost_deactivate' );

function filehost_activate() {
	if ( ! wp_next_scheduled( 'filehost_sync' ) ) {
		wp_schedule_event( time() + 60, 'filehost_five_minutes', 'filehost_sync' );
	}
}

function filehost_deactivate() {
	wp_clear_scheduled_hook( 'filehost_sync' );
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=filehost' ) ) . '">' . esc_html__( 'Settings', 'filehost-video' ) . '</a>' );

		return $links;
	}
);
