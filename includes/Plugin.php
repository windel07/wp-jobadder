<?php
/**
 * Plugin bootstrap.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder;

use WPJobAdder\Admin\SettingsPage;
use WPJobAdder\Auth\OAuth;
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

		$oauth->register();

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
