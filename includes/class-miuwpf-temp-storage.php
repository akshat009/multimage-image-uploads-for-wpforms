<?php
/**
 * Filesystem implementation of the storage contract.
 *
 * Owns everything about WHERE files live: the temp directory,
 * promotion into the uploads dir, and stale-file cleanup. No other
 * class builds file paths.
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filesystem storage for temporary uploads and their promotion to the uploads directory.
 */
final class MIUWPF_Temp_Storage implements MIUWPF_Storage {

	/**
	 * Temp subfolder inside the uploads directory.
	 */
	const TMP_DIR = 'miuwpf-tmp';

	/**
	 * Stale-file threshold in seconds.
	 */
	const TTL = DAY_IN_SECONDS;

	/**
	 * Folder inside uploads for the promote() in progress ('' = WordPress default).
	 *
	 * @var string
	 */
	private string $target_dir = '';

	/**
	 * Store an uploaded file under the given token.
	 *
	 * The caller (MIUWPF_Upload_Handler) has already verified the
	 * source path via is_uploaded_file() before this runs, so moving
	 * it through WP_Filesystem here does not weaken that check.
	 *
	 * @param string       $tmp_name PHP upload tmp path.
	 * @param MIUWPF_Token $token    Token identifying the file.
	 *
	 * @return bool
	 */
	public function store_upload( string $tmp_name, MIUWPF_Token $token ): bool {

		$dir = $this->dir();

		if ( '' === $dir || ! $this->init_filesystem() ) {
			return false;
		}

		global $wp_filesystem;

		return (bool) $wp_filesystem->move( $tmp_name, $dir . '/' . $token->value(), true );
	}

	/**
	 * Whether a stored file exists for the token.
	 *
	 * @param MIUWPF_Token $token Token.
	 *
	 * @return bool
	 */
	public function exists( MIUWPF_Token $token ): bool {

		$path = $this->path( $token );

		return '' !== $path && is_file( $path );
	}

	/**
	 * File size in bytes for the token, 0 when missing.
	 *
	 * @param MIUWPF_Token $token Token.
	 *
	 * @return int
	 */
	public function size( MIUWPF_Token $token ): int {

		return $this->exists( $token ) ? (int) filesize( $this->path( $token ) ) : 0;
	}

	/**
	 * Move a stored file into the permanent uploads directory.
	 *
	 * @since 2.0.0 Added $config and $form_data, and the promote hooks.
	 *
	 * @param MIUWPF_Token             $token     Token.
	 * @param MIUWPF_Field_Config|null $config    Field configuration.
	 * @param array                    $form_data WPForms form data.
	 *
	 * @return array|null Array with 'url' and 'file' keys, or null on failure.
	 */
	public function promote( MIUWPF_Token $token, ?MIUWPF_Field_Config $config = null, array $form_data = array() ): ?array {

		$path = $this->path( $token );

		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local temp file.

		if ( false === $contents ) {
			return null;
		}

		$default = array(
			'dir'      => '',
			'filename' => $token->original_filename(),
		);

		/**
		 * Filters where a submitted image is saved.
		 *
		 * @since 2.0.0
		 *
		 * @param array                    $target    {
		 *     @type string $dir      Folder inside the uploads directory, e.g. 'forms/contact'.
		 *                            '' keeps WordPress' default (year/month) folder.
		 *     @type string $filename File name. WordPress adds a suffix if it already exists.
		 * }
		 * @param MIUWPF_Token             $token     The file's upload token.
		 * @param MIUWPF_Field_Config|null $config    Field configuration.
		 * @param array                    $form_data WPForms form data.
		 */
		$target = $this->sanitize_target( apply_filters( 'miuwpf_promote_target', $default, $token, $config, $form_data ), $default );

		// wp_upload_bits() has no folder argument, so point the upload_dir filter
		// at the target folder just for this one call.
		$this->target_dir = $target['dir'];
		add_filter( 'upload_dir', array( $this, 'apply_target_dir' ) );

		$bits = wp_upload_bits( $target['filename'], null, $contents );

		remove_filter( 'upload_dir', array( $this, 'apply_target_dir' ) );
		$this->target_dir = '';

		wp_delete_file( $path );

		if ( ! empty( $bits['error'] ) ) {
			return null;
		}

		$result = array(
			'url'  => $bits['url'],
			'file' => $bits['file'],
		);

		/**
		 * Fires after a submitted image was saved to its permanent location.
		 *
		 * @since 2.0.0
		 *
		 * @param array                    $result    'url' and 'file' (absolute path) of the saved image.
		 * @param MIUWPF_Token             $token     The file's upload token.
		 * @param MIUWPF_Field_Config|null $config    Field configuration.
		 * @param array                    $form_data WPForms form data.
		 */
		do_action( 'miuwpf_promoted', $result, $token, $config, $form_data );

		return $result;
	}

