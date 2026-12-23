<?php
/**
 * Tests for MIUWPF_Validator::check_image_file(), the shared upload-time file check.
 *
 * wp_check_filetype_and_ext() and wp_getimagesize() are WordPress core
 * functions, so each test tells Brain Monkey what they "detect". That lets
 * us test our decisions (whitelist, image/ MIME, real image, size cap)
 * without real image files or GD.
 *
 * @package MIUWPF
 */

use Brain\Monkey\Functions;

final class ImageCheckTest extends MIUWPF_TestCase {

	/** @var string[] Temp files to delete after each test. */
	private $files = array();

	protected function tear_down() {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}

		parent::tear_down();
	}

	/**
	 * Create a temp file of an exact size (sparse, so 10 MB costs no real disk).
	 *
	 * @param int $bytes File size.
	 *
	 * @return string Path.
	 */
	private function file_of_size( $bytes ) {
		$path = tempnam( sys_get_temp_dir(), 'miuwpf_img_' );
		$fh   = fopen( $path, 'r+' );
		ftruncate( $fh, $bytes );
		fclose( $fh );

		$this->files[] = $path;

		return $path;
	}

	/**
	 * Make WordPress "detect" the given extension/MIME and whether it's a real image.
	 */
	private function detect( $ext, $type, $is_image = true ) {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'             => $ext,
				'type'            => $type,
				'proper_filename' => false,
			)
		);
		Functions\when( 'wp_getimagesize' )->justReturn( $is_image ? array( 40, 30 ) : false );
	}

	public function test_a_valid_image_passes_and_reports_its_extension() {
		$this->detect( 'png', 'image/png' );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'photo.png' );

		$this->assertNull( $result['error'] );
		$this->assertSame( 'png', $result['ext'] );
	}

	public function test_the_detected_extension_is_lowercased() {
		$this->detect( 'JPG', 'image/jpeg' );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'PHOTO.JPG' );

		$this->assertNull( $result['error'] );
		$this->assertSame( 'jpg', $result['ext'] );
	}

	public function test_the_file_path_and_name_are_what_wordpress_inspects() {
		$path = $this->file_of_size( 100 );

		Functions\expect( 'wp_check_filetype_and_ext' )
			->once()
			->with( $path, 'photo.png' )
			->andReturn(
				array(
					'ext'  => 'png',
					'type' => 'image/png',
				)
			);
		Functions\expect( 'wp_getimagesize' )->once()->with( $path )->andReturn( array( 1, 1 ) );

		$this->assertNull( MIUWPF_Validator::check_image_file( $path, 'photo.png' )['error'] );
	}

	public function test_a_file_with_the_wrong_extension_gets_its_real_one() {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'             => 'png',
				'type'            => 'image/png',
				'proper_filename' => 'photo.png',
			)
		);
		Functions\when( 'wp_getimagesize' )->justReturn( array( 1, 1 ) );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'photo.jpg' );

		$this->assertNull( $result['error'] );
		$this->assertSame( 'photo.png', $result['name'] );
	}

	public function test_a_correctly_named_file_keeps_its_name() {
		$this->detect( 'png', 'image/png' );

		$this->assertSame( 'photo.png', MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'photo.png' )['name'] );
	}

	public function test_a_missing_file_fails_as_an_upload_error() {
		$result = MIUWPF_Validator::check_image_file( sys_get_temp_dir() . '/miuwpf-does-not-exist.png', 'photo.png' );

		$this->assertSame( 'Upload failed. Please try again.', $result['error'] );
	}

	public function test_a_file_exactly_at_the_hard_cap_is_allowed() {
		$this->detect( 'png', 'image/png' );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( MIUWPF_Field_Config::HARD_MAX_SIZE ), 'photo.png' );

		$this->assertNull( $result['error'] );
	}

	public function test_a_file_one_byte_over_the_hard_cap_is_too_large() {
		$this->detect( 'png', 'image/png' );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( MIUWPF_Field_Config::HARD_MAX_SIZE + 1 ), 'photo.png' );

		$this->assertSame( 'File is too large.', $result['error'] );
	}

	public function test_an_extension_outside_the_hard_whitelist_is_rejected() {
		$this->detect( 'bmp', 'image/bmp' );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'photo.bmp' );

		$this->assertSame( 'Only valid images are allowed.', $result['error'] );
	}

	public function test_an_allowed_extension_with_a_non_image_mime_is_rejected() {
		// e.g. a text file renamed to .png: the name says image, the content doesn't.
		$this->detect( 'png', 'text/plain' );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'photo.png' );

		$this->assertSame( 'Only valid images are allowed.', $result['error'] );
	}

	public function test_an_unrecognised_file_is_rejected() {
		// WordPress returns false for both when it can't identify the file.
		$this->detect( false, false );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'photo.png' );

		$this->assertSame( 'Only valid images are allowed.', $result['error'] );
	}

	public function test_a_file_that_is_not_a_readable_image_is_rejected() {
		$this->detect( 'png', 'image/png', false );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 100 ), 'photo.png' );

		$this->assertSame( 'Only valid images are allowed.', $result['error'] );
	}
}
