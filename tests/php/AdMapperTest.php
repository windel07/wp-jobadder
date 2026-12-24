<?php
/**
 * Ad mapper tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use WPJobAdder\Jobs\AdMapper;

class AdMapperTest extends TestCase {

	public function test_summary_is_the_excerpt(): void {
		$job = AdMapper::map(
			[
				'adId'        => 11,
				'title'       => 'Developer',
				'summary'     => '<b>Short</b> summary',
				'description' => 'Long description',
			]
		);

		$this->assertSame( 11, $job['id'] );
		$this->assertSame( 'Short summary', $job['excerpt'] );
	}

	public function test_excerpt_falls_back_to_first_30_words_of_description(): void {
		$words = implode( ' ', array_map( static fn( $i ) => "word{$i}", range( 1, 40 ) ) );
		$job   = AdMapper::map( [ 'description' => "<p>{$words}</p>" ] );

		$this->assertCount( 30, explode( ' ', $job['excerpt'] ) );
		$this->assertStringStartsWith( 'word1 word2', $job['excerpt'] );
		$this->assertStringEndsWith( 'word30…', $job['excerpt'] );
	}

	public function test_location_and_work_type_from_portal_fields(): void {
		$job = AdMapper::map(
			[
				'portal' => [
					'fields' => [
						[
							'fieldName' => 'Location',
							'value'     => 'Sydney',
							'fields'    => [
								[
									'fieldName' => 'Area',
									'value'     => 'CBD',
								],
							],
						],
						[
							'fieldName' => 'Work Type',
							'value'     => [ 'name' => 'Full Time' ],
						],
					],
				],
			]
		);

		$this->assertSame( 'Sydney, CBD', $job['location'] );
		$this->assertSame( 'Full Time', $job['work_type'] );
	}

	public function test_top_level_location_wins(): void {
		$job = AdMapper::map(
			[
				'location' => [ 'name' => 'Melbourne' ],
				'portal'   => [
					'fields' => [
						[
							'fieldName' => 'Location',
							'value'     => 'Sydney',
						],
					],
				],
			]
		);

		$this->assertSame( 'Melbourne', $job['location'] );
	}

	public function test_salary_range_is_formatted(): void {
		$job = AdMapper::map(
			[
				'salary' => [
					'rateLow'  => 90000,
					'rateHigh' => 110000,
					'currency' => 'AUD',
					'ratePer'  => 'Year',
				],
			]
		);

		$this->assertSame( 'AUD 90,000 – 110,000 per year', $job['salary'] );
	}

	public function test_bullet_points_are_cleaned(): void {
		$job = AdMapper::map( [ 'bulletPoints' => [ ' One ', '', 'Two', [ 'bad' ] ] ] );

		$this->assertSame( [ 'One', 'Two' ], $job['bullet_points'] );
	}

	public function test_is_expired(): void {
		$now = strtotime( '2026-06-01T00:00:00Z' );

		$this->assertTrue( AdMapper::is_expired( [ 'expires_at' => '2026-05-01T00:00:00Z' ], $now ) );
		$this->assertFalse( AdMapper::is_expired( [ 'expires_at' => '2026-07-01T00:00:00Z' ], $now ) );
		$this->assertFalse( AdMapper::is_expired( [ 'expires_at' => '' ], $now ) );
	}
}
