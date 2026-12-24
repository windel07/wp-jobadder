<?php
/**
 * Plugin Name:       WP JobAdder
 * Description:       Displays JobAdder job board ads with the [jobadder_jobs] shortcode and attaches job data to Gravity Forms applications.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-jobadder
 * Domain Path:       /languages
 *
 * @package WPJobAdder
 */

defined( 'ABSPATH' ) || exit;

define( 'WPJA_VERSION', '0.1.0' );
define( 'WPJA_FILE', __FILE__ );
define( 'WPJA_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPJA_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'WPJobAdder\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = WPJA_DIR . 'includes/' . $relative . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new WPJobAdder\Plugin() )->boot();
	}
);
