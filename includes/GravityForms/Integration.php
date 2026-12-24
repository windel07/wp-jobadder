<?php
/**
 * Gravity Forms integration for the application form.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\GravityForms;

use WPJobAdder\Api\JobRepository;
use WPJobAdder\Jobs\AdMapper;
use WPJobAdder\Jobs\ApplyUrl;
use WPJobAdder\Settings;

/**
 * Attaches the JobAdder job from the ?job_id= query string to submissions of the
 * application form chosen in settings.
 *
 * - Adds a hidden wpja_job_id input so the ID survives the POST.
 * - Blocks submission when the job is missing, expired or not on the board.
 * - Fills hidden fields whose parameter name is job_id, job_title or job_reference.
 * - Saves the job as entry meta (shown in the Entries list and exports).
 * - Provides {jobadder:...} merge tags and the [jobadder_job] shortcode.
 */
class Integration {

	public const INPUT = 'wpja_job_id';

	/**
	 * Mapped job fields by hidden field parameter name.
	 */
	private const PARAMETERS = [
		'job_id'        => 'id',
		'job_title'     => 'title',
		'job_reference' => 'reference',
	];

	/**
	 * Mapped job fields by entry meta key.
	 */
	private const META = [
		'jobadder_ad_id'     => 'id',
		'jobadder_job_title' => 'title',
		'jobadder_reference' => 'reference',
		'jobadder_location'  => 'location',
		'jobadder_job_url'   => 'apply_url',
	];

	/**
	 * Fields available to the merge tag and shortcode.
	 */
	private const PUBLIC_FIELDS = [ 'id', 'title', 'reference', 'location', 'work_type', 'salary' ];

	/**
	 * The job for this request, once resolved.
	 *
	 * @var array|null
	 */
	private ?array $job = null;

	/**
	 * Whether $job has been resolved.
	 *
	 * @var bool
	 */
	private bool $resolved = false;

	/**
	 * Validation error for the current submission.
	 *
	 * @var string
	 */
	private string $error = '';

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings Settings store.
	 * @param JobRepository $repo     Job source.
	 * @param ApplyUrl      $apply    Application link builder.
	 */
	public function __construct( private Settings $settings, private JobRepository $repo, private ApplyUrl $apply ) {}

	/**
	 * Register hooks. They only fire when Gravity Forms is active.
	 */
	public function register(): void {
		add_filter( 'gform_form_tag', [ $this, 'add_job_input' ], 10, 2 );
		add_filter( 'gform_validation', [ $this, 'validate' ] );
		add_filter( 'gform_validation_message', [ $this, 'validation_message' ], 10, 2 );
		add_action( 'gform_pre_submission', [ $this, 'pre_submission' ] );
		add_filter( 'gform_field_value', [ $this, 'field_value' ], 10, 3 );
		add_filter( 'gform_entry_meta', [ $this, 'entry_meta' ], 10, 2 );
		add_action( 'gform_entry_created', [ $this, 'entry_created' ], 10, 2 );
		add_filter( 'gform_custom_merge_tags', [ $this, 'custom_merge_tags' ], 10, 2 );
		add_filter( 'gform_replace_merge_tags', [ $this, 'replace_merge_tags' ], 10, 7 );
		add_shortcode( 'jobadder_job', [ $this, 'job_shortcode' ] );
	}

	/**
	 * Whether a form is the configured application form.
	 *
	 * @param array|int $form Form array or ID.
	 */
	public function applies( $form ): bool {
		$form_id = is_array( $form ) ? (int) ( $form['id'] ?? 0 ) : (int) $form;
		$target  = (int) $this->settings->get( 'form_id' );

		return $target > 0 && $form_id === $target;
	}

