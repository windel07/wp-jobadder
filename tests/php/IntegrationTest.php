<?php
/**
 * Gravity Forms integration tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;
use WPJobAdder\Api\JobRepository;
use WPJobAdder\GravityForms\Integration;
use WPJobAdder\Jobs\ApplyUrl;
use WPJobAdder\Settings;
use WPJobAdder\Support\Crypto;

class IntegrationTest extends TestCase {

	private Settings $settings;

	private $repo;

	protected function setUp(): void {
		parent::setUp();

		$this->settings = new Settings( new Crypto() );
		$this->settings->update(
			[
				'form_id'       => 3,
				'apply_page_id' => 42,
			]
		);
		$this->repo = Mockery::mock( JobRepository::class );

		Functions\when( 'apply_filters' )->returnArg( 2 );
	}

	private function integration(): Integration {
		return new Integration( $this->settings, $this->repo, new ApplyUrl( $this->settings ) );
	}

	private function ad( int $id = 5, string $expires = '' ): array {
		return [
			'adId'      => $id,
			'title'     => 'Developer',
			'reference' => 'REF-1',
			'location'  => 'Sydney',
			'expiresAt' => $expires,
		];
	}

	public function test_validation_blocks_unknown_job(): void {
		$_GET['job_id'] = '999';
		$this->repo->shouldReceive( 'get_ad' )->with( 999 )->andReturn( null );

		$integration = $this->integration();
		$result      = $integration->validate(
			[
				'is_valid' => true,
				'form'     => [ 'id' => 3 ],
			]
		);

		$this->assertFalse( $result['is_valid'] );
		$this->assertStringContainsString( 'no longer available', $integration->validation_message( 'default', [ 'id' => 3 ] ) );
	}

	public function test_validation_blocks_expired_job(): void {
		$_POST['wpja_job_id'] = '5';
		$this->repo->shouldReceive( 'get_ad' )->with( 5 )->andReturn( $this->ad( 5, '2000-01-01T00:00:00Z' ) );

		$result = $this->integration()->validate(
			[
				'is_valid' => true,
				'form'     => [ 'id' => 3 ],
			]
		);

		$this->assertFalse( $result['is_valid'] );
	}

	public function test_validation_passes_for_valid_job_and_ignores_other_forms(): void {
		$_POST['wpja_job_id'] = '5';
		$this->repo->shouldReceive( 'get_ad' )->with( 5 )->andReturn( $this->ad() );

		$integration = $this->integration();

		$this->assertTrue( $integration->validate( [ 'is_valid' => true, 'form' => [ 'id' => 3 ] ] )['is_valid'] );
		$this->assertTrue( $integration->validate( [ 'is_valid' => true, 'form' => [ 'id' => 8 ] ] )['is_valid'] );
		$this->assertSame( 'default', $integration->validation_message( 'default', [ 'id' => 3 ] ) );
	}

	public function test_pre_submission_fills_hidden_job_fields(): void {
		$_POST['wpja_job_id'] = '5';
		$_POST['input_2']     = 'tampered';
		$this->repo->shouldReceive( 'get_ad' )->with( 5 )->andReturn( $this->ad() );

		$this->integration()->pre_submission(
			[
				'id'     => 3,
				'fields' => [
					(object) [ 'id' => 1, 'inputName' => 'job_id' ],
					(object) [ 'id' => 2, 'inputName' => 'job_title' ],
					(object) [ 'id' => 4, 'inputName' => '' ],
				],
			]
		);

		$this->assertSame( '5', $_POST['input_1'] );
		$this->assertSame( 'Developer', $_POST['input_2'] );
		$this->assertArrayNotHasKey( 'input_4', $_POST );
	}

	public function test_entry_meta_is_registered_and_valued_for_application_form_only(): void {
		$_POST['wpja_job_id'] = '5';
		$this->repo->shouldReceive( 'get_ad' )->with( 5 )->andReturn( $this->ad() );

		$integration = $this->integration();
		$meta        = $integration->entry_meta( [], 3 );

		$this->assertSame( [], $integration->entry_meta( [], 8 ) );
		$this->assertArrayHasKey( 'jobadder_job_title', $meta );
		$this->assertTrue( $meta['jobadder_job_title']['is_default_column'] );

		$form = [ 'id' => 3 ];
		$this->assertSame( 5, $integration->meta_value( 'jobadder_ad_id', [], $form ) );
		$this->assertSame( 'Developer', $integration->meta_value( 'jobadder_job_title', [], $form ) );
		$this->assertSame( 'REF-1', $integration->meta_value( 'jobadder_reference', [], $form ) );
		$this->assertSame( 'Sydney', $integration->meta_value( 'jobadder_location', [], $form ) );
		$this->assertSame( 'https://example.test/?page_id=42&job_id=5', $integration->meta_value( 'jobadder_job_url', [], $form ) );
	}

	public function test_entry_created_fires_action_with_job(): void {
		$_POST['wpja_job_id'] = '5';
		$this->repo->shouldReceive( 'get_ad' )->andReturn( $this->ad() );

		Actions\expectDone( 'wpja_after_entry_attached' )
			->once()
			->with( [ 'id' => 10 ], Mockery::on( static fn( $job ) => 5 === $job['id'] ), [ 'id' => 3 ] );

		$this->integration()->entry_created( [ 'id' => 10 ], [ 'id' => 3 ] );
	}

	public function test_merge_tags_prefer_saved_entry_meta(): void {
		Functions\when( 'gform_get_meta' )->justReturn( 'Saved title' );
		$this->repo->shouldNotReceive( 'get_ad' );

		$text = $this->integration()->replace_merge_tags( 'Applied for {jobadder:title}', [ 'id' => 3 ], [ 'id' => 10 ], false, true );

		$this->assertSame( 'Applied for Saved title', $text );
	}

	public function test_job_shortcode_outputs_escaped_field(): void {
		$_GET['job_id'] = '5';
		$this->repo->shouldReceive( 'get_ad' )->andReturn( [ 'adId' => 5, 'title' => 'A & B' ] );
		Functions\stubs(
			[
				'shortcode_atts' => static fn( $defaults, $atts ) => array_merge( $defaults, (array) $atts ),
			]
		);

		$integration = $this->integration();

		$this->assertSame( 'A &amp; B', $integration->job_shortcode( [ 'field' => 'title' ] ) );
		$this->assertSame( '', $integration->job_shortcode( [ 'field' => 'description' ] ) );
	}

	public function test_form_tag_gets_hidden_job_input(): void {
		$_GET['job_id'] = '5';

		$integration = $this->integration();

		$this->assertStringContainsString( 'name="wpja_job_id" value="5"', $integration->add_job_input( '<form>', [ 'id' => 3 ] ) );
		$this->assertSame( '<form>', $integration->add_job_input( '<form>', [ 'id' => 8 ] ) );
	}
}
