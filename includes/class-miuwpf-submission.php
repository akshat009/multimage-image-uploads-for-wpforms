<?php
/**
 * Collects the images saved during one form submission and announces them when it completes.
 *
 * @package MIUWPF
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-request collector behind the miuwpf_submission_complete action.
 *
 * Fields are formatted one by one, but an extension (e.g. a gallery) wants
 * every saved image of the submission at once, after WPForms has finished.
 */
final class MIUWPF_Submission {

	/**
	 * Saved images keyed by field ID; each is an array of 'url'/'file' arrays.
	 *
	 * @var array
	 */
	private array $results = array();

	/**
	 * Attach WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wpforms_process_complete', array( $this, 'complete' ), 10, 4 );
	}

	/**
	 * Record the images saved for one field.
	 *
	 * @param int   $field_id Field ID.
	 * @param array $results  Saved images, each with 'url' and 'file'.
	 *
	 * @return void
	 */
	public function collect( $field_id, array $results ): void {
		$this->results[ absint( $field_id ) ] = $results;
	}

	/**
	 * Announce the submission's images once WPForms has finished processing.
	 *
	 * @param array $fields    Processed fields.
	 * @param array $entry     Raw entry data.
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Entry ID (0 in WPForms Lite, which stores no entries).
	 *
	 * @return void
	 */
	public function complete( $fields, $entry, $form_data, $entry_id = 0 ): void {

		$results = array_filter( $this->results );

		// Reset first, so a second submission in the same request starts clean.
		$this->results = array();

		if ( empty( $results ) ) {
			return;
		}

		/**
		 * Fires after a form submission with at least one saved image completed.
		 *
		 * @since 2.0.0
		 *
		 * @param array $field_results Saved images keyed by field ID; each image has 'url' and 'file'.
		 * @param array $fields        WPForms processed fields.
		 * @param array $entry         WPForms raw entry data.
		 * @param array $form_data     WPForms form data.
		 */
		do_action( 'miuwpf_submission_complete', $results, $fields, $entry, $form_data );
	}
}
