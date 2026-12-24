<?php
/**
 * Job details dialog. Its body is filled by the frontend script when a card's
 * "View details" button is clicked.
 *
 * Override by copying to yourtheme/wp-jobadder/job-modal.php. Keep the
 * wpja-modal, wpja-modal__body and data-wpja-close hooks.
 *
 * @package WPJobAdder
 *
 * @var array $args {
 *     @type string $modal_id Dialog ID.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="wpja-modal" id="<?php echo esc_attr( $args['modal_id'] ); ?>" aria-labelledby="<?php echo esc_attr( $args['modal_id'] . '-title' ); ?>">
	<div class="wpja-modal__inner">
		<button type="button" class="wpja-modal__close" data-wpja-close aria-label="<?php esc_attr_e( 'Close', 'wp-jobadder' ); ?>">
			<span aria-hidden="true">&times;</span>
		</button>
		<div class="wpja-modal__body" aria-live="polite"></div>
	</div>
</dialog>
