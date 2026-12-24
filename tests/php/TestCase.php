<?php
/**
 * Base test case with Brain Monkey.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Sets up Brain Monkey and common WordPress function stubs.
 */
abstract class TestCase extends BaseTestCase {

	use MockeryPHPUnitIntegration;

	/**
	 * In-memory options and transients.
	 *
	 * @var array
	 */
	protected array $options = [];

	/**
	 * In-memory transients.
	 *
	 * @var array
	 */
	protected array $transients = [];

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$GLOBALS['wpdb'] = new \WPJA_Test_DB();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();

		Functions\stubs(
			[
				'is_wp_error'        => static fn( $thing ) => $thing instanceof \WP_Error,
				'absint'             => static fn( $value ) => abs( (int) $value ),
				'wp_unslash'         => static fn( $value ) => $value,
				'sanitize_text_field' => static fn( $value ) => trim( strip_tags( (string) $value ) ),
				'wp_strip_all_tags'  => static fn( $value ) => trim( strip_tags( (string) $value ) ),
				'wp_trim_words'      => static function ( $text, $num = 55, $more = '…' ) {
					$words = preg_split( '/\s+/', trim( (string) $text ) );
					return count( $words ) > $num ? implode( ' ', array_slice( $words, 0, $num ) ) . $more : implode( ' ', $words );
				},
				'wp_json_encode'     => static fn( $value ) => json_encode( $value ),
				'untrailingslashit'  => static fn( $value ) => rtrim( (string) $value, '/\\' ),
				'wp_parse_url'       => static fn( $url, $component = -1 ) => parse_url( $url, $component ),
				'add_query_arg'      => static function ( ...$args ) {
					if ( is_array( $args[0] ) ) {
						[ $params, $url ] = $args;
					} else {
						$params = [ $args[0] => $args[1] ];
						$url    = $args[2];
					}
					return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $params );
				},
				'get_option'         => fn( $name, $default = false ) => $this->options[ $name ] ?? $default,
				'update_option'      => function ( $name, $value ) {
					$this->options[ $name ] = $value;
					return true;
				},
				'delete_option'      => function ( $name ) {
					unset( $this->options[ $name ] );
					return true;
				},
				'get_transient'      => fn( $name ) => $this->transients[ $name ] ?? false,
				'set_transient'      => function ( $name, $value ) {
					$this->transients[ $name ] = $value;
					return true;
				},
				'delete_transient'   => function ( $name ) {
					unset( $this->transients[ $name ] );
					return true;
				},
				'wp_cache_delete'    => static fn() => true,
				'admin_url'          => static fn( $path = '' ) => 'https://example.test/wp-admin/' . ltrim( $path, '/' ),
				'wp_salt'            => static fn() => 'test-salt',
				'get_permalink'      => static fn( $id ) => "https://example.test/?page_id={$id}",
			]
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		$_GET  = [];
		$_POST = [];
		parent::tearDown();
	}
}
