<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Tools > FileHost offload: Media Library videos go to FileHost.net by remote upload (FileHost.net
 * fetches the file from this site), then posts can use the FileHost player instead. Local files are
 * only deleted on request.
 *   _filehost_remote  remote upload code (ru...)
 *   _filehost_status  queued | working | ready | error
 *   _filehost_code    video code once imported
 *   _filehost_error   last error
 */

add_action(
	'admin_menu',
	static function () {
		add_management_page( __( 'FileHost offload', 'filehost-video' ), __( 'FileHost offload', 'filehost-video' ), filehost_capability( 'upload_files' ), 'filehost-offload', 'filehost_offload_page' );
	}
);

/** True for an address FileHost.net cannot fetch (this computer, a private network). */
function filehost_url_is_private( $url ) {
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );

	if ( $host === '' || $host === 'localhost' || preg_match( '/\.(?:local|localhost|test|internal)$/i', $host ) ) {
		return true;
	}

	$ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );

	return filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false;
}

function filehost_offload_page() {
	$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification -- read-only screen filter, no state change
	$query = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'video',
			'posts_per_page' => 50,
			'paged'          => $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	$nonce = wp_create_nonce( 'filehost' );
	wp_enqueue_script( 'filehost-offload', FILEHOST_URL . 'assets/offload.js', array(), FILEHOST_VERSION, true );
	?>
	<div class="wrap filehost-wrap" id="filehost-offload" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'FileHost offload', 'filehost-video' ); ?></h1>
		<button type="button" class="page-title-action" data-filehost-send><?php esc_html_e( 'Send selected', 'filehost-video' ); ?></button>
		<button type="button" class="page-title-action" data-filehost-refresh><?php esc_html_e( 'Refresh', 'filehost-video' ); ?></button>
		<hr class="wp-header-end">
		<?php if ( filehost_option( 'api_key' ) === '' ) : ?>
			<div class="notice notice-warning"><p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=filehost' ) ); ?>"><?php esc_html_e( 'Add your API key first.', 'filehost-video' ); ?></a></p></div>
		<?php endif; ?>
		<table class="wp-list-table widefat fixed striped filehost-table">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column"><input type="checkbox" data-filehost-all></td>
					<th><?php esc_html_e( 'Video', 'filehost-video' ); ?></th>
					<th style="width:110px"><?php esc_html_e( 'Size', 'filehost-video' ); ?></th>
					<th style="width:140px"><?php esc_html_e( 'Status', 'filehost-video' ); ?></th>
					<th style="width:260px"></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $query->have_posts() ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No videos in the Media Library.', 'filehost-video' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $query->posts as $post ) : ?>
				<?php echo filehost_offload_row_html( $post ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pagination = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $paged,
				'total'   => max( 1, (int) $query->max_num_pages ),
			)
		);
		echo wp_kses_post( is_string( $pagination ) ? $pagination : '' );
		?>
	</div>
	<?php
}

