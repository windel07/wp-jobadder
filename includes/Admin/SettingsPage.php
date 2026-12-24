<?php
/**
 * Settings → JobAdder admin screen.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Admin;

/**
 * Adds the settings page and loads the React settings app.
 */
class SettingsPage {

	public const SLUG   = 'wp-jobadder';
	public const HANDLE = 'wpja-admin';

	/**
	 * The settings page URL.
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', [ $this, 'add_page' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( WPJA_FILE ), [ $this, 'action_links' ] );
	}

	/**
	 * Add the menu item.
	 */
	public function add_page(): void {
		add_options_page(
			__( 'JobAdder', 'wp-jobadder' ),
			__( 'JobAdder', 'wp-jobadder' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render' ]
		);
	}

	/**
	 * Print the app's mount point.
	 */
	public function render(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<div id="wpja-settings-root"></div>
		</div>
		<?php
	}

	/**
	 * Load the settings app on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'settings_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}

		$asset_file = WPJA_DIR . 'build/admin.asset.php';

		if ( ! is_readable( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script( self::HANDLE, WPJA_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'wp-jobadder' );

		wp_enqueue_style( 'wp-components' );

		if ( is_readable( WPJA_DIR . 'build/admin.css' ) ) {
			wp_enqueue_style( self::HANDLE, WPJA_URL . 'build/admin.css', [ 'wp-components' ], $asset['version'] );
			wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		}
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'wp-jobadder' ) )
		);

		return $links;
	}
}
