<?php
/**
 * The [jobadder_jobs] shortcode.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Frontend;

use WPJobAdder\Api\JobRepository;
use WPJobAdder\Jobs\AdMapper;
use WPJobAdder\Jobs\ApplyUrl;

/**
 * Renders the job list and its details modal.
 */
class Shortcode {

	public const TAG    = 'jobadder_jobs';
	public const HANDLE = 'wpja-frontend';

	/**
	 * Whether the frontend config has been printed.
	 *
	 * @var bool
	 */
	private bool $configured = false;

	/**
	 * Constructor.
	 *
	 * @param JobRepository $repo  Job source.
	 * @param ApplyUrl      $apply Application link builder.
	 */
	public function __construct( private JobRepository $repo, private ApplyUrl $apply ) {}

	/**
	 * Register the shortcode and assets.
	 */
	public function register(): void {
		add_shortcode( self::TAG, [ $this, 'render' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ] );
	}

	/**
	 * Register the built frontend script and style.
	 */
	public function register_assets(): void {
		$asset_file = WPJA_DIR . 'build/frontend.asset.php';

		if ( ! is_readable( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_register_script(
			self::HANDLE,
			WPJA_URL . 'build/frontend.js',
			$asset['dependencies'],
			$asset['version'],
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
		wp_register_style( self::HANDLE, WPJA_URL . 'build/frontend.css', [], $asset['version'] );
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public function render( $atts ): string {
		$atts  = shortcode_atts( [ 'limit' => 0 ], $atts, self::TAG );
		$limit = absint( $atts['limit'] );
		$jobs  = [];

		foreach ( $this->repo->list_ads() as $ad ) {
			$job = AdMapper::map( $ad );

			if ( $job['id'] <= 0 || AdMapper::is_expired( $job ) ) {
				continue;
			}

			$job['apply_url'] = $this->apply->for_job( $job['id'] );
			$jobs[]           = $job;

			if ( $limit && count( $jobs ) >= $limit ) {
				break;
			}
		}

		$this->enqueue();

		return Templates::render(
			'job-list',
			[
				'jobs'     => $jobs,
				'modal_id' => wp_unique_id( 'wpja-modal-' ),
			]
		);
	}

	/**
	 * Enqueue assets and print the frontend config once.
	 */
	private function enqueue(): void {
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		if ( $this->configured ) {
			return;
		}

		$this->configured = true;

		$config = [
			'restUrl' => esc_url_raw( rest_url( 'wp-jobadder/v1/jobs/' ) ),
			'i18n'    => [
				'loading'   => __( 'Loading job details…', 'wp-jobadder' ),
				'error'     => __( 'Sorry, this job could not be loaded. Please try again later.', 'wp-jobadder' ),
				'apply'     => __( 'Apply', 'wp-jobadder' ),
				'location'  => __( 'Location', 'wp-jobadder' ),
				'workType'  => __( 'Work type', 'wp-jobadder' ),
				'salary'    => __( 'Salary', 'wp-jobadder' ),
				'reference' => __( 'Reference', 'wp-jobadder' ),
			],
		];

		wp_add_inline_script( self::HANDLE, 'window.wpjaFrontend = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
