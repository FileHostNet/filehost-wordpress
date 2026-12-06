<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'cron_schedules',
	static function ( $schedules ) {
		$schedules['filehost_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes', 'filehost-video' ),
		);

		return $schedules;
	}
);

/* Plugin updated without reactivation: make sure the event exists. */
add_action(
	'admin_init',
	static function () {
		if ( ! wp_next_scheduled( 'filehost_sync' ) ) {
			wp_schedule_event( time() + 60, 'filehost_five_minutes', 'filehost_sync' );
		}
	}
);

/** Every 5 minutes: imports still running (offload, DooPlay players), then a batch of the dead player check. */
add_action(
	'filehost_sync',
	static function () {
		if ( filehost_option( 'api_key' ) === '' ) {
			return;
		}

		$pending = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_filehost_status',
						'value'   => array( 'queued', 'working' ),
						'compare' => 'IN',
					),
				),
			)
		);

		foreach ( $pending as $id ) {
			filehost_offload_refresh( (int) $id );
		}

		if ( function_exists( 'filehost_dooplay_check_batch' ) && filehost_dooplay_active() ) {
			filehost_dooplay_check_batch( 100 );
		}
	}
);