	/**
	 * The ad ID from the submission or the query string.
	 */
	public function job_id_from_request(): int {
		// Read-only lookup; the ID is validated against the job board before use.
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_POST[ self::INPUT ] ) ) {
			return absint( wp_unslash( $_POST[ self::INPUT ] ) );
		}

		$var = ApplyUrl::query_var();

		if ( isset( $_GET[ $var ] ) ) {
			return absint( wp_unslash( $_GET[ $var ] ) );
		}
		// phpcs:enable

		return 0;
	}

	/**
	 * The current, unexpired job, or null.
	 */
	public function current_job(): ?array {
		if ( $this->resolved ) {
			return $this->job;
		}

		$this->resolved = true;
		$ad_id          = $this->job_id_from_request();
		$ad             = $ad_id > 0 ? $this->repo->get_ad( $ad_id ) : null;

		if ( null === $ad ) {
			return null;
		}

		$job = AdMapper::map( $ad );

		if ( AdMapper::is_expired( $job ) ) {
			return null;
		}

		$job['apply_url'] = $this->apply->for_job( $job['id'] );
		$this->job        = $job;

		return $this->job;
	}

	/**
	 * Add the hidden job ID input to the application form.
	 *
	 * @param string $form_tag Opening form tag.
	 * @param array  $form     Form.
	 */
	public function add_job_input( $form_tag, $form ) {
		if ( ! $this->applies( $form ) ) {
			return $form_tag;
		}

		$ad_id = $this->job_id_from_request();

		return $form_tag . sprintf(
			'<input type="hidden" name="%s" value="%s" />',
			esc_attr( self::INPUT ),
			esc_attr( $ad_id > 0 ? (string) $ad_id : '' )
		);
	}

	/**
	 * Block submissions without a valid job.
	 *
	 * @param array $result Validation result with "is_valid" and "form".
	 */
	public function validate( $result ) {
		$form = $result['form'] ?? [];

		if ( ! $this->applies( $form ) || null !== $this->current_job() ) {
			return $result;
		}

		/**
		 * Filters whether the application form requires a valid job.
		 *
		 * @param bool  $required Default true.
		 * @param array $form     Form.
		 */
		if ( ! apply_filters( 'wpja_require_job', true, $form ) ) {
			return $result;
		}

		$this->error        = __( 'This job is no longer available. Please choose a job from the job listings.', 'wp-jobadder' );
		$result['is_valid'] = false;

		return $result;
	}

	/**
	 * Replace the validation message with the job error.
	 *
	 * @param string $message Validation message HTML.
	 * @param array  $form    Form.
	 */
	public function validation_message( $message, $form ) {
		if ( '' === $this->error || ! $this->applies( $form ) ) {
			return $message;
		}

		return sprintf(
			'<div class="gform_validation_errors"><h2 class="gform_submission_error">%s</h2></div>',
			esc_html( $this->error )
		);
	}

	/**
	 * Fill hidden job fields with trusted values before the entry is saved.
	 *
	 * @param array $form Form.
	 */
	public function pre_submission( $form ): void {
		$job = $this->applies( $form ) ? $this->current_job() : null;

		if ( null === $job ) {
			return;
		}

		foreach ( (array) ( $form['fields'] ?? [] ) as $field ) {
			$value = $this->parameter_value( (string) $this->prop( $field, 'inputName' ), $job );

			if ( null !== $value ) {
				$_POST[ 'input_' . $this->prop( $field, 'id' ) ] = $value;
			}
		}
	}

	/**
	 * Prefill hidden job fields when the form is shown.
	 *
	 * @param mixed  $value Default value.
	 * @param object $field Field.
	 * @param string $name  Parameter name.
	 * @return mixed
	 */
	public function field_value( $value, $field, $name ) {
		if ( ! isset( self::PARAMETERS[ $name ] ) || ! $this->applies( (int) $this->prop( $field, 'formId' ) ) ) {
			return $value;
		}

		$job = $this->current_job();

		return null === $job ? $value : $this->parameter_value( $name, $job );
	}

	/**
	 * Register the job entry meta for the application form.
	 *
	 * @param array $entry_meta Entry meta definitions.
	 * @param int   $form_id    Form ID.
	 */
	public function entry_meta( $entry_meta, $form_id ) {
		if ( ! $this->applies( (int) $form_id ) ) {
			return $entry_meta;
		}

		$labels = [
			'jobadder_ad_id'     => __( 'JobAdder ad ID', 'wp-jobadder' ),
			'jobadder_job_title' => __( 'Job title', 'wp-jobadder' ),
			'jobadder_reference' => __( 'Job reference', 'wp-jobadder' ),
			'jobadder_location'  => __( 'Job location', 'wp-jobadder' ),
			'jobadder_job_url'   => __( 'Job application URL', 'wp-jobadder' ),
		];

		foreach ( $labels as $key => $label ) {
			$entry_meta[ $key ] = [
				'label'                      => $label,
				'is_numeric'                 => 'jobadder_ad_id' === $key,
				'is_default_column'          => 'jobadder_job_title' === $key,
				'update_entry_meta_callback' => [ $this, 'meta_value' ],
				'filter'                     => [ 'operators' => [ 'is', 'isnot', 'contains' ] ],
			];
		}

		return $entry_meta;
	}

	/**
	 * Value saved for an entry meta key when the entry is created.
	 *
	 * @param string $key   Meta key.
	 * @param array  $entry Entry.
	 * @param array  $form  Form.
	 * @return string|int
	 */
	public function meta_value( $key, $entry, $form ) {
		$job = $this->applies( $form ) ? $this->current_job() : null;

		if ( null === $job || ! isset( self::META[ $key ] ) ) {
			return '';
		}

		return $job[ self::META[ $key ] ];
	}

	/**
	 * Let other code act on the attached job, for example to push the application to JobAdder.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public function entry_created( $entry, $form ): void {
		$job = $this->applies( $form ) ? $this->current_job() : null;

		if ( null === $job ) {
			return;
		}

		/**
		 * Fires after a JobAdder job has been attached to an application entry.
		 *
		 * @param array $entry Gravity Forms entry.
		 * @param array $job   Mapped job.
		 * @param array $form  Form.
		 */
		do_action( 'wpja_after_entry_attached', $entry, $job, $form );
	}

	/**
	 * Add the job merge tags to the merge tag picker.
	 *
	 * @param array $merge_tags Custom merge tags.
	 * @param int   $form_id    Form ID.
	 */
	public function custom_merge_tags( $merge_tags, $form_id ) {
		if ( ! $this->applies( (int) $form_id ) ) {
			return $merge_tags;
		}

		$merge_tags[] = [
			'label' => __( 'JobAdder job title', 'wp-jobadder' ),
			'tag'   => '{jobadder:title}',
		];
		$merge_tags[] = [
			'label' => __( 'JobAdder job reference', 'wp-jobadder' ),
			'tag'   => '{jobadder:reference}',
		];
		$merge_tags[] = [
			'label' => __( 'JobAdder job location', 'wp-jobadder' ),
			'tag'   => '{jobadder:location}',
		];
		$merge_tags[] = [
			'label' => __( 'JobAdder ad ID', 'wp-jobadder' ),
			'tag'   => '{jobadder:id}',
		];

		return $merge_tags;
	}

	/**
	 * Replace {jobadder:field} merge tags, from entry meta when there's an entry.
	 *
	 * @param string $text       Text.
	 * @param array  $form       Form.
	 * @param array  $entry      Entry.
	 * @param bool   $url_encode Whether to URL-encode values.
	 * @param bool   $esc_html   Whether to escape values.
	 * @return string
	 */
	public function replace_merge_tags( $text, $form, $entry, $url_encode = false, $esc_html = false ) {
		if ( ! is_string( $text ) || false === strpos( $text, '{jobadder:' ) ) {
			return $text;
		}

		return (string) preg_replace_callback(
			'/\{jobadder:(' . implode( '|', self::PUBLIC_FIELDS ) . ')\}/',
			function ( array $matches ) use ( $entry, $url_encode, $esc_html ): string {
				$value = $this->entry_value( $matches[1], is_array( $entry ) ? $entry : [] );

				if ( $url_encode ) {
					$value = rawurlencode( $value );
				}

				return $esc_html ? esc_html( $value ) : $value;
			},
			$text
		);
	}

	/**
	 * [jobadder_job field="title"] — a field of the job in the query string.
	 *
	 * @param array|string $atts Attributes.
	 */
	public function job_shortcode( $atts ): string {
		$atts  = shortcode_atts( [ 'field' => 'title' ], $atts, 'jobadder_job' );
		$field = (string) $atts['field'];
		$job   = $this->current_job();

		if ( null === $job || ! in_array( $field, self::PUBLIC_FIELDS, true ) ) {
			return '';
		}

		return esc_html( (string) $job[ $field ] );
	}

	/**
	 * A job value for a merge tag: saved entry meta first, then the current job.
	 *
	 * @param string $field Public field.
	 * @param array  $entry Entry.
	 */
	private function entry_value( string $field, array $entry ): string {
		$meta_key = array_search( $field, self::META, true );

		if ( false !== $meta_key && ! empty( $entry['id'] ) && function_exists( 'gform_get_meta' ) ) {
			$saved = gform_get_meta( $entry['id'], $meta_key );

			if ( '' !== (string) $saved ) {
				return (string) $saved;
			}
		}

		$job = $this->current_job();

		return null === $job ? '' : (string) $job[ $field ];
	}

	/**
	 * A job value for a hidden field parameter name, or null if the name isn't a job parameter.
	 *
	 * @param string $name Parameter name.
	 * @param array  $job  Mapped job.
	 */
	private function parameter_value( string $name, array $job ): ?string {
		return isset( self::PARAMETERS[ $name ] ) ? (string) $job[ self::PARAMETERS[ $name ] ] : null;
	}

	/**
	 * Read a property from a GF_Field object or field array.
	 *
	 * @param object|array $field Field.
	 * @param string       $name  Property.
	 * @return mixed
	 */
	private function prop( $field, string $name ) {
		return is_array( $field ) ? ( $field[ $name ] ?? null ) : ( $field->$name ?? null );
	}
}
