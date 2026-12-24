<?php
/**
 * Plugin settings and token storage.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder;

use WPJobAdder\Support\Crypto;

/**
 * Reads and writes the plugin's options.
 */
class Settings {

	public const OPTION        = 'wpja_settings';
	public const TOKENS_OPTION = 'wpja_tokens';

	public const DEFAULTS = [
		'client_id'     => '',
		'client_secret' => '',
		'board_id'      => 0,
		'apply_page_id' => 0,
		'form_id'       => 0,
	];

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto Encrypts the client secret and tokens.
	 */
	public function __construct( private Crypto $crypto ) {}

	/**
	 * All stored settings merged over the defaults. The client secret stays encrypted.
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, [] );

		if ( ! is_array( $stored ) ) {
			$stored = [];
		}

		return array_merge( self::DEFAULTS, array_intersect_key( $stored, self::DEFAULTS ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public function get( string $key ) {
		return $this->all()[ $key ] ?? null;
	}

	/**
	 * The decrypted client secret.
	 */
	public function client_secret(): string {
		return $this->crypto->decrypt( (string) $this->get( 'client_secret' ) );
	}

	/**
	 * Whether a client secret has been saved.
	 */
	public function has_client_secret(): bool {
		return '' !== (string) $this->get( 'client_secret' );
	}

	/**
	 * The JobAdder app credentials, from the first source that has both an ID and a secret:
	 * the wp-config.php constants, then the settings screen.
	 *
	 * @return array{client_id: string, client_secret: string, source: string} Source is "constant", "settings" or "" when there are none.
	 */
	public function credentials(): array {
		$sources = [
			'constant' => $this->constant_credentials(),
			'settings' => [ (string) $this->get( 'client_id' ), $this->client_secret() ],
		];

		foreach ( $sources as $source => [ $client_id, $client_secret ] ) {
			if ( '' !== $client_id && '' !== $client_secret ) {
				return compact( 'client_id', 'client_secret', 'source' );
			}
		}

		return [
			'client_id'     => '',
			'client_secret' => '',
			'source'        => '',
		];
	}

	/**
	 * The client ID and secret constants. Empty strings when they aren't defined.
	 *
	 * @return array{0: string, 1: string}
	 */
	protected function constant_credentials(): array {
		return [
			defined( 'WPJA_CLIENT_ID' ) ? trim( (string) WPJA_CLIENT_ID ) : '',
			defined( 'WPJA_CLIENT_SECRET' ) ? trim( (string) WPJA_CLIENT_SECRET ) : '',
		];
	}

	/**
	 * Sanitize and save the given settings. Keys that aren't passed keep their value,
	 * and an empty client secret keeps the saved one.
	 *
	 * @param array $values New values.
	 */
	public function update( array $values ): void {
		$current = $this->all();

		if ( array_key_exists( 'client_id', $values ) ) {
			$current['client_id'] = sanitize_text_field( (string) $values['client_id'] );
		}

		if ( isset( $values['client_secret'] ) ) {
			$secret = (string) preg_replace( '/[\x00-\x20\x7f]/', '', (string) $values['client_secret'] );

			if ( '' !== $secret ) {
				$current['client_secret'] = $this->crypto->encrypt( $secret );
			}
		}

		foreach ( [ 'board_id', 'apply_page_id', 'form_id' ] as $key ) {
			if ( array_key_exists( $key, $values ) ) {
				$current[ $key ] = absint( $values[ $key ] );
			}
		}

		update_option( self::OPTION, $current, false );
	}

	/**
	 * The stored OAuth tokens, or an empty array.
	 *
	 * @param bool $fresh Skip the object cache and read the database.
	 * @return array{access_token?: string, refresh_token?: string, expires_at?: int, api_base?: string}
	 */
	public function tokens( bool $fresh = false ): array {
		if ( $fresh ) {
			wp_cache_delete( self::TOKENS_OPTION, 'options' );
		}

		$raw = get_option( self::TOKENS_OPTION, '' );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return [];
		}

		$data = json_decode( $this->crypto->decrypt( $raw ), true );

		return is_array( $data ) ? $data : [];
	}

	/**
	 * Save OAuth tokens.
	 *
	 * @param array $tokens Tokens.
	 */
	public function save_tokens( array $tokens ): void {
		update_option( self::TOKENS_OPTION, $this->crypto->encrypt( (string) wp_json_encode( $tokens ) ), false );
	}

	/**
	 * Forget the OAuth tokens.
	 */
	public function clear_tokens(): void {
		delete_option( self::TOKENS_OPTION );
	}

	/**
	 * Whether the site holds a usable connection to JobAdder.
	 */
	public function is_connected(): bool {
		$tokens = $this->tokens();

		return ! empty( $tokens['refresh_token'] ) || ! empty( $tokens['access_token'] );
	}
}
