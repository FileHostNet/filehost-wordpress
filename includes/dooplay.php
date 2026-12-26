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
		if ( ! filehost_user_can( 'edit_posts' ) ) {
			return;
		}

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
	wp_enqueue_script( 'filehost-dooplay', FILEHOST_URL . 'assets/dooplay.js', array(), FILEHOST_VERSION, true );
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
		$nonce = isset( $_POST['filehost_dp_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['filehost_dp_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'filehost_dp_save' ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$opened = isset( $_POST['filehost_dp_opened'] ) ? (int) $_POST['filehost_dp_opened'] : 0;

		if ( $opened <= 0 ) {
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
	$ours  = '%' . $wpdb->esc_like( 'filehost.net/' ) . '%';
	$own   = '%' . $wpdb->esc_like( (string) wp_parse_url( filehost_base_url(), PHP_URL_HOST ) ) . '%';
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
			array_merge( array( $key ), $types, array( $ours, $own, (int) $limit ) )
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

	$statuses = $all ? FileHost_API::instance()->check( $all ) : array();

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
		add_management_page( __( 'FileHost players', 'filehost-video' ), __( 'FileHost players', 'filehost-video' ), filehost_capability( 'edit_posts' ), 'filehost-players', 'filehost_players_page' );
	}
);

/**
 * The release year in a title, as preg_match() with offsets gives it: the last year that has words before
 * it, so that a title such as "1917" keeps its name.
 */
function filehost_title_year_match( $title ) {
	preg_match_all( '/[\(\[]?\b((?:19|20)\d{2})\b[\)\]]?/u', $title, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

	foreach ( array_reverse( (array) $all ) as $match ) {
		if ( preg_match( '/[\p{L}\p{N}]/u', substr( $title, 0, $match[0][1] ) ) ) {
			return $match;
		}
	}

	return null;
}

/**
 * Title as compared by the matcher: lower case, no file extension, punctuation or year, episodes as 1x2,
 * and no release tags. Tags are only cut after a year or a resolution: "Cam" and "Dual" are titles too.
 */
function filehost_normalize_title( $title ) {
	$t = remove_accents( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
	$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( $t, 'UTF-8' ) : strtolower( $t );
	$t = (string) preg_replace( '/\.(mp4|mkv|avi|mov|webm|m4v|ts|wmv|flv)$/', '', $t );
	$t = (string) preg_replace( '/[._]+/', ' ', $t );

	$episode = '';

	// S01E02 and 1x2: what follows is the episode's name and release tags.
	if ( preg_match( '/^(.*?[\p{L}\p{N}].*?)\b(?:s(\d{1,2}) ?e(\d{1,3})|(\d{1,2})x(\d{1,3}))\b/u', $t, $m ) ) {
		$t       = $m[1];
		$episode = ' ' . ( isset( $m[4] ) ? (int) $m[4] . 'x' . (int) $m[5] : (int) $m[2] . 'x' . (int) $m[3] );
	}

	if ( preg_match( '/\b(2160p|1080p|720p|480p|360p|4k)\b/u', $t, $m, PREG_OFFSET_CAPTURE ) && preg_match( '/[\p{L}\p{N}]/u', substr( $t, 0, $m[0][1] ) ) ) {
		$t = substr( $t, 0, $m[0][1] );
	}

	$year = filehost_title_year_match( $t );

	if ( $year ) {
		$tags = 'uhd|hdr|x264|x265|h264|h265|hevc|aac|ac3|dts|bluray|blu ray|brrip|bdrip|webrip|web dl|webdl|hdrip|dvdrip|hdtv|cam|ts|proper|repack|extended|unrated|remastered|multi|dual|latino|subbed|dubbed|esp|eng';
		$tail = substr( $t, $year[0][1] + strlen( $year[0][0] ) );
		$t    = substr( $t, 0, $year[0][1] ) . ' ' . preg_replace( '/\b(' . $tags . ')\b.*$/u', '', $tail );
	}

	// \p{M} keeps the vowel signs of scripts such as Thai and Hindi.
	return trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', $t ) ) . $episode;
}

/** Year in a title, 0 without one. */
function filehost_title_year( $title ) {
	$match = filehost_title_year_match( (string) preg_replace( '/[._]+/', ' ', (string) $title ) );

	return $match ? (int) $match[1][0] : 0;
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
	if ( isset( $_POST['filehost_match'] ) && check_admin_referer( 'filehost_match' ) && filehost_user_can( 'edit_posts' ) ) {
		$added = 0;
		// The script sends all pairs in one field: PHP drops what comes after max_input_vars fields.
		$pairs = isset( $_POST['pairs'] )
			? explode( ',', sanitize_text_field( wp_unslash( $_POST['pairs'] ) ) )
			: array_map( 'sanitize_text_field', (array) ( isset( $_POST['pair'] ) ? wp_unslash( $_POST['pair'] ) : array() ) );

		foreach ( $pairs as $pair ) {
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
	$folders = filehost_folder_tree();
	wp_enqueue_script( 'filehost-dooplay', FILEHOST_URL . 'assets/dooplay.js', array(), FILEHOST_VERSION, true );
	?>
	<form method="get" class="filehost-bar" style="margin-top:16px">
		<input type="hidden" name="page" value="filehost-players">
		<select name="folder">
			<option value=""><?php esc_html_e( 'All videos', 'filehost-video' ); ?></option>
			<?php foreach ( ( is_wp_error( $folders ) ? array() : $folders ) as $f ) : ?>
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
	$cut    = false;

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

		$cut = $page === 20;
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
	<?php if ( $cut ) : ?>
		<div class="notice notice-warning"><p><?php echo esc_html( sprintf( /* translators: %d: number of videos */ __( 'Only the newest %d videos were compared. Choose a folder for the others.', 'filehost-video' ), count( $videos ) ) ); ?></p></div>
	<?php endif; ?>
	<form method="post" class="filehost-match">
		<?php wp_nonce_field( 'filehost_match' ); ?>
		<p><label><?php esc_html_e( 'Player name', 'filehost-video' ); ?> <input type="text" name="label" value="FileHost"></label></p>
		<table class="wp-list-table widefat striped filehost-table">
			<thead><tr><td class="check-column"><input type="checkbox" class="filehost-pairs-all" aria-label="<?php esc_attr_e( 'Select all', 'filehost-video' ); ?>" checked></td><th><?php esc_html_e( 'Post', 'filehost-video' ); ?></th><th><?php esc_html_e( 'FileHost video', 'filehost-video' ); ?></th></tr></thead>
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
	if ( isset( $_POST['filehost_dead'] ) && check_admin_referer( 'filehost_dead' ) && filehost_user_can( 'edit_posts' ) ) {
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
