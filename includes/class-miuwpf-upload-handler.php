<?php
/**
 * AJAX controller for the instant pre-upload endpoint.
 *
 * Single responsibility: turn an HTTP upload request into either a
 * stored token or an error response. Storage is injected via the
 * MIUWPF_Storage contract.
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX endpoint that receives one image, validates it and stores it temporarily.
 */
final class MIUWPF_Upload_Handler {

	/**
	 * AJAX action name.
	 */
	const ACTION = 'miuwpf_upload';

	/**
	 * Nonce action name.
	 */
	const NONCE = 'miuwpf_upload';

	/**
	 * Storage backend.
	 *
	 * @var MIUWPF_Storage
	 */
	private $storage;

	/**
	 * Constructor.
	 *
	 * @param MIUWPF_Storage $storage Storage backend.
	 */
	public function __construct( MIUWPF_Storage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Attach WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Handle the upload request.
	 *
	 * @return void
	 */
	public function handle() {

		check_ajax_referer( self::NONCE, 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Validated below; $_FILES cannot be unslashed.
		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null;

		if (
			empty( $file )
			|| ! isset( $file['error'], $file['tmp_name'], $file['name'], $file['size'] )
			|| UPLOAD_ERR_OK !== (int) $file['error']
			|| ! is_uploaded_file( $file['tmp_name'] )
		) {
			$this->fail( __( 'Upload failed. Please try again.', 'multimage-image-uploads-for-wpforms' ), 400 );
		}

		$result = $this->ingest( $file['tmp_name'], wp_unslash( $file['name'] ) );

		if ( null !== $result['error'] ) {
			$this->fail( $result['error'], $result['status'] );
		}

		wp_send_json_success( array( 'token' => $result['token']->value() ) );
	}

	/**
	 * Validate a file on disk, store it in temp storage and issue its token.
	 *
	 * Everything after the "is this a real PHP upload" gate lives here, so the
	 * AJAX upload and files assembled on the server share one path, and so the
	 * checks can be unit-tested (is_uploaded_file() can't be faked in tests).
	 * The file is moved, not copied.
	 *
	 * @since 2.0.0
	 *
	 * @param string $path Absolute path of the file.
	 * @param string $name Original file name (unsanitized is fine).
	 *
	 * @return array{token: MIUWPF_Token|null, error: string|null, status: int}
	 */
	public function ingest( $path, $name ) {

		$name  = sanitize_file_name( $name );
		$check = MIUWPF_Validator::check_image_file( $path, $name );

		if ( null !== $check['error'] ) {
			return $this->ingest_error( $check['error'], 400 );
		}

		$this->storage->cleanup_stale();

		$name  = '' !== $check['name'] ? $check['name'] : 'image.' . $check['ext'];
		$token = MIUWPF_Token::generate( $name );

		if ( ! $this->storage->store_upload( $path, $token ) ) {
			return $this->ingest_error( __( 'Could not store the file.', 'multimage-image-uploads-for-wpforms' ), 500 );
		}

		/**
		 * Fires after an image passed the checks and was saved to temp storage.
		 *
		 * The file may be processed in place here (e.g. strip EXIF/GPS data).
		 * It is checked again on submit, so size changes are fine.
		 *
		 * @since 2.0.0
		 *
		 * @param string       $path  Absolute path of the stored temp file.
		 * @param MIUWPF_Token $token The file's upload token.
		 */
		do_action( 'miuwpf_after_temp_store', $this->storage->path( $token ), $token );

		return array(
			'token'  => $token,
			'error'  => null,
			'status' => 200,
		);
	}

	/**
	 * Build a failed ingest() result.
	 *
	 * @param string $message Error message.
	 * @param int    $status  HTTP status for the AJAX response.
	 *
	 * @return array{token: null, error: string, status: int}
	 */
	private function ingest_error( $message, $status ) {
		return array(
			'token'  => null,
			'error'  => $message,
			'status' => $status,
		);
	}

	/**
	 * Send a JSON error and stop.
	 *
	 * @param string $message Message.
	 * @param int    $code    HTTP status.
	 *
	 * @return void
	 */
	private function fail( $message, $code ) {
		wp_send_json_error( array( 'message' => esc_html( $message ) ), $code );
	}
}
