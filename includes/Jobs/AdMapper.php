<?php
/**
 * Maps raw JobAdder ads to a flat view model.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Jobs;

/**
 * Turns a JobAdder job board ad into the fields the templates use.
 *
 * Location, work type and salary are read from top-level keys when present, otherwise from
 * the ad's portal fields (matched by field name), since boards store them differently.
 */
class AdMapper {

	private const EXCERPT_WORDS = 30;

	/**
	 * Map one ad.
	 *
	 * @param array $ad Raw ad from the API.
	 * @return array{id: int, title: string, reference: string, excerpt: string, bullet_points: string[], description: string, location: string, work_type: string, salary: string, posted_at: string, expires_at: string}
	 */
	public static function map( array $ad ): array {
		$description = (string) ( $ad['description'] ?? '' );
		$excerpt     = trim( wp_strip_all_tags( (string) ( $ad['summary'] ?? '' ) ) );

		if ( '' === $excerpt && '' !== $description ) {
			$excerpt = wp_trim_words( wp_strip_all_tags( $description ), self::EXCERPT_WORDS, '…' );
		}

		$bullets = array_map( 'strval', array_filter( (array) ( $ad['bulletPoints'] ?? [] ), 'is_scalar' ) );

		return [
			'id'            => (int) ( $ad['adId'] ?? 0 ),
			'title'         => (string) ( $ad['title'] ?? '' ),
			'reference'     => (string) ( $ad['reference'] ?? '' ),
			'excerpt'       => $excerpt,
			'bullet_points' => array_values( array_filter( array_map( 'trim', $bullets ), 'strlen' ) ),
			'description'   => $description,
			'location'      => self::field( $ad, 'location', '/location/i' ),
			'work_type'     => self::field( $ad, 'workType', '/work\s*type/i' ),
			'salary'        => self::salary( $ad ),
			'posted_at'     => (string) ( $ad['postedAt'] ?? '' ),
			'expires_at'    => (string) ( $ad['expiresAt'] ?? '' ),
		];
	}

	/**
	 * Whether a mapped job's expiry date has passed.
	 *
	 * @param array    $job Mapped job.
	 * @param int|null $now Current timestamp, for tests.
	 */
	public static function is_expired( array $job, ?int $now = null ): bool {
		if ( empty( $job['expires_at'] ) ) {
			return false;
		}

		$expires = strtotime( (string) $job['expires_at'] );

		return false !== $expires && $expires < ( $now ?? time() );
	}

	/**
	 * Read a value from a top-level key, or from the portal field whose name matches.
	 *
	 * @param array  $ad      Raw ad.
	 * @param string $key     Top-level key.
	 * @param string $pattern Regex for the portal field name.
	 */
	private static function field( array $ad, string $key, string $pattern ): string {
		if ( isset( $ad[ $key ] ) ) {
			$value = self::value( $ad[ $key ] );

			if ( '' !== $value ) {
				return $value;
			}
		}

		foreach ( (array) ( $ad['portal']['fields'] ?? [] ) as $field ) {
			if ( ! is_array( $field ) || ! preg_match( $pattern, (string) ( $field['fieldName'] ?? '' ) ) ) {
				continue;
			}

			$parts = [ self::value( $field['value'] ?? '' ) ];

			// Nested fields, such as a location's area.
			foreach ( (array) ( $field['fields'] ?? [] ) as $child ) {
				if ( is_array( $child ) ) {
					$parts[] = self::value( $child['value'] ?? '' );
				}
			}

			$value = implode( ', ', array_filter( $parts, 'strlen' ) );

			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Format a salary object such as { rateLow, rateHigh, currency, ratePer }.
	 *
	 * @param array $ad Raw ad.
	 */
	private static function salary( array $ad ): string {
		$salary = $ad['salary'] ?? null;

		if ( is_array( $salary ) ) {
			if ( ! empty( $salary['details'] ) && is_string( $salary['details'] ) ) {
				return trim( $salary['details'] );
			}

			$amounts = array_map(
				static fn( $amount ): string => number_format( (float) $amount ),
				array_filter( [ $salary['rateLow'] ?? null, $salary['rateHigh'] ?? null ], 'is_numeric' )
			);
			$amounts = array_values( array_unique( $amounts ) );

			if ( $amounts ) {
				$text = trim( ( $salary['currency'] ?? '' ) . ' ' . implode( ' – ', $amounts ) );

				if ( ! empty( $salary['ratePer'] ) ) {
					/* translators: 1: amount, 2: period such as "year". */
					$text = sprintf( __( '%1$s per %2$s', 'wp-jobadder' ), $text, strtolower( (string) $salary['ratePer'] ) );
				}

				return $text;
			}
		}

		return self::field( $ad, 'salaryDescription', '/salary/i' );
	}

	/**
	 * Flatten a scalar or a { name | value } object to a string.
	 *
	 * @param mixed $value Value.
	 */
	private static function value( $value ): string {
		if ( is_scalar( $value ) ) {
			return trim( (string) $value );
		}

		if ( is_array( $value ) ) {
			foreach ( [ 'name', 'value', 'description' ] as $key ) {
				if ( isset( $value[ $key ] ) && is_scalar( $value[ $key ] ) ) {
					return trim( (string) $value[ $key ] );
				}
			}
		}

		return '';
	}
}
