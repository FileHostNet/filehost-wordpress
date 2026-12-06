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
