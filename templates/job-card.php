<?php
/**
 * One job card.
 *
 * Override by copying to yourtheme/wp-jobadder/job-card.php.
 * The "View details" button needs the data-wpja-job attribute to open the modal.
 *
 * @package WPJobAdder
 *
 * @var array $args {
 *     @type array  $job      Mapped job, with apply_url.
 *     @type string $modal_id ID of the details dialog.
 * }
 */

defined( 'ABSPATH' ) || exit;

$wpja_job      = $args['job'];
$wpja_title_id = $args['modal_id'] . '-job-' . $wpja_job['id'];
?>
<li class="wpja-job">
	<article class="wpja-job__inner" aria-labelledby="<?php echo esc_attr( $wpja_title_id ); ?>">
		<h3 class="wpja-job__title" id="<?php echo esc_attr( $wpja_title_id ); ?>"><?php echo esc_html( $wpja_job['title'] ); ?></h3>

		<?php if ( $wpja_job['location'] || $wpja_job['work_type'] ) : ?>
			<ul class="wpja-job__meta">
				<?php if ( $wpja_job['location'] ) : ?>
					<li class="wpja-job__location"><?php echo esc_html( $wpja_job['location'] ); ?></li>
				<?php endif; ?>
				<?php if ( $wpja_job['work_type'] ) : ?>
					<li class="wpja-job__work-type"><?php echo esc_html( $wpja_job['work_type'] ); ?></li>
				<?php endif; ?>
			</ul>
		<?php endif; ?>

		<?php if ( $wpja_job['excerpt'] ) : ?>
			<p class="wpja-job__excerpt"><?php echo esc_html( $wpja_job['excerpt'] ); ?></p>
		<?php endif; ?>

		<div class="wpja-job__actions">
			<button
				type="button"
				class="wpja-job__details wp-element-button"
				data-wpja-job="<?php echo esc_attr( (string) $wpja_job['id'] ); ?>"
				aria-haspopup="dialog"
				aria-controls="<?php echo esc_attr( $args['modal_id'] ); ?>"
			>
				<?php esc_html_e( 'View details', 'wp-jobadder' ); ?><span class="wpja-sr-only">: <?php echo esc_html( $wpja_job['title'] ); ?></span>
			</button>
			<?php if ( ! empty( $wpja_job['apply_url'] ) ) : ?>
				<a class="wpja-job__apply wp-element-button" href="<?php echo esc_url( $wpja_job['apply_url'] ); ?>">
					<?php esc_html_e( 'Apply', 'wp-jobadder' ); ?><span class="wpja-sr-only"> <?php echo esc_html( $wpja_job['title'] ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	</article>
</li>
