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
