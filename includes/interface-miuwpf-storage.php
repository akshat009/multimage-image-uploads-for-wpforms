<?php
/**
 * Storage contract for pre-uploaded images.
 *
 * Consumers depend on this abstraction, not on a concrete
 * filesystem implementation (Dependency Inversion Principle).
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface MIUWPF_Storage {

	/**
	 * Store an uploaded file under the given token.
	 *
	 * @param string       $tmp_name PHP upload tmp path.
	 * @param MIUWPF_Token $token    Token identifying the file.
	 *
	 * @return bool
	 */
	public function store_upload( string $tmp_name, MIUWPF_Token $token ): bool;

	/**
	 * Whether a stored file exists for the token.
	 *
	 * @param MIUWPF_Token $token Token.
	 *
	 * @return bool
	 */
	public function exists( MIUWPF_Token $token ): bool;

	/**
	 * File size in bytes for the token, 0 when missing.
	 *
	 * @param MIUWPF_Token $token Token.
	 *
	 * @return int
	 */
	public function size( MIUWPF_Token $token ): int;

	/**
	 * Absolute path of the stored file for a token ('' when storage is unavailable).
	 *
	 * @since 2.0.0
	 *
	 * @param MIUWPF_Token $token Token.
	 *
	 * @return string
	 */
	public function path( MIUWPF_Token $token ): string;

	/**
	 * Move a stored file into the permanent uploads directory.
	 *
	 * @since 2.0.0 Added $config and $form_data (passed on to the promote hooks).
	 *
	 * @param MIUWPF_Token             $token     Token.
	 * @param MIUWPF_Field_Config|null $config    Field configuration.
	 * @param array                    $form_data WPForms form data.
	 *
	 * @return array|null Array with 'url' and 'file' keys, or null on failure.
	 */
	public function promote( MIUWPF_Token $token, ?MIUWPF_Field_Config $config = null, array $form_data = array() ): ?array;

	/**
	 * Delete stale stored files.
	 *
	 * @return void
	 */
	public function cleanup_stale(): void;
}
