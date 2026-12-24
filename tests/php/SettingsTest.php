<?php
/**
 * Settings and Crypto tests.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Tests;

use WPJobAdder\Settings;
use WPJobAdder\Support\Crypto;

class SettingsTest extends TestCase {

	public function test_crypto_round_trip_and_tamper_detection(): void {
		$crypto    = new Crypto();
		$encrypted = $crypto->encrypt( 's3cr3t' );

		$this->assertNotSame( 's3cr3t', $encrypted );
		$this->assertSame( 's3cr3t', $crypto->decrypt( $encrypted ) );
		$this->assertSame( '', $crypto->decrypt( substr( $encrypted, 0, -4 ) . 'AAAA' ) );
		$this->assertSame( '', $crypto->decrypt( 'plain' ) );
	}

	public function test_secret_is_encrypted_and_blank_keeps_saved_value(): void {
		$settings = new Settings( new Crypto() );

		$settings->update(
			[
				'client_id'     => ' abc ',
				'client_secret' => 'secret-1',
				'board_id'      => '12',
			]
		);

		$this->assertSame( 'abc', $settings->get( 'client_id' ) );
		$this->assertSame( 12, $settings->get( 'board_id' ) );
		$this->assertStringNotContainsString( 'secret-1', $this->options[ Settings::OPTION ]['client_secret'] );
		$this->assertSame( 'secret-1', $settings->client_secret() );

		$settings->update( [ 'client_secret' => '' ] );

		$this->assertSame( 'secret-1', $settings->client_secret() );
	}

	private function settings_with_constants( string $id, string $secret ): Settings {
		return new class( new Crypto(), [ $id, $secret ] ) extends Settings {
			public function __construct( Crypto $crypto, private array $constants ) {
				parent::__construct( $crypto );
			}

			protected function constant_credentials(): array {
				return $this->constants;
			}
		};
	}

	public function test_constant_credentials_beat_saved_ones(): void {
		$settings = $this->settings_with_constants( 'const-id', 'const-secret' );
		$settings->update(
			[
				'client_id'     => 'db-id',
				'client_secret' => 'db-secret',
			]
		);

		$this->assertSame(
			[
				'client_id'     => 'const-id',
				'client_secret' => 'const-secret',
				'source'        => 'constant',
			],
			$settings->credentials()
		);
	}

	public function test_partial_constants_fall_back_to_saved_credentials_without_mixing(): void {
		$settings = $this->settings_with_constants( 'const-id', '' );

		$this->assertSame( '', $settings->credentials()['source'] );
		$this->assertSame( '', $settings->credentials()['client_id'] );

		$settings->update(
			[
				'client_id'     => 'db-id',
				'client_secret' => 'db-secret',
			]
		);

		$this->assertSame(
			[
				'client_id'     => 'db-id',
				'client_secret' => 'db-secret',
				'source'        => 'settings',
			],
			$settings->credentials()
		);
	}

	public function test_tokens_are_stored_encrypted(): void {
		$settings = new Settings( new Crypto() );

		$this->assertFalse( $settings->is_connected() );

		$settings->save_tokens( [ 'refresh_token' => 'rt' ] );

		$this->assertStringNotContainsString( 'rt', (string) $this->options[ Settings::TOKENS_OPTION ] );
		$this->assertSame( 'rt', $settings->tokens()['refresh_token'] );
		$this->assertTrue( $settings->is_connected() );

		$settings->clear_tokens();

		$this->assertFalse( $settings->is_connected() );
	}
}
