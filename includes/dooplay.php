<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * DooPlay / Psyplay: these movie themes keep a post's players in the meta "repeatable_fields", a list of
 * ['name' => label, 'select' => 'iframe'|'mp4'|'dtshcode'|..., 'idioma' => flag, 'url' => address].
 * FileHost players are 'iframe' entries with the /e/ player address. Other entries are never changed.
 * The meta key and post types can be changed with the filters filehost_player_meta_key and
 * filehost_player_post_types.
 */

function filehost_dooplay_active() {
	$themes = array( strtolower( (string) get_template() ), strtolower( (string) get_stylesheet() ) );

	return (bool) apply_filters( 'filehost_dooplay_active', (bool) array_intersect( $themes, array( 'dooplay', 'psyplay' ) ) );
}

function filehost_player_meta_key() {
	return (string) apply_filters( 'filehost_player_meta_key', 'repeatable_fields' );
}

function filehost_player_post_types() {
	return (array) apply_filters( 'filehost_player_post_types', array( 'movies', 'episodes' ) );
}

/** The players of a post (always a list). */
function filehost_players_get( $post_id ) {
	$players = get_post_meta( $post_id, filehost_player_meta_key(), true );

	return is_array( $players ) ? array_values( array_filter( $players, 'is_array' ) ) : array();
}

function filehost_players_save( $post_id, array $players ) {
	// Slashed, as update_post_meta() expects: other players' values keep their backslashes.
	update_post_meta( $post_id, filehost_player_meta_key(), wp_slash( array_values( $players ) ) );
}

/** Code of a FileHost player entry, '' for any other player. */
function filehost_player_code( array $player ) {
	return isset( $player['url'] ) ? filehost_code_from_url( (string) $player['url'] ) : '';
}

function filehost_players_add( $post_id, $code, $label = '', $language = '' ) {
	$players = filehost_players_get( $post_id );

	foreach ( $players as $player ) {
		if ( filehost_player_code( $player ) === $code ) {
			return false;
		}
	}

	$players[] = array(
		'name'   => $label !== '' ? $label : 'FileHost',
		'select' => 'iframe',
		'idioma' => $language,
		'url'    => filehost_embed_url( $code ),
	);
	filehost_players_save( $post_id, $players );
	delete_post_meta( $post_id, '_filehost_dead' );

	return true;
}

function filehost_players_remove( $post_id, array $codes ) {
	$players = filehost_players_get( $post_id );
	$kept    = array_filter(
		$players,
		static function ( $player ) use ( $codes ) {
			$code = filehost_player_code( $player );

			return $code === '' || ! in_array( $code, $codes, true );
		}
	);

	if ( count( $kept ) !== count( $players ) ) {
		filehost_players_save( $post_id, $kept );
	}

	return count( $players ) - count( $kept );
}

/**
 * Remembers a change made with the FileHost box while the edit screen is open. The theme's own player table on
 * that screen still shows the players from before, and Update would write them back.
 */
function filehost_players_remember( $post_id, $code, $label, $added ) {
	$changes          = (array) get_post_meta( $post_id, '_filehost_changes', true );
	$changes          = array_filter( $changes, 'is_array' );
	$changes[ $code ] = array(
		'label' => $label,
		'added' => (bool) $added,
		'time'  => time(),
	);
	update_post_meta( $post_id, '_filehost_changes', wp_slash( $changes ) );
}

/** After the theme saved its table: makes the changes again that are newer than the edit screen ($opened, a time). */
function filehost_players_reapply( $post_id, $opened ) {
	foreach ( (array) get_post_meta( $post_id, '_filehost_changes', true ) as $code => $change ) {
		if ( ! is_array( $change ) || (int) $change['time'] < (int) $opened ) {
			continue;
		}

		if ( $change['added'] ) {
			filehost_players_add( $post_id, (string) $code, (string) $change['label'] );
		} else {
			filehost_players_remove( $post_id, array( (string) $code ) );
		}
	}

	delete_post_meta( $post_id, '_filehost_changes' );
}

