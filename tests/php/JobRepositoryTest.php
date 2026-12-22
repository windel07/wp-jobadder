<?php
/**
 * Job repository tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use Brain\Monkey\Functions;
use Mockery;
use WPJobAdder\Api\Client;
use WPJobAdder\Api\JobRepository;
use WPJobAdder\Settings;
use WPJobAdder\Support\Crypto;

class JobRepositoryTest extends TestCase {

	private Settings $settings;

	protected function setUp(): void {
		parent::setUp();

		$this->settings = new Settings( new Crypto() );
		$this->settings->update( [ 'board_id' => 7 ] );

		Functions\when( 'apply_filters' )->returnArg( 2 );
	}

	public function test_no_board_returns_empty_without_api_call(): void {
		$this->settings->update( [ 'board_id' => 0 ] );
		$client = Mockery::mock( Client::class );
		$client->shouldNotReceive( 'get' );

		$this->assertSame( [], ( new JobRepository( $client, $this->settings ) )->list_ads() );
	}

	public function test_fetches_all_pages_sorts_newest_first_and_caches(): void {
		$client = Mockery::mock( Client::class );
		$client->shouldReceive( 'get' )
			->with( '/jobboards/7/ads', [ 'offset' => 0, 'limit' => 100 ] )
			->once()
			->andReturn(
				[
					'items'      => [
						[ 'adId' => 1, 'postedAt' => '2026-01-01T00:00:00Z' ],
					],
					'totalCount' => 2,
				]
			);
		$client->shouldReceive( 'get' )
			->with( '/jobboards/7/ads', [ 'offset' => 1, 'limit' => 100 ] )
			->once()
			->andReturn(
				[
					'items'      => [
						[ 'adId' => 2, 'postedAt' => '2026-02-01T00:00:00Z' ],
					],
					'totalCount' => 2,
				]
			);

		$repo = new JobRepository( $client, $this->settings );

		$this->assertSame( [ 2, 1 ], array_column( $repo->list_ads(), 'adId' ) );
		// Second call is served from the transient.
		$this->assertSame( [ 2, 1 ], array_column( $repo->list_ads(), 'adId' ) );
	}

	public function test_api_failure_serves_last_good_copy(): void {
		$this->transients['wpja_cache_lg_ads_7'] = [ [ 'adId' => 9 ] ];

		$client = Mockery::mock( Client::class );
		$client->shouldReceive( 'get' )->once()->andReturn( new \WP_Error( 'wpja_http_error' ) );

		$repo = new JobRepository( $client, $this->settings );

		$this->assertSame( [ [ 'adId' => 9 ] ], $repo->list_ads() );
		// Failure is cached briefly, so the API isn't hit again.
		$this->assertSame( [ [ 'adId' => 9 ] ], $repo->list_ads() );
	}

	public function test_api_failure_without_last_good_returns_empty(): void {
		$client = Mockery::mock( Client::class );
		$client->shouldReceive( 'get' )->andReturn( new \WP_Error( 'wpja_http_error' ) );

		$this->assertSame( [], ( new JobRepository( $client, $this->settings ) )->list_ads() );
	}

	public function test_get_ad_only_looks_up_ads_on_the_board(): void {
		$client = Mockery::mock( Client::class );
		$client->shouldReceive( 'get' )
			->with( '/jobboards/7/ads', Mockery::any() )
			->andReturn(
				[
					'items'      => [ [ 'adId' => 5, 'title' => 'Summary' ] ],
					'totalCount' => 1,
				]
			);
		$client->shouldReceive( 'get' )
			->with( '/jobboards/7/ads/5' )
			->once()
			->andReturn(
				[
					'adId'        => 5,
					'description' => '<p>Full</p>',
				]
			);
		$client->shouldNotReceive( 'get' )->with( '/jobboards/7/ads/999' );

		$repo = new JobRepository( $client, $this->settings );

		$this->assertNull( $repo->get_ad( 999 ) );
		$this->assertSame( '<p>Full</p>', $repo->get_ad( 5 )['description'] );
		$this->assertSame( '<p>Full</p>', $repo->get_ad( 5 )['description'] );
	}

	public function test_get_ad_falls_back_to_summary_on_failure(): void {
		$client = Mockery::mock( Client::class );
		$client->shouldReceive( 'get' )
			->with( '/jobboards/7/ads', Mockery::any() )
			->andReturn(
				[
					'items'      => [ [ 'adId' => 5, 'title' => 'Summary' ] ],
					'totalCount' => 1,
				]
			);
		$client->shouldReceive( 'get' )->with( '/jobboards/7/ads/5' )->andReturn( new \WP_Error( 'wpja_http_error' ) );

		$ad = ( new JobRepository( $client, $this->settings ) )->get_ad( 5 );

		$this->assertSame( 'Summary', $ad['title'] );
	}

	public function test_clear_cache_bumps_the_key_version(): void {
		$client = Mockery::mock( Client::class );
		$client->shouldReceive( 'get' )->twice()->andReturn(
			[
				'items'      => [ [ 'adId' => 1 ] ],
				'totalCount' => 1,
			]
		);

		$repo = new JobRepository( $client, $this->settings );
		$repo->list_ads();
		$repo->clear_cache();
		$repo->list_ads();

		$this->assertSame( 2, $this->options[ JobRepository::VERSION_OPTION ] );
	}

	public function test_boards_are_mapped(): void {
		$client = Mockery::mock( Client::class );
		$client->shouldReceive( 'get' )->with( '/jobboards' )->andReturn(
			[
				'items' => [
					[
						'boardId' => 3,
						'name'    => 'Careers',
					],
				],
			]
		);

		$this->assertSame(
			[
				[
					'id'   => 3,
					'name' => 'Careers',
				],
			],
			( new JobRepository( $client, $this->settings ) )->boards()
		);
	}
}