function filehost_offload_row_html( $post ) {
	$id      = (int) $post->ID;
	$status  = (string) get_post_meta( $id, '_filehost_status', true );
	$code    = (string) get_post_meta( $id, '_filehost_code', true );
	$error   = (string) get_post_meta( $id, '_filehost_error', true );
	$file    = get_attached_file( $id );
	$size    = $file && file_exists( $file ) ? size_format( (int) filesize( $file ) ) : '';
	$labels  = array(
		'queued'  => __( 'Queued', 'filehost-video' ),
		'working' => __( 'Importing', 'filehost-video' ),
		'ready'   => __( 'On FileHost', 'filehost-video' ),
		'error'   => __( 'Failed', 'filehost-video' ),
	);
	$badge   = $status !== ''
		? '<span class="filehost-badge' . ( $status === 'ready' ? ' is-ok' : ( $status === 'error' ? ' is-dead' : '' ) ) . '"' . ( $error !== '' ? ' title="' . esc_attr( $error ) . '"' : '' ) . '>' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>'
		: '';
	$actions = '';

	if ( $code !== '' ) {
		$replaced = (int) get_post_meta( $id, '_filehost_replaced', true );
		$actions .= '<a class="button button-small" href="' . esc_url( filehost_watch_url( $code ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'filehost-video' ) . '</a> ';
		$actions .= '<button type="button" class="button button-small" data-filehost-replace data-id="' . $id . '">' . esc_html( $replaced ? sprintf( /* translators: %d: number of posts */ __( 'Replaced in %d', 'filehost-video' ), $replaced ) : __( 'Replace in posts', 'filehost-video' ) ) . '</button> ';

		if ( $file && file_exists( $file ) ) {
			$actions .= '<button type="button" class="button button-small button-link-delete" data-filehost-delete data-id="' . $id . '" data-confirm="' . esc_attr__( 'Delete the local file and its Media Library entry? This cannot be undone.', 'filehost-video' ) . '">' . esc_html__( 'Delete local file', 'filehost-video' ) . '</button>';
		}
	}

	return '<tr data-id="' . $id . '"' . ( in_array( $status, array( 'queued', 'working' ), true ) ? ' data-pending' : '' ) . '>'
		. '<th scope="row" class="check-column">' . ( $code === '' ? '<input type="checkbox" value="' . $id . '">' : '' ) . '</th>'
		. '<td><strong>' . esc_html( get_the_title( $id ) ? get_the_title( $id ) : basename( (string) $file ) ) . '</strong></td>'
		. '<td>' . esc_html( $size ) . '</td><td>' . $badge . '</td><td>' . $actions . '</td></tr>';
}

function filehost_offload_attachment_from_request() {
	filehost_ajax_guard( 'upload_files' );
	$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
	$post = $id > 0 ? get_post( $id ) : null;

	if ( ! $post || $post->post_type !== 'attachment' || strpos( (string) $post->post_mime_type, 'video/' ) !== 0 || ! current_user_can( 'edit_post', $id ) ) {
		wp_send_json_error( array( 'message' => __( 'Video not found.', 'filehost-video' ) ) );
	}

	return $post;
}

add_action(
	'wp_ajax_filehost_offload_start',
	static function () {
		$post = filehost_offload_attachment_from_request();
		$url  = (string) wp_get_attachment_url( $post->ID );

		if ( filehost_url_is_private( $url ) ) {
			update_post_meta( $post->ID, '_filehost_status', 'error' );
			update_post_meta( $post->ID, '_filehost_error', __( 'This site is not reachable from the internet, so FileHost.net cannot fetch the file. Upload it from Media > FileHost instead.', 'filehost-video' ) );
			wp_send_json_success( array( 'row' => filehost_offload_row_html( $post ) ) );
		}

		$result = FileHost_API::instance()->remote_upload( $url, (string) filehost_option( 'folder' ), get_the_title( $post->ID ) );
		$data   = is_wp_error( $result ) ? $result->get_error_data() : null;

		// The hourly limit: nothing is wrong with this video, so it stays as it is and the sending stops.
		if ( isset( $data['status'] ) && (int) $data['status'] === 429 ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'stop'    => true,
				)
			);
		}

		if ( is_wp_error( $result ) || empty( $result['filecode'] ) ) {
			update_post_meta( $post->ID, '_filehost_status', 'error' );
			update_post_meta( $post->ID, '_filehost_error', is_wp_error( $result ) ? $result->get_error_message() : __( 'Request failed.', 'filehost-video' ) );
		} else {
			update_post_meta( $post->ID, '_filehost_remote', sanitize_text_field( $result['filecode'] ) );
			update_post_meta( $post->ID, '_filehost_status', 'queued' );
			delete_post_meta( $post->ID, '_filehost_error' );
		}

		wp_send_json_success( array( 'row' => filehost_offload_row_html( $post ) ) );
	}
);

