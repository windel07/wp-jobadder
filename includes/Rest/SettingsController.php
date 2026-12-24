<?php
/**
 * Admin REST routes for the settings screen.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Rest;

use WP_Error;
use WP_REST_Request;
use WPJobAdder\Api\JobRepository;
use WPJobAdder\Auth\OAuth;
use WPJobAdder\Settings;

/**
 * Settings, job boards, cache and disconnect routes. All require manage_options.
 */
class SettingsController {

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings Settings store.
	 * @param JobRepository $repo     Job source.
	 * @param OAuth         $oauth    JobAdder connection.
	 */
	public function __construct( private Settings $settings, private JobRepository $repo, private OAuth $oauth ) {}

	/**
	 * Hook route registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register the routes.
	 */
	public function register_routes(): void {
		$permission = [ $this, 'can_manage' ];

		register_rest_route(
			JobsController::REST_NAMESPACE,
			'/settings',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'get_settings' ],
					'permission_callback' => $permission,
				],
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'update_settings' ],
					'permission_callback' => $permission,
					'args'                => [
						'client_id'     => [ 'type' => 'string' ],
						'client_secret' => [ 'type' => 'string' ],
						'board_id'      => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'apply_page_id' => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'form_id'       => [
							'type'    => 'integer',
							'minimum' => 0,
						],
					],
				],
			]
		);

		register_rest_route(
			JobsController::REST_NAMESPACE,
			'/boards',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_boards' ],
				'permission_callback' => $permission,
			]
		);

		register_rest_route(
			JobsController::REST_NAMESPACE,
			'/cache',
			[
				'methods'             => 'DELETE',
				'callback'            => [ $this, 'clear_cache' ],
				'permission_callback' => $permission,
			]
		);

		register_rest_route(
			JobsController::REST_NAMESPACE,
			'/disconnect',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'disconnect' ],
				'permission_callback' => $permission,
			]
		);
	}

	/**
	 * Permission check for every route.
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /settings.
	 */
	public function get_settings(): array {
		return $this->payload();
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_settings( WP_REST_Request $request ): array {
		$values    = array_intersect_key( (array) $request->get_params(), Settings::DEFAULTS );
		$old_board = (int) $this->settings->get( 'board_id' );
		$old_id    = (string) $this->settings->get( 'client_id' );

		$this->settings->update( $values );

		// Tokens belong to the old JobAdder app, unless the app is set in wp-config.php.
		if ( (string) $this->settings->get( 'client_id' ) !== $old_id && 'constant' !== $this->settings->credentials()['source'] ) {
			$this->settings->clear_tokens();
		}

		if ( (int) $this->settings->get( 'board_id' ) !== $old_board ) {
			$this->repo->clear_cache();
		}

		return $this->payload();
	}

	/**
	 * GET /boards.
	 *
	 * @return array|WP_Error
	 */
	public function get_boards() {
		$boards = $this->repo->boards();

		if ( is_wp_error( $boards ) ) {
			return new WP_Error( 'wpja_boards_failed', $boards->get_error_message(), [ 'status' => 502 ] );
		}

		return $boards;
	}

	/**
	 * DELETE /cache.
	 */
	public function clear_cache(): array {
		$this->repo->clear_cache();

		return [ 'cleared' => true ];
	}

	/**
	 * POST /disconnect.
	 */
	public function disconnect(): array {
		$this->oauth->disconnect();
		$this->repo->clear_cache();

		return $this->payload();
	}

	/**
	 * Everything the settings screen needs. Never includes the client secret.
	 */
	private function payload(): array {
		$settings = $this->settings->all();

		return [
			'client_id'            => (string) $settings['client_id'],
			'has_client_secret'    => $this->settings->has_client_secret(),
			'credentials_source'   => $this->settings->credentials()['source'],
			'board_id'             => (int) $settings['board_id'],
			'apply_page_id'        => (int) $settings['apply_page_id'],
			'form_id'              => (int) $settings['form_id'],
			'connected'            => $this->settings->is_connected(),
			'redirect_uri'         => OAuth::redirect_uri(),
			'connect_url'          => OAuth::start_url(),
			'gravity_forms_active' => class_exists( 'GFAPI' ),
			'forms'                => $this->forms(),
			'pages'                => $this->pages(),
		];
	}

	/**
	 * Gravity Forms forms as id/title pairs.
	 */
	private function forms(): array {
		if ( ! class_exists( 'GFAPI' ) ) {
			return [];
		}

		return array_map(
			static fn( $form ): array => [
				'id'    => (int) $form['id'],
				'title' => (string) $form['title'],
			],
			(array) \GFAPI::get_forms()
		);
	}

	/**
	 * Published pages as id/title pairs.
	 */
	private function pages(): array {
		return array_map(
			static fn( $page ): array => [
				'id'    => (int) $page->ID,
				'title' => '' !== $page->post_title ? $page->post_title : sprintf( '#%d', $page->ID ),
			],
			(array) get_pages(
				[
					'post_status' => 'publish',
					'sort_column' => 'post_title',
				]
			)
		);
	}
}
