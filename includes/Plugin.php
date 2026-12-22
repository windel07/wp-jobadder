<?php
/**
 * Plugin bootstrap.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder;

use WPJobAdder\Admin\SettingsPage;

/**
 * Builds the services and registers their hooks.
 */
class Plugin {

	/**
	 * Wire up every component.
	 */
	public function boot(): void {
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