/** Updates the imports of attachments from their transfers, one API call for all of them. */
function filehost_offload_refresh( array $ids ) {
	$remotes = array();

	foreach ( $ids as $id ) {
		$remote = (string) get_post_meta( (int) $id, '_filehost_remote', true );

		if ( $remote !== '' && get_post_meta( (int) $id, '_filehost_code', true ) === '' ) {
			$remotes[ (int) $id ] = $remote;
		}
	}

	if ( ! $remotes ) {
		return;
	}

	$list = FileHost_API::instance()->remote_status( array_values( $remotes ) );

	if ( is_wp_error( $list ) ) {
		return;
	}

	foreach ( $remotes as $id => $remote ) {
		$row     = isset( $list[ $remote ] ) ? $list[ $remote ] : array();
		$problem = $row ? filehost_remote_problem( $row ) : __( 'The import is no longer in your transfer list.', 'filehost-video' );

		if ( $problem !== '' ) {
			update_post_meta( $id, '_filehost_status', 'error' );
			update_post_meta( $id, '_filehost_error', wp_slash( $problem ) );
		} elseif ( $row['status'] === 'finished' && ! empty( $row['final_file_code'] ) ) {
			update_post_meta( $id, '_filehost_code', sanitize_text_field( $row['final_file_code'] ) );
			update_post_meta( $id, '_filehost_status', 'ready' );
		} else {
			update_post_meta( $id, '_filehost_status', $row['status'] === 'working' ? 'working' : 'queued' );
		}
	}
}

add_action(
	'wp_ajax_filehost_offload_refresh',
	static function () {
		filehost_ajax_guard( 'upload_files' );
		$ids   = isset( $_POST['id'] ) ? array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['id'] ) ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$posts = array();

		foreach ( array_slice( $ids, 0, 50 ) as $id ) {
			$post = get_post( $id );

			if ( $post && $post->post_type === 'attachment' && current_user_can( 'edit_post', $id ) ) {
				$posts[ $id ] = $post;
			}
		}

		filehost_offload_refresh( array_keys( $posts ) );
		wp_send_json_success( array( 'rows' => (object) array_map( 'filehost_offload_row_html', $posts ) ) );
	}
);

/**
 * Replaces the attachment's video blocks and [video] shortcodes in posts by the FileHost player, in the posts
 * the user may edit. Returns array( changed, skipped ): posts changed, and posts of others left as they are.
 */
function filehost_offload_replace_in_posts( $id, $code ) {
	global $wpdb;

	$url       = (string) wp_get_attachment_url( $id );
	$path      = (string) wp_parse_url( $url, PHP_URL_PATH );
	$like      = '%' . $wpdb->esc_like( $path !== '' ? $path : $url ) . '%';
	$like_id   = '%' . $wpdb->esc_like( '"id":' . $id ) . '%';
	$posts     = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit') AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 500",
			$like,
			$like_id
		)
	);
	$block     = '<!-- wp:filehost/video {"code":"' . esc_attr( $code ) . '"} /-->';
	$shortcode = '[filehost code="' . esc_attr( $code ) . '"]';
	$quoted    = preg_quote( $path !== '' ? $path : $url, '#' );
	$changed   = 0;
	$skipped   = 0;

	foreach ( $posts as $row_post_id ) {
		$content = (string) get_post_field( 'post_content', $row_post_id, 'raw' );
		$new     = preg_replace( '#<!-- wp:video \{[^}]*"id":' . (int) $id . '\b[^}]*\} -->.*?<!-- /wp:video -->#s', $block, $content );
		$new     = preg_replace( '#<!-- wp:video[^>]*-->(?:(?!<!-- /wp:video -->).)*?' . $quoted . '.*?<!-- /wp:video -->#s', $block, (string) $new );
		$new     = preg_replace( '#\[video\b[^\]]*' . $quoted . '[^\]]*\](?:\s*\[/video\])?#', $shortcode, (string) $new );

		if ( ! is_string( $new ) || $new === $content ) {
			continue;
		}

		if ( ! current_user_can( 'edit_post', (int) $row_post_id ) ) {
			++$skipped;
			continue;
		}

		// wp_update_post() takes slashed text: without wp_slash() every backslash of the post is lost.
		$saved = wp_update_post(
			array(
				'ID'           => (int) $row_post_id,
				'post_content' => wp_slash( $new ),
			),
			true
		);

		if ( is_wp_error( $saved ) ) {
			++$skipped;
		} else {
			++$changed;
		}
	}

	return array( $changed, $skipped );
}

