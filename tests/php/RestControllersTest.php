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
use WPJobAdder\Jobs\ApplyUrl;
use WPJobAdder\Rest\JobsController;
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
