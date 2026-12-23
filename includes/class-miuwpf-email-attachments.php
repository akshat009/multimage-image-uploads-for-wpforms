<?php
/**
 * Collects uploaded file paths during processing and attaches them
 * to WPForms notification emails.
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attaches the images of a submission to the WPForms notification emails.
 */
final class MIUWPF_Email_Attachments {

	/**
	 * Collected file paths, keyed by field ID.
	 *
	 * @var array
	 */
	private $paths = array();

	/**
	 * Attach WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_filter( 'wpforms_entry_email_atts', array( $this, 'filter_email' ), 10, 4 );
	}

	/**
	 * Collect final file paths for a field.
	 *
	 * @param int      $field_id Field ID.
	 * @param string[] $paths    Absolute file paths.
	 *
	 * @return void
	 */
	public function collect( $field_id, array $paths ) {
		$this->paths[ absint( $field_id ) ] = $paths;
	}

	/**
	 * Add collected files to the notification email.
	 *
	 * @param array $email     Email settings.
	 * @param array $fields    Entry fields.
	 * @param array $entry     Entry data.
	 * @param array $form_data Form data.
	 *
	 * @return array
	 */
	public function filter_email( $email, $fields, $entry, $form_data ) {

		if ( empty( $this->paths ) ) {
			return $email;
		}

		$attachments = array();

		foreach ( $this->paths as $field_paths ) {
			$attachments = array_merge( $attachments, $field_paths );
		}

		/**
		 * Filters the image files attached to the notification email.
		 *
		 * Return different paths (e.g. one ZIP file) or an empty array to attach nothing.
		 *
		 * @since 2.0.0
		 *
		 * @param string[] $attachments Absolute file paths.
		 * @param array    $email       WPForms email settings.
		 * @param array    $form_data   WPForms form data.
		 */
		$attachments = apply_filters( 'miuwpf_email_attachments', $attachments, $email, $form_data );
		$attachments = is_array( $attachments ) ? array_values( array_filter( $attachments, 'is_string' ) ) : array();

		if ( ! empty( $attachments ) ) {
			$existing             = ! empty( $email['attachments'] ) ? (array) $email['attachments'] : array();
			$email['attachments'] = array_merge( $existing, $attachments );
		}

		return $email;
	}
}