/** Number of posts that still use the attachment's file: in the text, in a video playlist, or in the data of page builders and themes. */
function filehost_offload_references( $id ) {
	global $wpdb;

	$path = (string) wp_parse_url( (string) wp_get_attachment_url( $id ), PHP_URL_PATH );

	if ( $path === '' ) {
		return 0;
	}

	$like    = '%' . $wpdb->esc_like( $path ) . '%';
	$escaped = '%' . $wpdb->esc_like( str_replace( '/', '\\/', $path ) ) . '%'; // As JSON writes it.
	$ids     = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE ID <> %d AND post_status NOT IN ('trash', 'auto-draft', 'inherit') AND (post_content LIKE %s OR post_content LIKE %s)
			UNION SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE p.ID <> %d AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)",
			$id,
			$like,
			$escaped,
			$id,
			$like,
			$escaped
		)
	);
	$lists   = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit') AND post_content LIKE '%[playlist%'" );

	foreach ( (array) $lists as $row ) {
		if ( preg_match( '#\[playlist\b[^\]]*\bids=["\']?[\d,\s]*\b' . (int) $id . '\b#', (string) $row->post_content ) ) {
			$ids[] = $row->ID;
		}
	}

	return count( array_unique( array_map( 'intval', (array) $ids ) ) );
}

add_action(
	'wp_ajax_filehost_offload_replace',
	static function () {
		$post = filehost_offload_attachment_from_request();
		$code = (string) get_post_meta( $post->ID, '_filehost_code', true );

		if ( $code === '' ) {
			wp_send_json_error( array( 'message' => __( 'The video is not on FileHost.net yet.', 'filehost-video' ) ) );
		}

		list( $count, $skipped ) = filehost_offload_replace_in_posts( $post->ID, $code );
		update_post_meta( $post->ID, '_filehost_replaced', (int) get_post_meta( $post->ID, '_filehost_replaced', true ) + $count );
		wp_send_json_success(
			array(
				'row'     => filehost_offload_row_html( $post ),
				'changed' => $count,
				/* translators: %d: number of posts */
				'message' => $skipped > 0 ? sprintf( _n( '%d post was not changed: you are not allowed to edit it.', '%d posts were not changed: you are not allowed to edit them.', $skipped, 'filehost-video' ), $skipped ) : '',
			)
		);
	}
);

add_action(
	'wp_ajax_filehost_offload_delete',
	static function () {
		$post = filehost_offload_attachment_from_request();

		$code = (string) get_post_meta( $post->ID, '_filehost_code', true );

		if ( $code === '' || ! current_user_can( 'delete_post', $post->ID ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'filehost-video' ) ) );
		}

		// The local file may be the only copy that plays: it goes once FileHost.net plays the video and nothing here uses the file.
		$status = FileHost_API::instance()->check( array( $code ) );

		if ( is_wp_error( $status ) ) {
			wp_send_json_error( array( 'message' => $status->get_error_message() ) );
		}

		if ( ! isset( $status[ $code ] ) || strcasecmp( $status[ $code ], 'Active' ) !== 0 ) {
			wp_send_json_error( array( 'message' => __( 'The video does not play on FileHost.net yet, so the local file was kept. Try again when it is ready.', 'filehost-video' ) ) );
		}

		$used = filehost_offload_references( $post->ID );

		if ( $used > 0 ) {
			/* translators: %d: number of posts */
			wp_send_json_error( array( 'message' => sprintf( _n( '%d post still uses the local file, so it was kept. Replace it there first.', '%d posts still use the local file, so it was kept. Replace it there first.', $used, 'filehost-video' ), $used ) ) );
		}

		wp_delete_attachment( $post->ID, true );
		wp_send_json_success( array( 'row' => '<tr><td colspan="5">' . esc_html__( 'Deleted.', 'filehost-video' ) . '</td></tr>' ) );
	}
);
