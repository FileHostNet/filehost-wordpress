<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The player for a video code. */
function filehost_player_html( $code, $width = 0, $height = 0, $responsive = null ) {
	$code = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $code );

	if ( $code === '' ) {
		return '';
	}

	$width      = (int) $width > 0 ? (int) $width : (int) filehost_option( 'width' );
	$height     = (int) $height > 0 ? (int) $height : (int) filehost_option( 'height' );
	$responsive = $responsive === null ? (bool) filehost_option( 'responsive' ) : (bool) $responsive;
	$iframe     = sprintf(
		'<iframe src="%s" width="%d" height="%d" frameborder="0" scrolling="no" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy" referrerpolicy="no-referrer-when-downgrade"%s></iframe>',
		esc_url( filehost_embed_url( $code ) ),
		$width,
		$height,
		$responsive ? ' style="position:absolute;inset:0;width:100%;height:100%"' : ''
	);

	if ( ! $responsive ) {
		return '<div class="filehost-video">' . $iframe . '</div>';
	}

	$ratio = $width > 0 ? round( $height / $width * 100, 4 ) : 56.25;

	return '<div class="filehost-video" style="position:relative;width:100%;padding-top:' . esc_attr( (string) $ratio ) . '%">' . $iframe . '</div>';
}

/* ---- Shortcode: [filehost code="abc123" width="640" height="360" responsive="1"] ---- */

add_shortcode(
	'filehost',
	static function ( $atts ) {
		$atts = shortcode_atts(
			array(
				'code'       => '',
				'url'        => '',
				'width'      => 0,
				'height'     => 0,
				'responsive' => null,
			),
			$atts,
			'filehost'
		);
		$code = $atts['code'] !== '' ? $atts['code'] : filehost_code_from_url( $atts['url'] );

		return filehost_player_html( $code, $atts['width'], $atts['height'], $atts['responsive'] === null ? null : filter_var( $atts['responsive'], FILTER_VALIDATE_BOOLEAN ) );
	}
);

/* ---- oEmbed: pasted FileHost.net links become the player ---- */

add_action(
	'init',
	static function () {
		$endpoint = filehost_base_url() . '/api/oembed';
		wp_oembed_add_provider( '#https?://(www\.)?filehost\.net/(?:[a-z]{2}/)?(v|e|d)/.*#i', $endpoint, true );
		$host = wp_parse_url( filehost_base_url(), PHP_URL_HOST );

		if ( $host && ! preg_match( '/(^|\.)filehost\.net$/i', (string) $host ) ) {
			wp_oembed_add_provider( '#https?://' . preg_quote( (string) $host, '#' ) . '(:\d+)?/(?:[a-z]{2}/)?(v|e|d)/.*#i', $endpoint, true );
		}

		register_block_type( FILEHOST_DIR . 'blocks/video', array( 'render_callback' => 'filehost_render_block' ) );
	}
);

function filehost_render_block( $attributes ) {
	$attributes = wp_parse_args(
		(array) $attributes,
		array(
			'code'       => '',
			'width'      => 0,
			'height'     => 0,
			'responsive' => null,
		)
	);

	// A block that was never switched follows the setting, like width and height at 0.
	return filehost_player_html( $attributes['code'], $attributes['width'], $attributes['height'], $attributes['responsive'] );
}

/* ---- Editor assets for the block ---- */

add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_localize_script(
			'filehost-video-editor-script',
			'FileHostBlock',
			array(
				'embedBase'   => filehost_base_url() . '/e/',
				'hasKey'      => filehost_option( 'api_key' ) !== '',
				'canPick'     => filehost_user_can( 'edit_posts' ),
				'width'       => (int) filehost_option( 'width' ),
				'height'      => (int) filehost_option( 'height' ),
				'responsive'  => (bool) filehost_option( 'responsive' ),
				'settingsUrl' => admin_url( 'options-general.php?page=filehost' ),
			)
		);

		if ( filehost_user_can( 'edit_posts' ) ) {
			filehost_enqueue_picker();
		}
	}
);
