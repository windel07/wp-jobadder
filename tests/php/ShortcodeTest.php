<?php
/**
 * Shortcode and template tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use Brain\Monkey\Functions;
use Mockery;
use WPJobAdder\Api\JobRepository;
use WPJobAdder\Frontend\Shortcode;
use WPJobAdder\Jobs\ApplyUrl;
use WPJobAdder\Settings;
use WPJobAdder\Support\Crypto;

class ShortcodeTest extends TestCase {

	private Settings $settings;

	protected function setUp(): void {
		parent::setUp();

		$this->settings = new Settings( new Crypto() );

		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\stubs(
			[
				'shortcode_atts'      => static fn( $defaults, $atts ) => array_merge( $defaults, array_intersect_key( (array) $atts, $defaults ) ),
				'locate_template'     => '',
				'wp_unique_id'        => static fn( $prefix ) => $prefix . '1',
				'wp_enqueue_style'    => null,
				'wp_enqueue_script'   => null,
				'wp_add_inline_script' => null,
				'rest_url'            => static fn( $path ) => 'https://example.test/wp-json/' . $path,
				'esc_url_raw'         => static fn( $url ) => $url,
			]
		);
	}

	private function render( array $ads, array $atts = [] ): string {
		$repo = Mockery::mock( JobRepository::class );
		$repo->shouldReceive( 'list_ads' )->andReturn( $ads );

		return ( new Shortcode( $repo, new ApplyUrl( $this->settings ) ) )->render( $atts );
	}

	public function test_renders_cards_with_escaped_content_and_apply_link(): void {
		$this->settings->update( [ 'apply_page_id' => 42 ] );

		$html = $this->render(
			[
				[
					'adId'    => 5,
					'title'   => 'Dev <script>',
					'summary' => 'Build things',
				],
			]
		);

		$this->assertStringContainsString( 'Dev &lt;script&gt;', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( 'Build things', $html );
		$this->assertStringContainsString( 'data-wpja-job="5"', $html );
		// Brain Monkey's esc_url stub doesn't encode "&", so match either form.
		$this->assertMatchesRegularExpression( '#href="https://example\.test/\?page_id=42&(amp;)?job_id=5"#', $html );
		$this->assertStringContainsString( '<dialog class="wpja-modal" id="wpja-modal-1"', $html );
	}

	public function test_no_apply_button_without_application_page(): void {
		$html = $this->render( [ [ 'adId' => 5, 'title' => 'Dev' ] ] );

		$this->assertStringNotContainsString( 'wpja-job__apply', $html );
	}

	public function test_skips_expired_ads_and_respects_limit(): void {
		$html = $this->render(
			[
				[ 'adId' => 1, 'title' => 'Expired', 'expiresAt' => '2000-01-01T00:00:00Z' ],
				[ 'adId' => 2, 'title' => 'First' ],
				[ 'adId' => 3, 'title' => 'Second' ],
			],
			[ 'limit' => '1' ]
		);

		$this->assertStringNotContainsString( 'Expired', $html );
		$this->assertStringContainsString( 'First', $html );
		$this->assertStringNotContainsString( 'Second', $html );
	}

	public function test_empty_message_when_no_jobs(): void {
		$html = $this->render( [] );

		$this->assertStringContainsString( 'wpja-jobs__empty', $html );
		$this->assertStringNotContainsString( '<dialog', $html );
	}
}
