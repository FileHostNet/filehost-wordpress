<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Picker modal, uploader and styles for the editor and the plugin's screens. */
function filehost_enqueue_picker() {
	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;
	wp_enqueue_style( 'filehost-admin', FILEHOST_URL . 'assets/admin.css', array( 'dashicons' ), FILEHOST_VERSION );
	wp_enqueue_script( 'filehost-uploader', FILEHOST_URL . 'assets/uploader.js', array(), FILEHOST_VERSION, true );
	wp_enqueue_script( 'filehost-admin', FILEHOST_URL . 'assets/admin.js', array( 'filehost-uploader' ), FILEHOST_VERSION, true );
	wp_localize_script(
		'filehost-admin',
		'FileHostAdmin',
		array(
			'ajax'        => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'filehost' ),
			'base'        => filehost_base_url(),
			'logo'        => FILEHOST_URL . 'assets/logo.svg',
			'hasKey'      => filehost_option( 'api_key' ) !== '',
			'canUpload'   => filehost_user_can( 'upload_files' ),
			'settingsUrl' => admin_url( 'options-general.php?page=filehost' ),
			'i18n'        => array(
				'title'           => __( 'FileHost.net videos', 'filehost-video' ),
				'library'         => __( 'Library', 'filehost-video' ),
				'upload'          => __( 'Upload', 'filehost-video' ),
				'link'            => __( 'Import link', 'filehost-video' ),
				'search'          => __( 'Search', 'filehost-video' ),
				'allFolders'      => __( 'All videos', 'filehost-video' ),
				'more'            => __( 'More', 'filehost-video' ),
				'empty'           => __( 'No videos.', 'filehost-video' ),
				'choose'          => __( 'Drop videos here or click to choose', 'filehost-video' ),
				'open'            => __( 'Open FileHost.net', 'filehost-video' ),
				'importBtn'       => __( 'Import', 'filehost-video' ),
				'linkPlaceholder' => __( 'https://...', 'filehost-video' ),
				'queued'          => __( 'Queued', 'filehost-video' ),
				'working'         => __( 'Importing', 'filehost-video' ),
				'ready'           => __( 'Ready', 'filehost-video' ),
				'failed'          => __( 'Failed', 'filehost-video' ),
				'insert'          => __( 'Insert', 'filehost-video' ),
				'close'           => __( 'Close', 'filehost-video' ),
				'noKey'           => __( 'Add your API key first.', 'filehost-video' ),
				'processing'      => __( 'Processing', 'filehost-video' ),
				'private'         => __( 'Private', 'filehost-video' ),
				'folder'          => __( 'Folder', 'filehost-video' ),
				'link_label'      => __( 'Link to import', 'filehost-video' ),
				'notVideo'        => __( 'This is a file, not a video.', 'filehost-video' ),
				'requestFailed'   => __( 'Request failed.', 'filehost-video' ),
				'stillImporting'  => __( 'Still importing. It shows in the library once ready.', 'filehost-video' ),
			),
			// Texts of the uploader (assets/uploader.js).
			'upload'      => array(
				'waiting'        => __( 'Waiting', 'filehost-video' ),
				'waitingQueue'   => __( 'Waiting for the encoding queue', 'filehost-video' ),
				'finishing'      => __( 'Finishing', 'filehost-video' ),
				'noToken'        => __( 'No upload token.', 'filehost-video' ),
				'startFailed'    => __( 'The upload could not start.', 'filehost-video' ),
				'uploadFailed'   => __( 'Upload failed.', 'filehost-video' ),
				'connectionLost' => __( 'Connection lost.', 'filehost-video' ),
				'unconfirmed'    => __( 'Not confirmed yet. Check the library later.', 'filehost-video' ),
			),
		)
	);
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( in_array( $hook, array( 'post.php', 'post-new.php', 'media_page_filehost-upload' ), true ) && filehost_user_can( 'edit_posts' ) ) {
			filehost_enqueue_picker();
		}

		if ( in_array( $hook, array( 'settings_page_filehost', 'tools_page_filehost-offload', 'tools_page_filehost-players', 'index.php' ), true ) ) {
			wp_enqueue_style( 'filehost-admin', FILEHOST_URL . 'assets/admin.css', array(), FILEHOST_VERSION );
		}
	}
);

/* Classic editor: a button next to "Add Media" that inserts [filehost code="..."]. */
add_action(
	'media_buttons',
	static function ( $editor_id ) {
		if ( ! filehost_user_can( 'edit_posts' ) ) {
			return;
		}

		// The button shows wherever an editor does (term pages, widgets, forms of themes): its script goes along.
		filehost_enqueue_picker();
		printf(
			'<button type="button" class="button filehost-insert-button" data-editor="%s"><span class="dashicons dashicons-video-alt3"></span> %s</button>',
			esc_attr( $editor_id ),
			esc_html__( 'FileHost video', 'filehost-video' )
		);
	},
	20
);

/* Media > FileHost: upload or import, then copy the shortcode. */
add_action(
	'admin_menu',
	static function () {
		add_media_page( __( 'FileHost', 'filehost-video' ), __( 'FileHost', 'filehost-video' ), filehost_capability( 'upload_files' ), 'filehost-upload', 'filehost_upload_page' );
	}
);

function filehost_upload_page() {
	?>
	<div class="wrap filehost-wrap">
		<h1><?php esc_html_e( 'FileHost.net videos', 'filehost-video' ); ?></h1>
		<div id="filehost-inline-picker" class="filehost-picker-inline"></div>
	</div>
	<?php
}