if ( ! filehost_dooplay_active() ) {
	return;
}

/* ---- Meta box on movies and episodes ---- */

add_action(
	'add_meta_boxes',
	static function () {
		foreach ( filehost_player_post_types() as $type ) {
			add_meta_box( 'filehost-players', __( 'FileHost players', 'filehost-video' ), 'filehost_dooplay_meta_box', $type, 'side', 'high' );
		}
	}
);

function filehost_dooplay_meta_box( $post ) {
	$dead = (array) get_post_meta( $post->ID, '_filehost_dead', true );
	echo '<div class="filehost-dp" data-post="' . (int) $post->ID . '" data-nonce="' . esc_attr( wp_create_nonce( 'filehost' ) ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
	wp_nonce_field( 'filehost_dp_save', 'filehost_dp_nonce', false );
	echo '<input type="hidden" name="filehost_dp_opened" value="' . esc_attr( (string) time() ) . '">';
	echo '<ul class="filehost-dp-list">';

	foreach ( filehost_players_get( $post->ID ) as $player ) {
		$code = filehost_player_code( $player );

		if ( $code === '' ) {
			continue;
		}

		$is_dead = in_array( $code, $dead, true );
		printf(
			'<li><a href="%s" target="_blank" rel="noopener">%s</a> %s <button type="button" class="button-link button-link-delete" data-filehost-dp-remove="%s">%s</button></li>',
			esc_url( filehost_watch_url( $code ) ),
			esc_html( isset( $player['name'] ) && $player['name'] !== '' ? $player['name'] : $code ),
			$is_dead ? '<span class="filehost-badge is-dead">' . esc_html__( 'Gone', 'filehost-video' ) . '</span>' : '',
			esc_attr( $code ),
			esc_html__( 'Remove', 'filehost-video' )
		);
	}

	echo '</ul>';
	echo '<p><input type="text" class="widefat filehost-dp-label" placeholder="' . esc_attr__( 'Player name', 'filehost-video' ) . '" value="FileHost"></p>';
	echo '<p><button type="button" class="button button-primary" data-filehost-dp-add>' . esc_html__( 'Add FileHost player', 'filehost-video' ) . '</button></p>';
	echo '</div>';
	?>
	<script>
	(function () {
		var box = document.querySelector('.filehost-dp');
		if (!box) { return; }
		function call(action, params) {
			var body = new URLSearchParams(Object.assign({ action: action, nonce: box.getAttribute('data-nonce'), post: box.getAttribute('data-post') }, params));
			return fetch(box.getAttribute('data-ajax'), { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
		}
		function done(json) {
			if (json && json.success) { box.querySelector('.filehost-dp-list').innerHTML = json.data.list; }
			else if (json && json.data && json.data.message) { window.alert(json.data.message); }
		}
		box.addEventListener('click', function (e) {
			if (e.target.matches('[data-filehost-dp-add]') && window.FileHostPicker) {
				window.FileHostPicker.open(function (video) {
					call('filehost_dp_add', { code: video.file_code, label: box.querySelector('.filehost-dp-label').value }).then(done);
				});
			}
			var remove = e.target.getAttribute('data-filehost-dp-remove');
			if (remove) { call('filehost_dp_remove', { code: remove }).then(done); }
		});
	}());
	</script>
	<?php
}

function filehost_dooplay_list_html( $post_id ) {
	ob_start();
	$post = get_post( $post_id );
	filehost_dooplay_meta_box( $post );
	$html = (string) ob_get_clean();

	return preg_match( '#<ul class="filehost-dp-list">(.*?)</ul>#s', $html, $m ) ? $m[1] : '';
}

function filehost_dooplay_post_from_request() {
	filehost_ajax_guard( 'edit_posts' );
	$post_id = isset( $_POST['post'] ) ? (int) $_POST['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()

	if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) || ! in_array( get_post_type( $post_id ), filehost_player_post_types(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'filehost-video' ) ) );
	}

	return $post_id;
}

add_action(
	'wp_ajax_filehost_dp_add',
	static function () {
		$post_id = filehost_dooplay_post_from_request();
		$code    = isset( $_POST['code'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		$label   = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()

		if ( $code === '' ) {
			wp_send_json_error( array( 'message' => __( 'Choose a video.', 'filehost-video' ) ) );
		}

		filehost_players_add( $post_id, $code, $label );
		filehost_players_remember( $post_id, $code, $label, true );
		wp_send_json_success( array( 'list' => filehost_dooplay_list_html( $post_id ) ) );
	}
);

add_action(
	'wp_ajax_filehost_dp_remove',
	static function () {
		$post_id = filehost_dooplay_post_from_request();
		$code    = isset( $_POST['code'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in filehost_ajax_guard()
		filehost_players_remove( $post_id, array( $code ) );
		filehost_players_remember( $post_id, $code, '', false );
		wp_send_json_success( array( 'list' => filehost_dooplay_list_html( $post_id ) ) );
	}
);

add_action(
	'save_post',
	static function ( $post_id ) {
		$nonce  = isset( $_POST['filehost_dp_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['filehost_dp_nonce'] ) ) : '';
		$opened = isset( $_POST['filehost_dp_opened'] ) ? (int) $_POST['filehost_dp_opened'] : 0;

		if ( $opened <= 0 || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! wp_verify_nonce( $nonce, 'filehost_dp_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		filehost_players_reapply( (int) $post_id, $opened );
	},
	999
);

/* ---- Admin column ---- */

foreach ( filehost_player_post_types() as $filehost_type ) {
	add_filter(
		'manage_' . $filehost_type . '_posts_columns',
		static function ( $columns ) {
			$columns['filehost'] = __( 'FileHost', 'filehost-video' );

			return $columns;
		}
	);
	add_action(
		'manage_' . $filehost_type . '_posts_custom_column',
		static function ( $column, $post_id ) {
			if ( $column !== 'filehost' ) {
				return;
			}

			$codes = array_filter( array_map( 'filehost_player_code', filehost_players_get( $post_id ) ) );

			if ( ! $codes ) {
				echo '&ndash;';

				return;
			}

			$dead       = (array) get_post_meta( $post_id, '_filehost_dead', true );
			$dead_count = count( array_intersect( $codes, $dead ) );
			echo $dead_count > 0
			? '<span class="filehost-badge is-dead">' . esc_html( sprintf( /* translators: %d: number of gone videos */ _n( '%d gone', '%d gone', $dead_count, 'filehost-video' ), $dead_count ) ) . '</span>'
			: '<span class="filehost-badge is-ok">' . esc_html( (string) count( $codes ) ) . '</span>';
		},
		10,
		2
	);
}

/* ---- Dead player check (cron, a batch at a time) ---- */

/**
 * Checks the FileHost players of up to $limit posts, oldest check first. A video the account no longer
 * has, or that failed, is recorded in _filehost_dead; with the setting on, its player is removed.
 */
function filehost_dooplay_check_batch( $limit = 100 ) {
	global $wpdb;

	$key   = filehost_player_meta_key();
	$types = filehost_player_post_types();
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds only %s placeholders, one per post type; the values are passed to prepare().
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
         LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = '_filehost_checked'
         WHERE p.post_type IN ($in) AND p.post_status IN ('publish', 'draft', 'future', 'private')
           AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)
         ORDER BY COALESCE(c.meta_value, 0) ASC
         LIMIT %d",
			array_merge( array( $key ), $types, array( '%/e/%', '%/v/%', (int) $limit ) )
		)
	);
	// phpcs:enable
	$by_post = array();
	$all     = array();

	foreach ( $ids as $id ) {
		$codes                = array_values( array_filter( array_map( 'filehost_player_code', filehost_players_get( (int) $id ) ) ) );
		$by_post[ (int) $id ] = $codes;
		$all                  = array_merge( $all, $codes );
	}

	if ( ! $all ) {
		return 0;
	}

	$statuses = FileHost_API::instance()->check( $all );

	if ( is_wp_error( $statuses ) ) {
		return 0;
	}

	// Videos of other accounts are not in file/check: the public oEmbed answers 404 once one is gone.
	foreach ( array_unique( array_diff( $all, array_keys( $statuses ) ) ) as $code ) {
		$response = wp_remote_get( add_query_arg( 'url', rawurlencode( filehost_watch_url( $code ) ), filehost_base_url() . '/api/oembed' ), array( 'timeout' => 10 ) );

		if ( ! is_wp_error( $response ) ) {
			$http              = (int) wp_remote_retrieve_response_code( $response );
			$statuses[ $code ] = $http === 404 ? 'Error' : ( $http === 200 ? 'Active' : 'Unknown' );
		} else {
			$statuses[ $code ] = 'Unknown';
		}
	}

	$dead_posts = 0;

	foreach ( $by_post as $id => $codes ) {
		$dead = array_values(
			array_filter(
				$codes,
				static function ( $code ) use ( $statuses ) {
					return isset( $statuses[ $code ] ) && $statuses[ $code ] === 'Error';
				}
			)
		);
		update_post_meta( $id, '_filehost_checked', time() );

		if ( ! $dead ) {
			delete_post_meta( $id, '_filehost_dead' );
			continue;
		}

		++$dead_posts;

		if ( filehost_option( 'dead_link_remove' ) ) {
			filehost_players_remove( $id, $dead );
			delete_post_meta( $id, '_filehost_dead' );
		} else {
			update_post_meta( $id, '_filehost_dead', $dead );
		}
	}

	return $dead_posts;
}

/* ---- Tools > FileHost players: title matcher and dead players ---- */

add_action(
	'admin_menu',
	static function () {
		add_management_page( __( 'FileHost players', 'filehost-video' ), __( 'FileHost players', 'filehost-video' ), 'edit_posts', 'filehost-players', 'filehost_players_page' );
	}
);

/** Title as compared by the matcher: lower case, no file extension, release tags, punctuation or year. */
function filehost_normalize_title( $title ) {
	$t = strtolower( remove_accents( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) ) );
	$t = preg_replace( '/\.(mp4|mkv|avi|mov|webm|m4v|ts|wmv|flv)$/', '', $t );
	$t = preg_replace( '/[._]+/', ' ', $t );
	$t = preg_replace( '/\b(2160p|1080p|720p|480p|360p|4k|uhd|hdr|x264|x265|h264|h265|hevc|aac|ac3|dts|bluray|blu ray|brrip|bdrip|webrip|web dl|webdl|hdrip|dvdrip|hdtv|cam|ts|proper|repack|extended|unrated|remastered|multi|dual|latino|subbed|dubbed|esp|eng)\b.*$/', '', $t );
	$t = preg_replace( '/[\(\[]?\b(19|20)\d{2}\b[\)\]]?/', '', $t );
	$t = preg_replace( '/[^a-z0-9]+/', ' ', $t );

	return trim( preg_replace( '/\s+/', ' ', $t ) );
}

/** Year in a title, 0 without one. */
function filehost_title_year( $title ) {
	return preg_match( '/\b(19\d{2}|20\d{2})\b/', (string) $title, $m ) ? (int) $m[1] : 0;
}

function filehost_players_page() {
	$tab  = isset( $_GET['tab'] ) && $_GET['tab'] === 'dead' ? 'dead' : 'match';  // phpcs:ignore WordPress.Security.NonceVerification -- read-only screen filter, no state change
	$base = admin_url( 'tools.php?page=filehost-players' );
	?>
	<div class="wrap filehost-wrap">
		<h1><?php esc_html_e( 'FileHost players', 'filehost-video' ); ?></h1>
		<nav class="nav-tab-wrapper">
			<a href="<?php echo esc_url( $base ); ?>" class="nav-tab<?php echo $tab === 'match' ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Match by title', 'filehost-video' ); ?></a>
			<a href="<?php echo esc_url( $base . '&tab=dead' ); ?>" class="nav-tab<?php echo $tab === 'dead' ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Gone videos', 'filehost-video' ); ?></a>
		</nav>
		<?php $tab === 'dead' ? filehost_players_dead_tab() : filehost_players_match_tab(); ?>
	</div>
	<?php
}

function filehost_players_match_tab() {
	if ( isset( $_POST['filehost_match'] ) && check_admin_referer( 'filehost_match' ) && current_user_can( 'edit_posts' ) ) {
		$added = 0;

		foreach ( (array) ( isset( $_POST['pair'] ) ? wp_unslash( $_POST['pair'] ) : array() ) as $pair ) {
			list($post_id, $code) = array_pad( explode( ':', (string) $pair, 2 ), 2, '' );
			$post_id              = (int) $post_id;
			$code                 = preg_replace( '/[^A-Za-z0-9_-]/', '', $code );

			if ( $post_id > 0 && $code !== '' && current_user_can( 'edit_post', $post_id ) && in_array( get_post_type( $post_id ), filehost_player_post_types(), true ) ) {
				$added += filehost_players_add( $post_id, $code, sanitize_text_field( wp_unslash( isset( $_POST['label'] ) ? $_POST['label'] : 'FileHost' ) ) ) ? 1 : 0;
			}
		}

		echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %d: number of players */ _n( '%d player added.', '%d players added.', $added, 'filehost-video' ), $added ) ) . '</p></div>';
	}

	$folder  = isset( $_GET['folder'] ) ? sanitize_text_field( wp_unslash( $_GET['folder'] ) ) : '';
	$folders = FileHost_API::instance()->folders( '' );
	?>
	<form method="get" class="filehost-bar" style="margin-top:16px">
		<input type="hidden" name="page" value="filehost-players">
		<select name="folder">
			<option value=""><?php esc_html_e( 'All videos', 'filehost-video' ); ?></option>
			<?php foreach ( ( is_array( $folders ) && isset( $folders['folders'] ) ? $folders['folders'] : array() ) as $f ) : ?>
				<option value="<?php echo esc_attr( $f['fld_id'] ); ?>" <?php selected( $folder, $f['fld_id'] ); ?>><?php echo esc_html( $f['name'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button" name="scan" value="1"><?php esc_html_e( 'Find matches', 'filehost-video' ); ?></button>
	</form>
	<?php
	if ( empty( $_GET['scan'] ) ) {
		return;
	}

	$videos = array();

	for ( $page = 1; $page <= 20; $page++ ) {
		$list = FileHost_API::instance()->files( $folder, $page, 100 );

		if ( is_wp_error( $list ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $list->get_error_message() ) . '</p></div>';

			return;
		}

		$videos = array_merge( $videos, (array) $list['files'] );

		if ( $page >= (int) $list['total_pages'] ) {
			break;
		}
	}

	$index = array();

	foreach ( get_posts(
		array(
			'post_type'      => filehost_player_post_types(),
			'post_status'    => array( 'publish', 'draft', 'future', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $post_id ) {
		$title = get_the_title( $post_id );
		$index[ filehost_normalize_title( $title ) ][] = array( $post_id, ( filehost_title_year( $title ) ? filehost_title_year( $title ) : (int) get_post_meta( $post_id, 'release_date', true ) ) );
	}

	$rows = array();

	foreach ( $videos as $video ) {
		$norm = filehost_normalize_title( $video['title'] );

		if ( $norm === '' || empty( $index[ $norm ] ) ) {
			continue;
		}

		$year = filehost_title_year( $video['title'] );

		foreach ( $index[ $norm ] as $candidate ) {
			list($post_id, $post_year) = $candidate;

			if ( $year && $post_year && abs( $year - (int) substr( (string) $post_year, 0, 4 ) ) > 0 ) {
				continue;
			}

			$have = array_map( 'filehost_player_code', filehost_players_get( $post_id ) );

			if ( in_array( $video['file_code'], $have, true ) ) {
				continue;
			}

			$rows[] = array( $post_id, $video );
		}
	}
	?>
	<form method="post">
		<?php wp_nonce_field( 'filehost_match' ); ?>
		<p><label><?php esc_html_e( 'Player name', 'filehost-video' ); ?> <input type="text" name="label" value="FileHost"></label></p>
		<table class="wp-list-table widefat striped filehost-table">
			<thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.filehost-pair').forEach(function(c){c.checked=this.checked}.bind(this))"></td><th><?php esc_html_e( 'Post', 'filehost-video' ); ?></th><th><?php esc_html_e( 'FileHost video', 'filehost-video' ); ?></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="3"><?php esc_html_e( 'No new matches.', 'filehost-video' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<th class="check-column"><input type="checkbox" class="filehost-pair" name="pair[]" value="<?php echo esc_attr( $row[0] . ':' . $row[1]['file_code'] ); ?>" checked></th>
					<td><a href="<?php echo esc_url( get_edit_post_link( $row[0] ) ); ?>"><?php echo esc_html( get_the_title( $row[0] ) ); ?></a> <span class="filehost-badge"><?php echo esc_html( get_post_type( $row[0] ) ); ?></span></td>
					<td><a href="<?php echo esc_url( filehost_watch_url( $row[1]['file_code'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $row[1]['title'] ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $rows ) : ?>
			<p><button class="button button-primary" name="filehost_match" value="1"><?php esc_html_e( 'Add players', 'filehost-video' ); ?></button></p>
		<?php endif; ?>
	</form>
	<?php
}

function filehost_players_dead_tab() {
	if ( isset( $_POST['filehost_dead'] ) && check_admin_referer( 'filehost_dead' ) && current_user_can( 'edit_posts' ) ) {
		if ( $_POST['filehost_dead'] === 'check' ) {
			$found = filehost_dooplay_check_batch( 500 );
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( /* translators: %d: number of posts */ __( 'Checked. Posts with gone videos: %d', 'filehost-video' ), $found ) ) . '</p></div>';
		} else {
			$removed = 0;

			foreach ( (array) ( isset( $_POST['post'] ) ? wp_unslash( $_POST['post'] ) : array() ) as $post_id ) {
				$post_id = (int) $post_id;

				if ( $post_id > 0 && current_user_can( 'edit_post', $post_id ) ) {
					$removed += filehost_players_remove( $post_id, (array) get_post_meta( $post_id, '_filehost_dead', true ) );
					delete_post_meta( $post_id, '_filehost_dead' );
				}
			}

			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %d: number of players */ _n( '%d player removed.', '%d players removed.', $removed, 'filehost-video' ), $removed ) ) . '</p></div>';
		}
	}

	$posts = get_posts(
		array(
			'post_type'      => filehost_player_post_types(),
			'post_status'    => 'any',
			'posts_per_page' => 500,
			'meta_key'       => '_filehost_dead',
			'fields'         => 'ids',
		)
	);
	?>
	<form method="post" style="margin-top:16px">
		<?php wp_nonce_field( 'filehost_dead' ); ?>
		<p><button class="button" name="filehost_dead" value="check"><?php esc_html_e( 'Check now', 'filehost-video' ); ?></button></p>
		<table class="wp-list-table widefat striped filehost-table">
			<thead><tr><td class="check-column"></td><th><?php esc_html_e( 'Post', 'filehost-video' ); ?></th><th><?php esc_html_e( 'Gone videos', 'filehost-video' ); ?></th></tr></thead>
			<tbody>
			<?php if ( ! $posts ) : ?>
				<tr><td colspan="3"><?php esc_html_e( 'All FileHost players work.', 'filehost-video' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $posts as $post_id ) : ?>
				<tr>
					<th class="check-column"><input type="checkbox" name="post[]" value="<?php echo (int) $post_id; ?>" checked></th>
					<td><a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ); ?></a></td>
					<td><code><?php echo esc_html( implode( ', ', (array) get_post_meta( $post_id, '_filehost_dead', true ) ) ); ?></code></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $posts ) : ?>
			<p><button class="button button-primary" name="filehost_dead" value="remove"><?php esc_html_e( 'Remove gone players', 'filehost-video' ); ?></button></p>
		<?php endif; ?>
	</form>
	<?php
}