	/**
	 * Point the uploads dir at the current promote target folder.
	 *
	 * Public only because WordPress calls it as an upload_dir filter.
	 *
	 * @since 2.0.0
	 *
	 * @param array $uploads wp_upload_dir() data.
	 *
	 * @return array
	 */
	public function apply_target_dir( $uploads ) {

		if ( '' === $this->target_dir || ! empty( $uploads['error'] ) ) {
			return $uploads;
		}

		$uploads['subdir'] = '/' . $this->target_dir;
		$uploads['path']   = $uploads['basedir'] . $uploads['subdir'];
		$uploads['url']    = $uploads['baseurl'] . $uploads['subdir'];

		return $uploads;
	}

	/**
	 * Clean up a filtered promote target; anything unusable falls back to the default.
	 *
	 * @param mixed $target  Filtered target.
	 * @param array $fallback Default target.
	 *
	 * @return array{dir: string, filename: string}
	 */
	private function sanitize_target( mixed $target, array $fallback ): array {

		if ( ! is_array( $target ) ) {
			return $fallback;
		}

		$filename = isset( $target['filename'] ) ? sanitize_file_name( (string) $target['filename'] ) : '';

		// Only image extensions this plugin accepts (a filter may switch e.g. to .webp).
		if ( ! in_array( strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ), MIUWPF_Field_Config::HARD_EXTS, true ) ) {
			$filename = '';
		}

		// Each folder segment is sanitized on its own, which also drops '.' and
		// '..', so a filter can never point outside the uploads directory.
		$raw_dir  = (string) ( $target['dir'] ?? '' );
		$segments = array_filter( array_map( 'sanitize_file_name', preg_split( '#[\\\\/]+#', $raw_dir ) ), 'strlen' );

		return array(
			'dir'      => implode( '/', $segments ),
			'filename' => '' !== $filename ? $filename : $fallback['filename'],
		);
	}

	/**
	 * Delete stored files older than the TTL.
	 *
	 * @return void
	 */
	public function cleanup_stale(): void {

		$dir = $this->dir();

		if ( '' === $dir ) {
			return;
		}

		/**
		 * Filters how old, in seconds, an unsubmitted temp upload must be before it is deleted.
		 *
		 * @since 2.0.0
		 *
		 * @param int $ttl Age in seconds (default one day).
		 */
		$ttl = (int) apply_filters( 'miuwpf_cleanup_ttl', self::TTL );
		$ttl = $ttl > 0 ? $ttl : self::TTL;

		$files = glob( $dir . '/*' );

		if ( ! is_array( $files ) ) {
			return;
		}

		foreach ( $files as $file ) {
			if (
				is_file( $file )
				&& 'index.html' !== basename( $file )
				&& ( time() - (int) filemtime( $file ) ) > $ttl
			) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Absolute path for a token, empty string when the dir is unavailable.
	 *
	 * @since 2.0.0 Public (part of MIUWPF_Storage).
	 *
	 * @param MIUWPF_Token $token Token.
	 *
	 * @return string
	 */
	public function path( MIUWPF_Token $token ): string {

		$dir = $this->dir();

		return '' !== $dir ? $dir . '/' . $token->value() : '';
	}

	/**
	 * Initialize the global $wp_filesystem, direct-mode only — this
	 * runs on a frontend AJAX request, so there is no admin screen to
	 * fall back to for FTP/SSH credentials.
	 *
	 * @return bool
	 */
	private function init_filesystem(): bool {

		global $wp_filesystem;

		if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
			return true;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return (bool) WP_Filesystem();
	}

	/**
	 * Temp dir path, created on demand. Empty string on failure.
	 *
	 * @return string
	 */
	private function dir(): string {

		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}

		$dir = $uploads['basedir'] . '/' . self::TMP_DIR;

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}

		$this->maybe_write_index_stub( $dir );

		return $dir;
	}

	/**
	 * Best-effort directory-listing guard. Failure here (e.g.
	 * WP_Filesystem unavailable) should not block the temp dir from
	 * being usable, so it is not reflected in dir()'s return value.
	 *
	 * @param string $dir Temp dir path.
	 *
	 * @return void
	 */
	private function maybe_write_index_stub( string $dir ): void {

		$index = $dir . '/index.html';

		if ( file_exists( $index ) || ! $this->init_filesystem() ) {
			return;
		}

		global $wp_filesystem;

		if ( $wp_filesystem->is_writable( $dir ) ) {
			$wp_filesystem->put_contents( $index, '' );
		}
	}
}
