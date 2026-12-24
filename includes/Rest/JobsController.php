<?php
/**
 * Public REST route for one job's details.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WPJobAdder\Api\JobRepository;
use WPJobAdder\Jobs\AdMapper;
use WPJobAdder\Jobs\ApplyUrl;

/**
 * GET /wp-jobadder/v1/jobs/{id}, used by the details modal.
 */
class JobsController {

	public const REST_NAMESPACE = 'wp-jobadder/v1';

	/**
	 * Constructor.
	 *
	 * @param JobRepository $repo  Job source.
	 * @param ApplyUrl      $apply Application link builder.
	 */
	public function __construct( private JobRepository $repo, private ApplyUrl $apply ) {}

	/**
	 * Hook route registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/jobs/(?P<id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_job' ],
				// Public: the same data is shown on the job list.
				'permission_callback' => '__return_true',
				'args'                => [
					'id' => [
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					],
				],
			]
		);
	}

	/**
	 * Return one job.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_job( WP_REST_Request $request ) {
		$ad  = $this->repo->get_ad( (int) $request['id'] );
		$job = null === $ad ? null : AdMapper::map( $ad );

		if ( null === $job || AdMapper::is_expired( $job ) ) {
			return new WP_Error( 'wpja_job_not_found', __( 'This job is no longer available.', 'wp-jobadder' ), [ 'status' => 404 ] );
		}

		$job['description'] = wp_kses_post( $job['description'] );
		$job['apply_url']   = $this->apply->for_job( $job['id'] );

		$response = new WP_REST_Response( $job );
		$response->header( 'Cache-Control', 'public, max-age=300' );

		return $response;
	}
}
