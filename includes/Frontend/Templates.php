<?php
/**
 * Template loader with theme overrides.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Frontend;

/**
 * Renders plugin templates. A theme can override any of them by copying it to
 * `wp-jobadder/{name}.php` in the theme folder.
 */
class Templates {

	/**
	 * Render a template to a string.
	 *
	 * @param string $name Template name without extension, such as "job-card".
	 * @param array  $args Variables, available as $args in the template.
	 */
	public static function render( string $name, array $args = [] ): string {
		$name  = preg_replace( '/[^a-z0-9-]/', '', strtolower( $name ) );
		$theme = locate_template( [ "wp-jobadder/{$name}.php" ] );
		$file  = $theme ? $theme : WPJA_DIR . "templates/{$name}.php";

		/**
		 * Filters the template file used for a plugin template.
		 *
		 * @param string $file Absolute path.
		 * @param string $name Template name.
		 * @param array  $args Template variables.
		 */
		$file = (string) apply_filters( 'wpja_template', $file, $name, $args );

		if ( ! is_readable( $file ) ) {
			return '';
		}

		ob_start();
		// $args is read by the included template.
		( static function ( string $wpja_file, array $args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
			include $wpja_file;
		} )( $file, $args );

		return (string) ob_get_clean();
	}
}
