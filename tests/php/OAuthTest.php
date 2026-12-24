<?php
/**
 * OAuth tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use Brain\Monkey\Functions;
use WPJobAdder\Auth\OAuth;
use WPJobAdder\Settings;
use WPJobAdder\Support\Crypto;

class OAuthTest extends TestCase {

	private Settings $settings;

	protected function setUp(): void {
		parent::setUp();

		$this->settings = new Settings( new Crypto() );
		$this->settings->update(
			[
				'client_id'     => 'client',
				'client_secret' => 'secret',
			]
		);

		Functions\stubs(
			[
				'wp_remote_retrieve_response_code' => static fn( $response ) => $response['response']['code'],
				'wp_remote_retrieve_body'          => static fn( $response ) => $response['body'],
			]
		);
	}

	private function token_response( int $code, array $body ): array {
		return [
			'response' => [ 'code' => $code ],
			'body'     => json_encode( $body ),
		];
	}

	public function test_exchange_code_saves_tokens_and_api_base(): void {
		Functions\expect( 'wp_remote_post' )
			->once()
			->with(
				OAuth::TOKEN_URL,
				\Mockery::on(
					static fn( $args ) => 'authorization_code' === $args['body']['grant_type']
						&& 'code-1' === $args['body']['code']
						&& 'secret' === $args['body']['client_secret']
				)
			)
			->andReturn(
				$this->token_response(
					200,
					[
						'access_token'  => 'at',
						'refresh_token' => 'rt',
						'expires_in'    => 3600,
						'api'           => 'https://au1api.jobadder.com/v2/',
					]
				)
			);

		$tokens = ( new OAuth( $this->settings ) )->exchange_code( 'code-1' );

		$this->assertSame( 'https://au1api.jobadder.com/v2', $tokens['api_base'] );
		$this->assertSame( 'rt', $this->settings->tokens()['refresh_token'] );
	}

	public function test_access_token_refreshes_when_expired_and_keeps_refresh_token(): void {
		$this->settings->save_tokens(
			[
				'access_token'  => 'old',
				'refresh_token' => 'rt',
				'expires_at'    => time() - 10,
				'api_base'      => 'https://api.jobadder.com/v2',
			]
		);

		Functions\expect( 'wp_remote_post' )
			->once()
			->andReturn(
				$this->token_response(
					200,
					[
						'access_token' => 'new',
						'expires_in'   => 3600,
					]
				)
			);

		$this->assertSame( 'new', ( new OAuth( $this->settings ) )->access_token() );

		$tokens = $this->settings->tokens();
		$this->assertSame( 'rt', $tokens['refresh_token'] );
		$this->assertSame( 'https://api.jobadder.com/v2', $tokens['api_base'] );
	}

	public function test_valid_token_is_used_without_refresh(): void {
		$this->settings->save_tokens(
			[
				'access_token'  => 'current',
				'refresh_token' => 'rt',
				'expires_at'    => time() + 600,
			]
		);

		Functions\expect( 'wp_remote_post' )->never();

		$this->assertSame( 'current', ( new OAuth( $this->settings ) )->access_token() );
	}

	public function test_rejected_refresh_token_disconnects_and_alerts_admin_once(): void {
		$this->settings->save_tokens(
			[
				'access_token'  => 'old',
				'refresh_token' => 'rt',
				'expires_at'    => 0,
			]
		);

		Functions\when( 'wp_remote_post' )->justReturn( $this->token_response( 400, [ 'error' => 'invalid_grant' ] ) );
		Functions\stubs(
			[
				'wp_specialchars_decode' => static fn( $text ) => $text,
			]
		);
		Functions\expect( 'wp_mail' )->once();

		$oauth  = new OAuth( $this->settings );
		$result = $oauth->refresh();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_grant', $result->get_error_message() );
		$this->assertFalse( $this->settings->is_connected() );

		// A second failure doesn't send another email.
		$this->settings->save_tokens( [ 'refresh_token' => 'rt' ] );
		$oauth->refresh();
	}

	private function save_expired_tokens(): void {
		$this->settings->save_tokens(
			[
				'access_token'  => 'old',
				'refresh_token' => 'rt',
				'expires_at'    => 0,
			]
		);
	}

	/**
	 * @dataProvider recoverable_errors
	 */
	public function test_recoverable_refresh_errors_keep_the_connection( int $status, array $body ): void {
		$this->save_expired_tokens();
		Functions\when( 'wp_remote_post' )->justReturn( $this->token_response( $status, $body ) );
		Functions\expect( 'wp_mail' )->never();

		$this->assertInstanceOf( \WP_Error::class, ( new OAuth( $this->settings ) )->refresh() );
		$this->assertSame( 'rt', $this->settings->tokens()['refresh_token'] );
	}

	public static function recoverable_errors(): array {
		return [
			'wrong app credentials (400)' => [ 400, [ 'error' => 'invalid_client' ] ],
			'wrong app credentials (401)' => [ 401, [ 'error' => 'invalid_client' ] ],
			'outage'                      => [ 503, [] ],
		];
	}

	public function test_network_error_keeps_the_connection(): void {
		$this->save_expired_tokens();
		Functions\when( 'wp_remote_post' )->justReturn( new \WP_Error( 'http_request_failed', 'Timed out' ) );

		$this->assertInstanceOf( \WP_Error::class, ( new OAuth( $this->settings ) )->refresh() );
		$this->assertTrue( $this->settings->is_connected() );
	}

	public function test_tokens_refreshed_by_another_request_are_reused(): void {
		$this->save_expired_tokens();
		$GLOBALS['wpdb']->while_waiting = fn() => $this->settings->save_tokens(
			[
				'access_token'  => 'theirs',
				'refresh_token' => 'rt-2',
				'expires_at'    => time() + 600,
			]
		);
		Functions\expect( 'wp_remote_post' )->never();

		$this->assertSame( 'theirs', ( new OAuth( $this->settings ) )->access_token() );
		$this->assertStringContainsString( 'RELEASE_LOCK', end( $GLOBALS['wpdb']->queries ) );
	}

	public function test_lock_timeout_keeps_the_connection(): void {
		$this->save_expired_tokens();
		$GLOBALS['wpdb']->lock = '0';
		Functions\expect( 'wp_remote_post' )->never();

		$this->assertSame( 'wpja_refresh_busy', ( new OAuth( $this->settings ) )->refresh()->get_error_code() );
		$this->assertSame( 'rt', $this->settings->tokens()['refresh_token'] );
		$this->assertCount( 1, $GLOBALS['wpdb']->queries );
	}

	public function test_refresh_works_without_lock_support(): void {
		$this->save_expired_tokens();
		$GLOBALS['wpdb']->lock = null;
		Functions\expect( 'wp_remote_post' )->once()->andReturn( $this->token_response( 200, [ 'access_token' => 'new' ] ) );

		$this->assertSame( 'new', ( new OAuth( $this->settings ) )->refresh()['access_token'] );
	}

	public function test_disconnect_revokes_and_clears_tokens_even_when_revocation_fails(): void {
		$this->save_expired_tokens();
		Functions\expect( 'wp_remote_post' )
			->once()
			->with(
				OAuth::REVOKE_URL,
				\Mockery::on(
					static fn( $args ) => 'rt' === $args['body']['token']
						&& 'client' === $args['body']['client_id']
						&& 'secret' === $args['body']['client_secret']
				)
			)
			->andReturn( new \WP_Error( 'http_request_failed' ) );

		( new OAuth( $this->settings ) )->disconnect();

		$this->assertFalse( $this->settings->is_connected() );
	}

	public function test_normalize_api_base_only_accepts_jobadder_https_hosts(): void {
		$this->assertSame( 'https://api.jobadder.com/v2', OAuth::normalize_api_base( 'https://api.jobadder.com/v2/' ) );
		$this->assertSame( 'https://us1api.jobadder.com/v2', OAuth::normalize_api_base( 'https://us1api.jobadder.com' ) );
		$this->assertSame( '', OAuth::normalize_api_base( 'http://api.jobadder.com/v2' ) );
		$this->assertSame( '', OAuth::normalize_api_base( 'https://evil.example/v2' ) );
		$this->assertSame( '', OAuth::normalize_api_base( 'https://jobadder.com.evil.example/v2' ) );
	}

	public function test_authorize_url_contains_client_scopes_and_state(): void {
		$url = ( new OAuth( $this->settings ) )->authorize_url( 'state-1' );

		$this->assertStringStartsWith( OAuth::AUTHORIZE_URL . '?', $url );
		$this->assertStringContainsString( 'client_id=client', $url );
		$this->assertStringContainsString( 'state=state-1', $url );
		$this->assertStringContainsString( 'offline_access', urldecode( $url ) );
	}
}
