<?php
/**
 * REST controller tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use Brain\Monkey\Functions;
use Mockery;
use WPJobAdder\Api\JobRepository;
use WPJobAdder\Auth\OAuth;
use WPJobAdder\Jobs\ApplyUrl;
use WPJobAdder\Rest\JobsController;
use WPJobAdder\Rest\SettingsController;
use WPJobAdder\Settings;
use WPJobAdder\Support\Crypto;

class RestControllersTest extends TestCase {

	private Settings $settings;

	private $repo;

	protected function setUp(): void {
		parent::setUp();

		$this->settings = new Settings( new Crypto() );
		$this->repo     = Mockery::mock( JobRepository::class );

		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\stubs(
			[
				'wp_nonce_url' => static fn( $url, $action ) => $url . '&_wpnonce=nonce',
				'get_pages'    => [],
				'wp_kses_post' => static fn( $html ) => strip_tags( $html, '<p>' ),
			]
		);
	}

	public function test_settings_routes_require_manage_options(): void {
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );

		$this->assertFalse( ( new SettingsController( $this->settings, $this->repo, new OAuth( $this->settings ) ) )->can_manage() );
	}

	public function test_settings_payload_never_contains_the_secret(): void {
		$this->settings->update(
			[
				'client_id'     => 'client',
				'client_secret' => 'top-secret',
			]
		);

		$payload = ( new SettingsController( $this->settings, $this->repo, new OAuth( $this->settings ) ) )->get_settings();

		$this->assertTrue( $payload['has_client_secret'] );
		$this->assertSame( 'settings', $payload['credentials_source'] );
		$this->assertArrayNotHasKey( 'client_secret', $payload );
		$this->assertStringNotContainsString( 'top-secret', json_encode( $payload ) );
		$this->assertStringContainsString( 'action=wpja_oauth_callback', $payload['redirect_uri'] );
	}

	public function test_changing_board_clears_cache_and_changing_client_disconnects(): void {
		$this->settings->update( [ 'client_id' => 'old' ] );
		$this->settings->save_tokens( [ 'refresh_token' => 'rt' ] );
		$this->repo->shouldReceive( 'clear_cache' )->once();

		$payload = ( new SettingsController( $this->settings, $this->repo, new OAuth( $this->settings ) ) )->update_settings(
			new \WP_REST_Request(
				[
					'client_id' => 'new',
					'board_id'  => 4,
					'unknown'   => 'ignored',
				]
			)
		);

		$this->assertSame( 4, $payload['board_id'] );
		$this->assertFalse( $payload['connected'] );
	}

	public function test_changing_saved_client_keeps_a_connection_made_with_constants(): void {
		$settings = new class( new Crypto() ) extends Settings {
			protected function constant_credentials(): array {
				return [ 'const-id', 'const-secret' ];
			}
		};
		$settings->save_tokens( [ 'refresh_token' => 'rt' ] );

		$payload = ( new SettingsController( $settings, $this->repo, new OAuth( $settings ) ) )->update_settings(
			new \WP_REST_Request( [ 'client_id' => 'new' ] )
		);

		$this->assertTrue( $payload['connected'] );
		$this->assertSame( 'constant', $payload['credentials_source'] );
		$this->assertStringNotContainsString( 'const-secret', json_encode( $payload ) );
	}

	public function test_disconnect_clears_tokens_and_cache(): void {
		$this->settings->save_tokens( [ 'refresh_token' => 'rt' ] );
		$this->repo->shouldReceive( 'clear_cache' )->once();

		$payload = ( new SettingsController( $this->settings, $this->repo, new OAuth( $this->settings ) ) )->disconnect();

		$this->assertFalse( $payload['connected'] );
	}

	public function test_job_route_returns_sanitized_job(): void {
		$this->repo->shouldReceive( 'get_ad' )->with( 5 )->andReturn(
			[
				'adId'        => 5,
				'title'       => 'Dev',
				'description' => '<p>Hi</p><script>x</script>',
			]
		);

		$response = ( new JobsController( $this->repo, new ApplyUrl( $this->settings ) ) )->get_job( new \WP_REST_Request( [ 'id' => 5 ] ) );

		$this->assertSame( '<p>Hi</p>x', $response->get_data()['description'] );
		$this->assertSame( 'public, max-age=300', $response->headers['Cache-Control'] );
	}

	public function test_job_route_404s_for_missing_or_expired_job(): void {
		$this->repo->shouldReceive( 'get_ad' )->with( 1 )->andReturn( null );
		$this->repo->shouldReceive( 'get_ad' )->with( 2 )->andReturn(
			[
				'adId'      => 2,
				'expiresAt' => '2000-01-01T00:00:00Z',
			]
		);

		$controller = new JobsController( $this->repo, new ApplyUrl( $this->settings ) );

		$this->assertSame( 404, $controller->get_job( new \WP_REST_Request( [ 'id' => 1 ] ) )->get_error_data()['status'] );
		$this->assertSame( 404, $controller->get_job( new \WP_REST_Request( [ 'id' => 2 ] ) )->get_error_data()['status'] );
	}
}
