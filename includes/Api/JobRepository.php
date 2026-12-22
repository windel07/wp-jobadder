<?php
/**
 * Cached access to job board ads.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Api;

use WP_Error;
use WPJobAdder\Settings;

/**
 * Fetches ads for the configured job board and caches them in transients.
 *
 * Every successful response is also kept as a "last good" copy for a day, which is served
 * when the API is unavailable.
 */
class JobRepository {

	public const VERSION_OPTION = 'wpja_cache_version';

	private const PAGE_SIZE      = 100;
	private const MAX_PAGES      = 10;
	private const FAILURE_TTL    = 60;
	private const LAST_GOOD_PREF = 'wpja_cache_lg_';

	/**
	 * Constructor.
	 *
	 * @param Client   $client   API client.
	 * @param Settings $settings Settings store.
	 */
	public function __construct( private Client $client, private Settings $settings ) {}

	/**
	 * All ads on the configured board, newest first. Never throws; returns [] when nothing is available.
	 *
	 * @return array[] Raw ad arrays from the API.
	 */
	public function list_ads(): array {
		$board = (int) $this->settings->get( 'board_id' );

		if ( $board <= 0 ) {
			return [];
		}

		$key    = $this->key( "ads_{$board}" );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$ads = $this->fetch_all( $board );

		if ( is_wp_error( $ads ) ) {
			$last = get_transient( self::LAST_GOOD_PREF . "ads_{$board}" );
			$last = is_array( $last ) ? $last : [];

			// Don't hit a failing API on every page view.
			set_transient( $key, $last, self::FAILURE_TTL );

			return $last;
		}

		usort(
			$ads,
			static fn( array $a, array $b ): int => strcmp( (string) ( $b['postedAt'] ?? '' ), (string) ( $a['postedAt'] ?? '' ) )
		);

		set_transient( $key, $ads, $this->ttl() );
		set_transient( self::LAST_GOOD_PREF . "ads_{$board}", $ads, DAY_IN_SECONDS );

		return $ads;
	}

	/**
	 * One ad with its full description, or null if it isn't on the board.
	 *
	 * Only ads in the board listing are looked up, so arbitrary IDs never reach the API.
	 *
	 * @param int $ad_id JobAdder ad ID.
	 */
	public function get_ad( int $ad_id ): ?array {
		$board   = (int) $this->settings->get( 'board_id' );
		$summary = $this->find_in_list( $ad_id );

		if ( $board <= 0 || null === $summary ) {
			return null;
		}

		$key    = $this->key( "ad_{$board}_{$ad_id}" );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$ad = $this->client->get( "/jobboards/{$board}/ads/{$ad_id}" );

		if ( is_wp_error( $ad ) ) {
			$last = get_transient( self::LAST_GOOD_PREF . "ad_{$board}_{$ad_id}" );

			return is_array( $last ) ? $last : $summary;
		}

		set_transient( $key, $ad, $this->ttl() );
		set_transient( self::LAST_GOOD_PREF . "ad_{$board}_{$ad_id}", $ad, DAY_IN_SECONDS );

		return $ad;
	}

	/**
	 * The account's job boards.
	 *
	 * @return array{id: int, name: string}[]|WP_Error
	 */
	public function boards() {
		$response = $this->client->get( '/jobboards' );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$boards = [];

		foreach ( (array) ( $response['items'] ?? [] ) as $board ) {
			if ( is_array( $board ) && isset( $board['boardId'] ) ) {
				$boards[] = [
					'id'   => (int) $board['boardId'],
					'name' => (string) ( $board['name'] ?? $board['boardId'] ),
				];
			}
		}

		return $boards;
	}

	/**
	 * Invalidate every cached response. Last-good copies are kept as the outage fallback.
	 */
	public function clear_cache(): void {
		update_option( self::VERSION_OPTION, (int) get_option( self::VERSION_OPTION, 1 ) + 1, false );
	}

	/**
	 * Fetch every page of ads.
	 *
	 * @param int $board Board ID.
	 * @return array[]|WP_Error
	 */
	private function fetch_all( int $board ) {
		$ads    = [];
		$offset = 0;

		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$response = $this->client->get(
				"/jobboards/{$board}/ads",
				[
					'offset' => $offset,
					'limit'  => self::PAGE_SIZE,
				]
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$items = array_values( array_filter( (array) ( $response['items'] ?? [] ), 'is_array' ) );
			$ads   = array_merge( $ads, $items );
			$total = (int) ( $response['totalCount'] ?? count( $ads ) );

			$offset += count( $items );

			if ( ! $items || $offset >= $total ) {
				break;
			}
		}

		return $ads;
	}

	/**
	 * Find an ad in the cached board listing.
	 *
	 * @param int $ad_id Ad ID.
	 */
	private function find_in_list( int $ad_id ): ?array {
		foreach ( $this->list_ads() as $ad ) {
			if ( (int) ( $ad['adId'] ?? 0 ) === $ad_id ) {
				return $ad;
			}
		}

		return null;
	}

	/**
	 * Versioned transient key.
	 *
	 * @param string $suffix Key suffix.
	 */
	private function key( string $suffix ): string {
		return 'wpja_cache_' . (int) get_option( self::VERSION_OPTION, 1 ) . '_' . $suffix;
	}

	/**
	 * Cache lifetime in seconds.
	 */
	private function ttl(): int {
		/**
		 * Filters how long JobAdder responses are cached, in seconds.
		 *
		 * @param int $ttl Default 15 minutes.
		 */
		return max( 60, (int) apply_filters( 'wpja_cache_ttl', 15 * MINUTE_IN_SECONDS ) );
	}
}
