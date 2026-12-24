<?php
/**
 * JobAdder OAuth 2.0 (authorization code) flow.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Auth;

use WP_Error;
use WPJobAdder\Admin\SettingsPage;
use WPJobAdder\Settings;

/**
 * Connects the site to JobAdder and keeps the access token fresh.
 */
class OAuth {

	public const AUTHORIZE_URL    = 'https://id.jobadder.com/connect/authorize';
	public const TOKEN_URL        = 'https://id.jobadder.com/connect/token';
	public const REVOKE_URL       = 'https://id.jobadder.com/connect/revocation';
	public const SCOPES           = 'read write offline_access';
	public const DEFAULT_API_BASE = 'https://api.jobadder.com/v2';
	public const ALERT_OPTION     = 'wpja_connection_alert_sent';

	/**
	 * Refresh this many seconds before the token expires.
	 */
	private const EXPIRY_LEEWAY = 60;

	/**
	 * Seconds to wait for the token lock. Longer than a token request can take.
	 */
	private const LOCK_WAIT = 20;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings store.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * Register the admin-post handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_wpja_oauth_start', [ $this, 'handle_start' ] );
		add_action( 'admin_post_wpja_oauth_callback', [ $this, 'handle_callback' ] );
	}

	/**
	 * The redirect URI to register in the JobAdder developer portal.
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=wpja_oauth_callback' );
	}

	/**
	 * The URL the Connect button links to.
	 */
	public static function start_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=wpja_oauth_start' ), 'wpja_oauth_start' );
	}

	/**
	 * The JobAdder authorize URL.
	 *
	 * @param string $state Anti-CSRF state value.
	 */
	public function authorize_url( string $state ): string {
		$params = [
			'response_type' => 'code',
			'client_id'     => $this->settings->credentials()['client_id'],
			'scope'         => self::SCOPES,
			'redirect_uri'  => self::redirect_uri(),
			'state'         => $state,
		];

		return add_query_arg( array_map( 'rawurlencode', $params ), self::AUTHORIZE_URL );
	}

	/**
	 * Send the admin to JobAdder to approve access.
	 */
	public function handle_start(): void {
		$this->require_admin();
		check_admin_referer( 'wpja_oauth_start' );

		if ( '' === $this->settings->credentials()['source'] ) {
			$this->back_to_settings( 'missing_credentials' );
		}

		$state = wp_generate_password( 32, false );
		set_transient( $this->state_key(), $state, 10 * MINUTE_IN_SECONDS );

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External JobAdder login.
		wp_redirect( $this->authorize_url( $state ) );
		exit;
	}

	/**
	 * Handle JobAdder's redirect back to the site.
	 */
	public function handle_callback(): void {
		$this->require_admin();

		// The OAuth state value protects this request instead of a nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] );
		// phpcs:enable

		$expected = get_transient( $this->state_key() );
		delete_transient( $this->state_key() );

		if ( ! is_string( $expected ) || '' === $state || ! hash_equals( $expected, $state ) ) {
			$this->back_to_settings( 'invalid_state' );
		}

		if ( $error || '' === $code ) {
			$this->back_to_settings( 'denied' );
		}

		$result = $this->exchange_code( $code );

		$this->back_to_settings( is_wp_error( $result ) ? 'connect_failed' : 'connected' );
	}

	/**
	 * Exchange an authorization code for tokens and save them.
	 *
	 * @param string $code Authorization code.
	 * @return array|WP_Error Tokens or error.
	 */
	public function exchange_code( string $code ) {
		$tokens = $this->request_token(
			[
				'grant_type'   => 'authorization_code',
				'code'         => $code,
				'redirect_uri' => self::redirect_uri(),
			]
		);

		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}

		$this->settings->save_tokens( $tokens );
		delete_option( self::ALERT_OPTION );

		return $tokens;
	}

	/**
	 * A valid access token, refreshed when needed.
	 *
	 * @return string|WP_Error
	 */
	public function access_token() {
		$tokens = $this->settings->tokens();

		if ( empty( $tokens['access_token'] ) ) {
			return new WP_Error( 'wpja_not_connected', __( 'The site is not connected to JobAdder.', 'wp-jobadder' ) );
		}

		if ( (int) ( $tokens['expires_at'] ?? 0 ) <= time() + self::EXPIRY_LEEWAY ) {
			$tokens = $this->refresh();

			if ( is_wp_error( $tokens ) ) {
				return $tokens;
			}
		}

		return (string) $tokens['access_token'];
	}

	/**
	 * Use the refresh token to get a new access token.
	 *
	 * Only one request refreshes at a time, because JobAdder may reject a refresh token
	 * that another request has just used.
	 *
	 * @return array|WP_Error New tokens or error.
	 */
	public function refresh() {
		$current = $this->settings->tokens();
		$lock    = $this->acquire_lock();

		if ( '0' === $lock ) {
			return new WP_Error( 'wpja_refresh_busy', __( 'Another request is already refreshing the JobAdder connection.', 'wp-jobadder' ) );
		}

		try {
			return $this->refresh_tokens( $current );
		} finally {
			$this->release_lock( $lock );
		}
	}

	/**
	 * Refresh, unless another request did so while this one waited for the lock.
	 *
	 * @param array $before Tokens as they were before waiting.
	 * @return array|WP_Error New tokens or error.
	 */
	private function refresh_tokens( array $before ) {
		$current = $this->settings->tokens( true );

		if ( empty( $current['refresh_token'] ) ) {
			return new WP_Error( 'wpja_not_connected', __( 'The site is not connected to JobAdder.', 'wp-jobadder' ) );
		}

		if ( ! empty( $current['access_token'] ) && ( $before['access_token'] ?? '' ) !== $current['access_token'] ) {
			return $current;
		}

		$tokens = $this->request_token(
			[
				'grant_type'    => 'refresh_token',
				'refresh_token' => $current['refresh_token'],
			]
		);

		if ( is_wp_error( $tokens ) ) {
			// Without lock support, another request may have rotated the refresh token in the meantime.
			$latest = $this->settings->tokens( true );

			if ( ! empty( $latest['refresh_token'] ) && $latest['refresh_token'] !== $current['refresh_token'] ) {
				return $latest;
			}

			// JobAdder rejected the refresh token: the connection is gone. Other errors,
			// such as wrong app credentials or an outage, can be fixed without reconnecting.
			if ( 'invalid_grant' === ( $tokens->get_error_data()['oauth_error'] ?? '' ) ) {
				$this->settings->clear_tokens();
				$this->notify_admin();
			}

			return $tokens;
		}

		if ( '' === $tokens['refresh_token'] ) {
			$tokens['refresh_token'] = $current['refresh_token'];
		}

		if ( '' === $tokens['api_base'] ) {
			$tokens['api_base'] = (string) ( $current['api_base'] ?? '' );
		}

		$this->settings->save_tokens( $tokens );

		return $tokens;
	}

	/**
	 * Revoke the refresh token at JobAdder and forget the tokens. They are forgotten
	 * even when JobAdder can't be reached.
	 */
	public function disconnect(): void {
		// Wait for a running refresh, so it can't save new tokens after they are cleared.
		$lock = $this->acquire_lock();

		try {
			$token       = (string) ( $this->settings->tokens( true )['refresh_token'] ?? '' );
			$credentials = $this->settings->credentials();

			if ( '' !== $token && '' !== $credentials['source'] ) {
				wp_remote_post(
					self::REVOKE_URL,
					[
						'timeout' => 5,
						'body'    => [
							'token'           => $token,
							'token_type_hint' => 'refresh_token',
							'client_id'       => $credentials['client_id'],
							'client_secret'   => $credentials['client_secret'],
						],
					]
				);
			}

			$this->settings->clear_tokens();
		} finally {
			$this->release_lock( $lock );
		}
	}

	/**
	 * Take the site's token lock, waiting for another request to finish with it.
	 *
	 * @return string|null "1" when taken, "0" on timeout, null when the database doesn't support locks.
	 */
	private function acquire_lock(): ?string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock can't be cached.
		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $this->lock_name(), self::LOCK_WAIT ) );

		return null === $result ? null : (string) $result;
	}

	/**
	 * Release the token lock if this request holds it.
	 *
	 * @param string|null $lock Result of acquire_lock().
	 */
	private function release_lock( ?string $lock ): void {
		global $wpdb;

		if ( '1' === $lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock can't be cached.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $this->lock_name() ) );
		}
	}

	/**
	 * Lock name, unique to this site because locks are shared by the whole database server.
	 */
	private function lock_name(): string {
		global $wpdb;

		return 'wpja_tokens_' . md5( DB_NAME . $wpdb->options );
	}

	/**
	 * POST to the token endpoint.
	 *
	 * @param array $params Grant parameters.
	 * @return array|WP_Error Normalized tokens or error.
	 */
	private function request_token( array $params ) {
		$credentials = $this->settings->credentials();

		if ( '' === $credentials['source'] ) {
			return new WP_Error( 'wpja_missing_credentials', __( 'The JobAdder app credentials are missing.', 'wp-jobadder' ) );
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			[
				'timeout' => 15,
				'headers' => [ 'Accept' => 'application/json' ],
				'body'    => $params + [
					'client_id'     => $credentials['client_id'],
					'client_secret' => $credentials['client_secret'],
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status || ! is_array( $body ) || empty( $body['access_token'] ) ) {
			$message = is_array( $body ) ? ( $body['error_description'] ?? $body['error'] ?? '' ) : '';

			return new WP_Error(
				'wpja_token_error',
				'' !== $message ? (string) $message : __( 'JobAdder token request failed.', 'wp-jobadder' ),
				[
					'status'      => $status,
					'oauth_error' => is_array( $body ) ? (string) ( $body['error'] ?? '' ) : '',
				]
			);
		}

		return [
			'access_token'  => (string) $body['access_token'],
			'refresh_token' => (string) ( $body['refresh_token'] ?? '' ),
			'expires_at'    => time() + (int) ( $body['expires_in'] ?? HOUR_IN_SECONDS ),
			'api_base'      => isset( $body['api'] ) ? self::normalize_api_base( (string) $body['api'] ) : '',
		];
	}

	/**
	 * Turn the token response's "api" value into a versioned base URL.
	 *
	 * @param string $api API URL from the token response.
	 */
	public static function normalize_api_base( string $api ): string {
		$api = untrailingslashit( trim( $api ) );

		$host = (string) wp_parse_url( $api, PHP_URL_HOST );

		// Only send the token to JobAdder's own HTTPS hosts.
		if ( ! preg_match( '#^https://#i', $api ) || ! preg_match( '/(^|\.)jobadder\.com$/i', $host ) ) {
			return '';
		}

		return preg_match( '#/v\d+$#', $api ) ? $api : $api . '/v2';
	}

	/**
	 * Email the site admin once when the connection breaks.
	 */
	private function notify_admin(): void {
		if ( get_option( self::ALERT_OPTION ) ) {
			return;
		}

		update_option( self::ALERT_OPTION, time(), false );

		wp_mail(
			(string) get_option( 'admin_email' ),
			sprintf(
				/* translators: %s: site name. */
				__( '[%s] JobAdder connection lost', 'wp-jobadder' ),
				wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES )
			),
			sprintf(
				/* translators: %s: settings page URL. */
				__( "The site can no longer reach JobAdder, so job listings may be out of date.\n\nReconnect here: %s", 'wp-jobadder' ),
				SettingsPage::url()
			)
		);
	}

	/**
	 * Stop unless the current user can manage options.
	 */
	private function require_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wp-jobadder' ), '', [ 'response' => 403 ] );
		}
	}

	/**
	 * Redirect to the settings page with a notice code, then stop.
	 *
	 * @param string $notice Notice code.
	 */
	private function back_to_settings( string $notice ): void {
		wp_safe_redirect( add_query_arg( 'wpja_notice', $notice, SettingsPage::url() ) );
		exit;
	}

	/**
	 * Transient key for the current user's OAuth state.
	 */
	private function state_key(): string {
		return 'wpja_oauth_state_' . get_current_user_id();
	}
}
