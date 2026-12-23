<?php
/**
 * Submission validator for the field.
 *
 * Single responsibility: given a field config and submitted tokens,
 * return the first validation error message or null when valid.
 * Free of WPForms and HTTP concerns, so it is unit-testable.
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Submit-time validation of a field's tokens: required, count, expiry, file type and size.
 */
final class MIUWPF_Validator {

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
	 * Validate submitted tokens against the field configuration.
	 *
	 * @param MIUWPF_Field_Config $config Field configuration.
	 * @param MIUWPF_Token[]      $tokens Submitted tokens.
	 *
	 * @return string|null Error message, or null when valid.
	 */
	public function validate( MIUWPF_Field_Config $config, array $tokens ) {

		if ( $config->is_required() && empty( $tokens ) ) {
			return __( 'Please upload at least one image.', 'multimage-image-uploads-for-wpforms' );
		}

		if ( empty( $tokens ) ) {
			return null;
		}

		if ( count( $tokens ) > $config->max_files() ) {
			return sprintf(
				/* translators: %d: maximum number of images. */
				__( 'You can upload a maximum of %d images.', 'multimage-image-uploads-for-wpforms' ),
				$config->max_files()
			);
		}

		foreach ( $tokens as $token ) {

			if ( ! $this->storage->exists( $token ) ) {
				return __( 'An uploaded image has expired. Please re-upload and submit again.', 'multimage-image-uploads-for-wpforms' );
			}

			if ( ! in_array( $token->extension(), $config->extensions(), true ) ) {
				return sprintf(
					/* translators: %s: comma-separated list of allowed file extensions. */
					__( 'Only these file types are allowed: %s', 'multimage-image-uploads-for-wpforms' ),
					implode( ', ', $config->extensions() )
				);
			}

			if ( $this->storage->size( $token ) > $config->max_bytes() ) {
				return sprintf(
					/* translators: %s: maximum file size in megabytes. */
					__( 'Each image must be under %s MB.', 'multimage-image-uploads-for-wpforms' ),
					$config->max_mb()
				);
			}

			/**
			 * Filters the submit-time check of one stored image.
			 *
			 * Runs after the built-in checks pass. Return an error message to
			 * reject the submission (e.g. image dimensions out of range).
			 *
			 * @since 2.0.0
			 *
			 * @param string|null         $error  Error message, or null when valid.
			 * @param string              $path   Absolute path of the stored temp file.
			 * @param MIUWPF_Field_Config $config Field configuration.
			 */
			$error = apply_filters( 'miuwpf_validate_image', null, $this->storage->path( $token ), $config );

			if ( is_string( $error ) && '' !== $error ) {
				return $error;
			}
		}//end foreach

		return null;
	}

	/**
	 * Check that a file on disk is a real, allowed image within the hard size cap.
	 *
	 * The one place for upload-time file checks, shared by the AJAX upload and
	 * files assembled on the server (e.g. chunked uploads), so the rules can
	 * never drift apart. Static because it needs no storage or field config.
	 *
	 * @since 2.0.0
	 *
	 * @param string $path Absolute path of the file to check.
	 * @param string $name Sanitized original file name (used for the extension check).
	 *
	 * @return array{error: string|null, ext: string, name: string} Error message (null when valid), the detected
	 *                                                       extension, and the file name with its real extension.
	 */
	public static function check_image_file( $path, $name ) {

		$size = is_file( $path ) ? filesize( $path ) : false;

		if ( false === $size ) {
			return array(
				'error' => __( 'Upload failed. Please try again.', 'multimage-image-uploads-for-wpforms' ),
				'ext'   => '',
				'name'  => $name,
			);
		}

		// Read the real size from disk, not the size the browser reported.
		if ( $size > MIUWPF_Field_Config::hard_max_size() ) {
			return array(
				'error' => __( 'File is too large.', 'multimage-image-uploads-for-wpforms' ),
				'ext'   => '',
				'name'  => $name,
			);
		}

		// Content-based type check, not extension trust.
		$check = wp_check_filetype_and_ext( $path, $name );
		$ext   = strtolower( (string) $check['ext'] );

		if (
			! in_array( $ext, MIUWPF_Field_Config::HARD_EXTS, true )
			|| 0 !== strpos( (string) $check['type'], 'image/' )
			|| false === wp_getimagesize( $path )
		) {
			return array(
				'error' => __( 'Only valid images are allowed.', 'multimage-image-uploads-for-wpforms' ),
				'ext'   => $ext,
				'name'  => $name,
			);
		}

		// WordPress gives the name with the real extension when the given one
		// is wrong (e.g. a PNG called photo.jpg), so the saved file matches its content.
		$proper = ! empty( $check['proper_filename'] ) ? sanitize_file_name( (string) $check['proper_filename'] ) : '';

		return array(
			'error' => null,
			'ext'   => $ext,
			'name'  => '' !== $proper ? $proper : $name,
		);
	}
}
