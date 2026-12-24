<?php
/**
 * Plugin bootstrap.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder;

use WPJobAdder\Admin\SettingsPage;
use WPJobAdder\Api\Client;
use WPJobAdder\Api\JobRepository;
use WPJobAdder\Auth\OAuth;
use WPJobAdder\Frontend\Shortcode;
use WPJobAdder\GravityForms\Integration;
use WPJobAdder\Jobs\ApplyUrl;
use WPJobAdder\Rest\JobsController;
use WPJobAdder\Rest\SettingsController;
use WPJobAdder\Support\Crypto;

/**
 * Builds the services and registers their hooks.
 */
class Plugin {

	/**
	 * Wire up every component.
	 */
	public function boot(): void {
		$settings = new Settings( new Crypto() );
		$oauth    = new OAuth( $settings );
		$repo     = new JobRepository( new Client( $oauth, $settings ), $settings );
		$apply    = new ApplyUrl( $settings );

		$oauth->register();
		( new Shortcode( $repo, $apply ) )->register();
		( new JobsController( $repo, $apply ) )->register();
		( new SettingsController( $settings, $repo, $oauth ) )->register();
		( new Integration( $settings, $repo, $apply ) )->register();

		if ( is_admin() ) {
			( new SettingsPage() )->register();
		}

		add_action( 'init', [ $this, 'load_textdomain' ] );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'wp-jobadder', false, dirname( plugin_basename( WPJA_FILE ) ) . '/languages' );
	}
}
