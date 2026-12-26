<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small FileHost.net API client on top of the WordPress HTTP API. The key stays on this server.
 */
class FileHost_API {

	/** @var string */
	private $key;

	/** @var string */
	private $base;

	public function __construct( $key = null, $base = null ) {
		$this->key  = $key !== null ? (string) $key : (string) filehost_option( 'api_key' );
		$this->base = untrailingslashit( $base !== null ? (string) $base : filehost_base_url() );
	}

	public static function instance() {
		static $api = null;

		if ( $api === null ) {
			$api = new self();
		}

		return $api;
	}

	public function has_key() {
		return $this->key !== '';
	}

	public function base() {
		return $this->base;
	}

	/**
	 * Calls an endpoint and returns its "result", or a WP_Error with the API's message.
	 *
	 * @return mixed|WP_Error
	 */
	public function request( $path, array $params = array(), $method = 'GET' ) {
		if ( ! $this->has_key() ) {
			return new WP_Error( 'filehost_no_key', __( 'Add your FileHost.net API key in Settings > FileHost.', 'filehost-video' ) );
		}

		$params = array_filter(
			$params,
			static function ( $value ) {
				return $value !== null && $value !== '';
			}
		);
		// After a 429 nothing is sent until the time FileHost.net named: asking on only uses up the next hour.
		$wait_key = 'filehost_wait_' . md5( $this->key );
		$left     = (int) get_transient( $wait_key ) - time();

		if ( $left > 0 ) {
			return $this->busy( __( 'Too many requests to FileHost.net. Try again later.', 'filehost-video' ), $left );
		}

		$url  = $this->base . $path;
		$args = array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->key,
				'Accept'        => 'application/json',
				'User-Agent'    => 'FileHost-WordPress/' . FILEHOST_VERSION . '; ' . get_bloginfo( 'url' ),
			),
		);

		if ( $method === 'POST' ) {
			$args['body'] = $params;
			$response     = wp_remote_post( $url, $args );
		} else {
			$response = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $params ), $url ), $args );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code === 429 && ! ( is_array( $json ) && isset( $json['status'] ) && $json['status'] === 'wait' ) ) {
			$retry = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			$retry = max( 1, min( HOUR_IN_SECONDS, $retry > 0 ? $retry : MINUTE_IN_SECONDS ) );
			set_transient( $wait_key, time() + $retry, $retry );

			return $this->busy( is_array( $json ) && isset( $json['msg'] ) ? (string) $json['msg'] : __( 'Too many requests to FileHost.net. Try again later.', 'filehost-video' ), $retry );
		}

		if ( ! is_array( $json ) ) {
			return new WP_Error( 'filehost_bad_answer', sprintf( /* translators: %d: HTTP status code */ __( 'FileHost.net answered with HTTP %d.', 'filehost-video' ), $code ) );
		}

		$status = isset( $json['status'] ) ? (int) $json['status'] : $code;

		if ( $code >= 400 || $status >= 400 ) {
			$message = isset( $json['msg'] ) ? (string) $json['msg'] : ( isset( $json['message'] ) ? (string) $json['message'] : __( 'Request failed.', 'filehost-video' ) );

			return new WP_Error( 'filehost_api_' . ( ( $status ? $status : $code ) ), $message, array( 'status' => ( $status ? $status : $code ) ) );
		}

		return array_key_exists( 'result', $json ) ? $json['result'] : $json;
	}

	private function busy( $message, $retry_after ) {
		return new WP_Error(
			'filehost_api_429',
			$message,
			array(
				'status'      => 429,
				'retry_after' => (int) $retry_after,
			)
		);
	}

	public function account_info() {
		return $this->request( '/api/account/info' );
	}

	public function account_stats( $days = 7 ) {
		return $this->request( '/api/account/stats', array( 'last' => (int) $days ) );
	}

	public function folders( $folder = '' ) {
		return $this->request(
			'/api/folder/list',
			array(
				'fld_id'       => $folder,
				'only_folders' => 1,
			)
		);
	}

	public function files( $folder = '', $page = 1, $per_page = 24 ) {
		return $this->request(
			'/api/file/list',
			array(
				'fld_id'   => $folder,
				'page'     => max( 1, (int) $page ),
				'per_page' => $per_page,
			)
		);
	}

	public function search( $term, $page = 1, $per_page = 24 ) {
		return $this->request(
			'/api/search/videos',
			array(
				'search_term' => $term,
				'page'        => max( 1, (int) $page ),
				'per_page'    => $per_page,
			)
		);
	}

	public function info( array $codes ) {
		return $this->request( '/api/file/info', array( 'file_code' => implode( ',', $codes ) ) );
	}

	/** code => "Active" | "Working" | "Error"; codes the account does not have are left out. */
	public function check( array $codes ) {
		$codes = array_values( array_unique( array_filter( array_map( 'strval', $codes ) ) ) );
		$out   = array();

		foreach ( array_chunk( $codes, 50 ) as $chunk ) {
			$result = $this->request( '/api/file/check', array( 'file_code' => implode( ',', $chunk ) ) );

			if ( is_wp_error( $result ) ) {
				if ( (int) ( isset( $result->get_error_data()['status'] ) ? $result->get_error_data()['status'] : 0 ) === 404 ) {
					continue;
				}

				return $result;
			}

			foreach ( (array) $result as $row ) {
				if ( isset( $row['filecode'] ) ) {
					$out[ (string) $row['filecode'] ] = isset( $row['status'] ) ? (string) $row['status'] : '';
				}
			}
		}

		return $out;
	}

	public function remote_upload( $url, $folder = '', $title = '' ) {
		return $this->request(
			'/api/upload/url',
			array(
				'url'       => $url,
				'fld_id'    => $folder,
				'new_title' => $title,
			)
		);
	}

	/**
	 * Transfers, 50 per call: remote upload code => row (status pending|working|finished|error,
	 * final_file_code once imported, final_type "file" for what is not a video, error). Codes that
	 * FileHost.net does not know any more are left out.
	 *
	 * @return array|WP_Error
	 */
	public function remote_status( array $codes ) {
		$rows = array();

		foreach ( array_chunk( array_values( array_unique( array_map( 'strval', $codes ) ) ), 50 ) as $part ) {
			$result = $this->request( '/api/urlupload/status', array( 'file_code' => implode( ',', $part ) ) );

			if ( is_wp_error( $result ) ) {
				$data = $result->get_error_data();

				// None of them exists.
				if ( isset( $data['status'] ) && (int) $data['status'] === 404 ) {
					continue;
				}

				return $result;
			}

			foreach ( (array) $result as $row ) {
				if ( isset( $row['file_code'] ) ) {
					$rows[ (string) $row['file_code'] ] = (array) $row;
				}
			}
		}

		return $rows;
	}

	public function upload_token( $folder = '', $ttl = 3600 ) {
		return $this->request(
			'/api/upload/token',
			array(
				'fld_id' => $folder,
				'ttl'    => (int) $ttl,
			)
		);
	}
}
