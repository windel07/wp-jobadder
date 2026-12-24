<?php
/**
 * JobAdder REST API client.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Api;

use WP_Error;
use WPJobAdder\Auth\OAuth;
use WPJobAdder\Settings;

/**
 * Sends authenticated GET requests to the JobAdder API.
 */
class Client {

	/**
	 * Constructor.
	 *
	 * @param OAuth    $oauth    Token provider.
	 * @param Settings $settings Settings store (holds the regional API base URL).
	 */
	public function __construct( private OAuth $oauth, private Settings $settings ) {}

	/**
	 * GET a JobAdder API path, such as "/jobboards".
	 *
	 * @param string $path  Path relative to the API base URL.
	 * @param array  $query Query parameters.
	 * @return array|WP_Error Decoded JSON or error.
	 */
	public function get( string $path, array $query = [] ) {
		return $this->request( $path, $query, true );
	}

	/**
	 * Send the request, refreshing the token and retrying once on 401.
	 *
	 * @param string $path        Path.
	 * @param array  $query       Query parameters.
	 * @param bool   $allow_retry Whether a 401 may trigger a refresh and retry.
	 * @return array|WP_Error
	 */
	private function request( string $path, array $query, bool $allow_retry ) {
		$token = $this->oauth->access_token();

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$url = $this->base_url() . '/' . ltrim( $path, '/' );

		if ( $query ) {
			$url = add_query_arg( $query, $url );
		}

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 15,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $status && $allow_retry ) {
			$refreshed = $this->oauth->refresh();

			if ( is_wp_error( $refreshed ) ) {
				return $refreshed;
			}

			return $this->request( $path, $query, false );
		}

		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error(
				'wpja_http_error',
				/* translators: %d: HTTP status code. */
				sprintf( __( 'JobAdder API returned HTTP %d.', 'wp-jobadder' ), $status ),
				[ 'status' => $status ]
			);
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wpja_invalid_json', __( 'JobAdder API returned an invalid response.', 'wp-jobadder' ) );
		}

		return $data;
	}

	/**
	 * The regional API base URL from the token response.
	 */
	private function base_url(): string {
		$base = (string) ( $this->settings->tokens()['api_base'] ?? '' );

		return '' !== $base ? $base : OAuth::DEFAULT_API_BASE;
	}
}
