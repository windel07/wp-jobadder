<?php
/**
 * API client tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use Brain\Monkey\Functions;
use Mockery;
use WPJobAdder\Api\Client;
use WPJobAdder\Auth\OAuth;
use WPJobAdder\Settings;
use WPJobAdder\Support\Crypto;

class ClientTest extends TestCase {

	private Settings $settings;

	protected function setUp(): void {
		parent::setUp();

		$this->settings = new Settings( new Crypto() );
		$this->settings->save_tokens( [ 'api_base' => 'https://au1api.jobadder.com/v2' ] );

		Functions\stubs(
			[
				'wp_remote_retrieve_response_code' => static fn( $response ) => $response['code'],
				'wp_remote_retrieve_body'          => static fn( $response ) => $response['body'],
			]
		);
	}

	public function test_get_uses_regional_base_url_and_bearer_token(): void {
		$oauth = Mockery::mock( OAuth::class );
		$oauth->shouldReceive( 'access_token' )->andReturn( 'at' );

		Functions\expect( 'wp_remote_get' )
			->once()
			->with(
				'https://au1api.jobadder.com/v2/jobboards?limit=5',
				Mockery::on( static fn( $args ) => 'Bearer at' === $args['headers']['Authorization'] )
			)
			->andReturn(
				[
					'code' => 200,
					'body' => '{"items":[]}',
				]
			);

		$result = ( new Client( $oauth, $this->settings ) )->get( '/jobboards', [ 'limit' => 5 ] );

		$this->assertSame( [ 'items' => [] ], $result );
	}

	public function test_401_refreshes_and_retries_once(): void {
		$oauth = Mockery::mock( OAuth::class );
		$oauth->shouldReceive( 'access_token' )->andReturn( 'old', 'new' );
		$oauth->shouldReceive( 'refresh' )->once()->andReturn( [ 'access_token' => 'new' ] );

		Functions\expect( 'wp_remote_get' )
			->twice()
			->andReturn(
				[
					'code' => 401,
					'body' => '',
				],
				[
					'code' => 200,
					'body' => '{"ok":true}',
				]
			);

		$this->assertSame( [ 'ok' => true ], ( new Client( $oauth, $this->settings ) )->get( '/jobboards' ) );
	}

	public function test_repeated_401_returns_error_without_looping(): void {
		$oauth = Mockery::mock( OAuth::class );
		$oauth->shouldReceive( 'access_token' )->andReturn( 'at' );
		$oauth->shouldReceive( 'refresh' )->once()->andReturn( [] );

		Functions\expect( 'wp_remote_get' )->twice()->andReturn(
			[
				'code' => 401,
				'body' => '',
			]
		);

		$result = ( new Client( $oauth, $this->settings ) )->get( '/jobboards' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	public function test_server_error_returns_wp_error(): void {
		$oauth = Mockery::mock( OAuth::class );
		$oauth->shouldReceive( 'access_token' )->andReturn( 'at' );

		Functions\when( 'wp_remote_get' )->justReturn(
			[
				'code' => 500,
				'body' => 'oops',
			]
		);

		$result = ( new Client( $oauth, $this->settings ) )->get( '/jobboards' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wpja_http_error', $result->get_error_code() );
	}

	public function test_not_connected_error_is_passed_through(): void {
		$oauth = Mockery::mock( OAuth::class );
		$oauth->shouldReceive( 'access_token' )->andReturn( new \WP_Error( 'wpja_not_connected' ) );

		Functions\expect( 'wp_remote_get' )->never();

		$result = ( new Client( $oauth, $this->settings ) )->get( '/jobboards' );

		$this->assertSame( 'wpja_not_connected', $result->get_error_code() );
	}
}
