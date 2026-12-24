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
	 * Files for the notification WPForms is sending now.
	 *
	 * @var string[]
	 */
	private $sending = array();

	/**
	 * Form and notification those files belong to ("12:1"), '' when there are none.
	 *
	 * @var string
	 */
	private $target = '';

	/**
	 * Attach WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_filter( 'wpforms_entry_email_atts', array( $this, 'filter_email' ), 10, 5 );
		// WPForms ignores $email['attachments'] and reads the attachments only from this filter.
		add_filter( 'wpforms_emails_send_email_data', array( $this, 'attach' ), 10, 2 );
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
	 * @param array      $email           Email settings.
	 * @param array      $fields          Entry fields.
	 * @param array      $entry           Entry data.
	 * @param array      $form_data       Form data.
	 * @param int|string $notification_id Notification ID.
	 *
	 * @return array
	 */
	public function filter_email( $email, $fields, $entry, $form_data, $notification_id = '' ) {

		// Start empty: a notification must not inherit the files of the previous one.
		$this->sending = array();
		$this->target  = '';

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
			$this->sending        = $attachments;
			$this->target         = self::target( $form_data, $notification_id );
		}

		return $email;
	}

	/**
	 * Hand the files to WPForms just before it sends the notification.
	 *
	 * WPForms sends other emails through the same filter, so the files are
	 * only added to the notification they belong to.
	 *
	 * @since 2.0.1
	 *
	 * @param array  $data   'to', 'subject', 'message', 'headers' and 'attachments'.
	 * @param object $mailer WPForms email object.
	 *
	 * @return array
	 */
	public function attach( $data, $mailer = null ) {

		if ( '' === $this->target || ! is_array( $data ) || ! is_object( $mailer ) ) {
			return $data;
		}

		$form_data       = isset( $mailer->form_data ) ? $mailer->form_data : array();
		$notification_id = isset( $mailer->notification_id ) ? $mailer->notification_id : '';

		if ( self::target( $form_data, $notification_id ) !== $this->target ) {
			return $data;
		}

		$existing = ! empty( $data['attachments'] ) ? $data['attachments'] : array();
		// WordPress also accepts one string with a path per line.
		$existing = is_string( $existing ) ? explode( "\n", str_replace( "\r\n", "\n", $existing ) ) : (array) $existing;

		// A missing file would only cause a mail error; one that is already there is not added twice.
		$data['attachments'] = array_values( array_unique( array_merge( $existing, array_filter( $this->sending, 'is_file' ) ) ) );

		return $data;
	}

	/**
	 * Key of one notification of one form.
	 *
	 * @param array      $form_data       Form data.
	 * @param int|string $notification_id Notification ID.
	 *
	 * @return string '' when the form is unknown.
	 */
	private static function target( $form_data, $notification_id ) {

		$form_id = is_array( $form_data ) && isset( $form_data['id'] ) ? absint( $form_data['id'] ) : 0;

		return $form_id && is_scalar( $notification_id ) ? $form_id . ':' . $notification_id : '';
	}
}
