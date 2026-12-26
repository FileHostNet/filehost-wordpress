<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Player address of a video code (never a file address). */
function filehost_embed_url( $code ) {
	return filehost_base_url() . '/e/' . rawurlencode( (string) $code );
}

function filehost_watch_url( $code ) {
	return filehost_base_url() . '/v/' . rawurlencode( (string) $code );
}

/** The video code in a FileHost.net /v/, /e/ or /d/ link, or ''. */
function filehost_code_from_url( $url ) {
	$host    = wp_parse_url( filehost_base_url(), PHP_URL_HOST );
	$pattern = '#^https?://(?:www\.)?(?:filehost\.net' . ( $host ? '|' . preg_quote( (string) $host, '#' ) : '' ) . ')(?::\d+)?/(?:[a-z]{2}/)?(?:v|e|d)/([A-Za-z0-9_-]{4,64})#i';

	return preg_match( $pattern, trim( (string) $url ), $m ) ? $m[1] : '';
}

/** The capability a screen asks for: the role chosen in the settings, else the one it always needed. */
function filehost_capability( $capability ) {
	$lowest = (string) filehost_option( 'min_role' );

	return $lowest !== '' ? $lowest : $capability;
}

/** Whether the user has the capability and, when the settings name one, the lowest role. */
function filehost_user_can( $capability ) {
	return current_user_can( $capability ) && current_user_can( filehost_capability( $capability ) );
}

/** The reason an import failed or is no video, '' while there is none. */
function filehost_remote_problem( array $row ) {
	$status = isset( $row['status'] ) ? (string) $row['status'] : '';

	if ( $status === 'finished' && isset( $row['final_type'] ) && $row['final_type'] === 'file' ) {
		return __( 'This is a file, not a video.', 'filehost-video' );
	}

	if ( $status !== 'error' ) {
		return '';
	}

	return ! empty( $row['error'] ) ? (string) $row['error'] : __( 'FileHost.net could not import the file.', 'filehost-video' );
}

/**
 * The folders with their subfolders as array( 'fld_id', 'name' ) rows, names as "Parent / Child". The API
 * gives one level per call, so at most 10 folders are opened and the answer is kept for 15 minutes.
 *
 * @return array|WP_Error
 */
function filehost_folder_tree() {
	$cached = get_transient( 'filehost_folders' );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$queue = array( array( '', '' ) );
	$out   = array();

	for ( $calls = 0; $queue && $calls < 10; $calls++ ) {
		list( $id, $prefix ) = array_shift( $queue );
		$list                = FileHost_API::instance()->folders( $id );

		if ( is_wp_error( $list ) ) {
			// Part of the tree is shown but not kept.
			return $calls === 0 ? $list : $out;
		}

		foreach ( (array) ( isset( $list['folders'] ) ? $list['folders'] : array() ) as $folder ) {
			$name    = $prefix . $folder['name'];
			$out[]   = array(
				'fld_id' => (string) $folder['fld_id'],
				'name'   => $name,
			);
			$queue[] = array( (string) $folder['fld_id'], $name . ' / ' );
		}
	}

	usort(
		$out,
		static function ( $a, $b ) {
			return strnatcasecmp( $a['name'], $b['name'] );
		}
	);
	set_transient( 'filehost_folders', $out, 15 * MINUTE_IN_SECONDS );

	return $out;
}
