<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Checks the nonce and capability of an AJAX call, answers an error otherwise. */
function filehost_ajax_guard( $capability ) {
	if ( ! check_ajax_referer( 'filehost', 'nonce', false ) || ! filehost_user_can( $capability ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'filehost-video' ) ), 403 );
	}
}

function filehost_ajax_result( $result ) {
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		wp_send_json_error(
			array(
				'message'     => $result->get_error_message(),
				'retry_after' => isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 0,
			),
			200
		);
	}

	wp_send_json_success( $result );
}

/* A browser upload token: the browser uploads straight to FileHost.net, the key stays here. */
add_action(
	'wp_ajax_filehost_token',
	static function () {
		filehost_ajax_guard( 'upload_files' );
		filehost_ajax_result( FileHost_API::instance()->upload_token( (string) filehost_option( 'folder' ), 6 * HOUR_IN_SECONDS ) );
	}
);

add_action(
	'wp_ajax_filehost_list',
	static function () {
		filehost_ajax_guard( 'edit_posts' );
		$api    = FileHost_API::instance();
		$folder = isset( $_GET['folder'] ) ? sanitize_text_field( wp_unslash( $_GET['folder'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$page   = isset( $_GET['page'] ) ? max( 1, (int) $_GET['page'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$files  = $search !== '' ? $api->search( $search, $page, 24 ) : $api->files( $folder, $page, 24 );

		if ( is_wp_error( $files ) ) {
			filehost_ajax_result( $files );
		}

		$folders = array();

		if ( $search === '' && $page === 1 ) {
			$tree    = filehost_folder_tree();
			$folders = is_wp_error( $tree ) ? array() : $tree;
		}

		$rows    = (array) ( isset( $files['files'] ) ? $files['files'] : array() );
		$waiting = array();

		foreach ( $rows as $file ) {
			if ( (string) $file['canplay'] !== '1' ) {
				$waiting[] = (string) $file['file_code'];
			}
		}

		// The list does not tell a failed video from one still processing: one check for the whole page does.
		$states = $waiting ? $api->check( $waiting ) : array();
		$states = is_wp_error( $states ) ? array() : $states;
		$out    = array();

		foreach ( $rows as $file ) {
			$out[] = array(
				'file_code' => (string) $file['file_code'],
				'title'     => (string) $file['title'],
				'thumbnail' => (string) $file['thumbnail'],
				'length'    => (int) $file['length'],
				'canplay'   => (string) $file['canplay'] === '1',
				'failed'    => isset( $states[ (string) $file['file_code'] ] ) && $states[ (string) $file['file_code'] ] === 'Error',
				'private'   => isset( $file['public'] ) && (string) $file['public'] === '0',
			);
		}

		wp_send_json_success(
			array(
				'files'       => $out,
				'folders'     => $folders,
				'total_pages' => (int) ( isset( $files['total_pages'] ) ? $files['total_pages'] : 1 ),
			)
		);
	}
);

add_action(
	'wp_ajax_filehost_remote',
	static function () {
		filehost_ajax_guard( 'upload_files' );
		$url   = isset( $_POST['url'] ) ? esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()

		if ( $url === '' ) {
			wp_send_json_error( array( 'message' => __( 'Enter a link.', 'filehost-video' ) ) );
		}

		filehost_ajax_result( FileHost_API::instance()->remote_upload( $url, (string) filehost_option( 'folder' ), $title ) );
	}
);

/* The imports the picker waits for, all from one API call. */
add_action(
	'wp_ajax_filehost_remote_list',
	static function () {
		filehost_ajax_guard( 'edit_posts' );
		$codes = isset( $_GET['codes'] ) ? explode( ',', sanitize_text_field( wp_unslash( $_GET['codes'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$list  = FileHost_API::instance()->remote_status( $codes );

		if ( is_wp_error( $list ) ) {
			filehost_ajax_result( $list );
		}

		$rows = array();

		foreach ( $codes as $code ) {
			if ( ! isset( $list[ $code ] ) ) {
				$rows[ $code ] = array( 'problem' => __( 'The import is no longer in your transfer list.', 'filehost-video' ) );
				continue;
			}

			$rows[ $code ] = array(
				'status'  => isset( $list[ $code ]['status'] ) ? (string) $list[ $code ]['status'] : '',
				'code'    => isset( $list[ $code ]['final_file_code'] ) ? (string) $list[ $code ]['final_file_code'] : '',
				'problem' => filehost_remote_problem( $list[ $code ] ),
			);
		}

		wp_send_json_success( array( 'rows' => (object) $rows ) );
	}
);

add_action(
	'wp_ajax_filehost_info',
	static function () {
		filehost_ajax_guard( 'edit_posts' );
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$info = FileHost_API::instance()->info( array( $code ) );
		filehost_ajax_result( is_wp_error( $info ) ? $info : ( isset( $info[0] ) ? $info[0] : array() ) );
	}
);
