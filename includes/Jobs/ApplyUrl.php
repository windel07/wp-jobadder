<?php
/**
 * Builds links to the application page.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Jobs;

use WPJobAdder\Settings;

/**
 * Links a job to the application page with its ad ID in the query string.
 */
class ApplyUrl {

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings store.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * The query string parameter that carries the ad ID.
	 */
	public static function query_var(): string {
		/**
		 * Filters the query string parameter name for the job ID on the application page.
		 *
		 * @param string $name Default "job_id".
		 */
		return (string) apply_filters( 'wpja_job_query_var', 'job_id' );
	}

	/**
	 * The application URL for a job, or '' when no application page is set.
	 *
	 * @param int $ad_id JobAdder ad ID.
	 */
	public function for_job( int $ad_id ): string {
		$page_id = (int) $this->settings->get( 'apply_page_id' );
		$link    = $page_id > 0 ? get_permalink( $page_id ) : false;

		if ( ! $link ) {
			return '';
		}

		return add_query_arg( self::query_var(), $ad_id, $link );
	}
}
