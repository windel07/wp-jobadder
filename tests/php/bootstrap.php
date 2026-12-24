<?php
/**
 * PHPUnit bootstrap: Composer autoload, WordPress constants and minimal core class stubs.
 *
 * @package WPJobAdder
 */

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

define( 'ABSPATH', sys_get_temp_dir() . '/wordpress/' );
define( 'WPJA_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPJA_URL', 'https://example.test/wp-content/plugins/wp-jobadder/' );
define( 'WPJA_FILE', WPJA_DIR . 'wp-jobadder.php' );
define( 'DB_NAME', 'wordpress' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

require __DIR__ . '/stubs.php';
