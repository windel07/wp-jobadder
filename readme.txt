=== WP JobAdder ===
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shows JobAdder job board ads on any page and attaches the job to Gravity Forms applications.

== Description ==

* `[jobadder_jobs]` lists the ads on the job board chosen in Settings → JobAdder, newest first. Optional `limit` attribute, for example `[jobadder_jobs limit="5"]`.
* Each card shows the title, location, work type and excerpt. "View details" opens a modal with the full ad; "Apply" goes to the application page with `?job_id={adId}`.
* Responses are cached for 15 minutes. If JobAdder is unreachable, the last successful copy (up to a day old) is shown.
* Gravity Forms: submissions of the chosen application form are blocked unless the job is on the board and not expired. The job is saved as entry meta (title, ad ID, reference, location, application URL).

= Gravity Forms extras =

* Hidden fields with "Allow field to be populated dynamically" and a parameter name of `job_id`, `job_title` or `job_reference` are filled automatically.
* Merge tags: `{jobadder:title}`, `{jobadder:reference}`, `{jobadder:location}`, `{jobadder:id}`.
* `[jobadder_job field="title"]` prints a field of the current job on the application page (`id`, `title`, `reference`, `location`, `work_type`, `salary`).

= Templates =

Copy any file from the plugin's `templates/` folder to `yourtheme/wp-jobadder/` to override it.

= Hooks =

* `wpja_cache_ttl` (int seconds) — cache lifetime.
* `wpja_job_query_var` (string) — query string name for the job ID, default `job_id`.
* `wpja_empty_message` (string) — text shown when there are no jobs.
* `wpja_require_job` (bool, $form) — return false to allow applications without a job.
* `wpja_template` (string $file, $name, $args) — template path.
* `wpja_after_entry_attached` (action: $entry, $job, $form) — after a job is attached to an entry.

== Installation ==

1. In the JobAdder developer portal, register an app and add the Redirect URI shown on Settings → JobAdder.
2. Enter the Client ID and Client Secret, save, then click "Connect to JobAdder".
3. Choose the job board, the application page and the Gravity Forms application form.
4. Add `[jobadder_jobs]` to a page.

== Development ==

* `composer install`, `composer test` (PHPUnit + Brain Monkey), `composer lint` (WordPress Coding Standards).
* `npm install`, `npm run build`, `npm run test:unit` (Vitest), `npm run lint`.
* `npm run plugin-zip` builds an installable zip.
