<?php
/**
 * Immutable upload token value object.
 *
 * A token is "{16 random chars}-{sanitized original filename}".
 * All parsing and validation of raw token input lives here, so no
 * other class ever handles an unvalidated token string.
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validated upload token that links a temporary file to a form submission.
 */
final class MIUWPF_Token {

	/**
	 * Validation pattern for a complete token.
	 */
	const PATTERN = '/^[a-z0-9]{16}-[^\/\\\\]+\.[a-z0-9]{2,5}$/i';

	/**
	 * Private constructor — use the named factories.
	 *
	 * @param string $value Validated token string.
	 */
	private function __construct( private readonly string $value ) {}

	/**
	 * Generate a fresh token for a filename.
	 *
	 * @param string $filename Sanitized original filename.
	 *
	 * @return self
	 */
	public static function generate( string $filename ): self {

		$prefix = strtolower( wp_generate_password( 16, false, false ) );

		return new self( $prefix . '-' . sanitize_file_name( $filename ) );
	}

	/**
	 * Build a token from untrusted request input.
	 *
	 * @param mixed $raw Raw submitted value.
	 *
	 * @return self|null Null when the input is not a valid token.
	 */
	public static function from_input( mixed $raw ): ?self {

		$candidate = basename( sanitize_text_field( wp_unslash( (string) $raw ) ) );

		if ( 1 !== preg_match( self::PATTERN, $candidate ) ) {
			return null;
		}

		return new self( $candidate );
	}

	/**
	 * The token string.
	 *
	 * @return string
	 */
	public function value(): string {
		return $this->value;
	}

	/**
	 * Original filename with the random prefix stripped.
	 *
	 * @return string
	 */
	public function original_filename(): string {
		return (string) preg_replace( '/^[a-z0-9]{16}-/', '', $this->value );
	}

	/**
	 * File extension, lowercased.
	 *
	 * @return string
	 */
	public function extension(): string {
		return strtolower( pathinfo( $this->value, PATHINFO_EXTENSION ) );
	}
}
