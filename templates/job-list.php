<?php
/**
 * Job list.
 *
 * Override by copying to yourtheme/wp-jobadder/job-list.php.
 *
 * @package WPJobAdder
 *
 * @var array $args {
 *     @type array[] $jobs     Mapped jobs.
 *     @type string  $modal_id ID of this list's details dialog.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wpja-jobs">
	<?php if ( empty( $args['jobs'] ) ) : ?>
		<p class="wpja-jobs__empty">
			<?php
			/**
			 * Filters the message shown when there are no jobs.
			 *
			 * @param string $message Message text.
			 */
			echo esc_html( apply_filters( 'wpja_empty_message', __( 'No jobs are available right now. Please check back soon.', 'wp-jobadder' ) ) );
			?>
		</p>
	<?php else : ?>
		<ul class="wpja-jobs__list">
			<?php
			// Each card is escaped inside its template.
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
			foreach ( $args['jobs'] as $wpja_job ) {
				echo \WPJobAdder\Frontend\Templates::render(
					'job-card',
					[
						'job'      => $wpja_job,
						'modal_id' => $args['modal_id'],
					]
				);
			}
			// phpcs:enable
			?>
		</ul>
		<?php
		// Escaped inside the template.
		echo \WPJobAdder\Frontend\Templates::render( 'job-modal', [ 'modal_id' => $args['modal_id'] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
	<?php endif; ?>
</div>
