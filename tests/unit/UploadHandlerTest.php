<?php
/**
 * Tests for MIUWPF_Upload_Handler.
 *
 * handle()'s first gate calls PHP's built-in is_uploaded_file(),
 * which only ever returns true for a file PHP itself registered as
 * part of a genuine multipart/form-data POST. That can't be
 * fabricated from a CLI unit test (and can't be mocked either: the
 * function is called unqualified from the global namespace, so
 * there's no seam to intercept it). So handle() keeps only the
 * AJAX-specific gates, tested here: malformed input, a rejected PHP
 * upload error code, and the "not a genuine upload" branch (which,
 * conveniently, is exactly what a CLI process naturally hits).
 *
 * Everything past that gate (size cap, content-type sniff, cleanup,
 * token generation, storing) lives in ingest(), which takes a plain
 * path and is tested directly below. The file checks themselves are
 * covered in ImageCheckTest.
 *
 * @package MIUWPF
 */

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

final class UploadHandlerTest extends MIUWPF_TestCase {

	/** @var MIUWPF_Tests_Fake_Storage */
	private $storage;

	/** @var MIUWPF_Upload_Handler */
	private $handler;

	/** @var string[] Temp files created by a test, deleted in tear_down(). */
	private $tmp_files = array();

	protected function set_up() {
		parent::set_up();

		$this->storage = new MIUWPF_Tests_Fake_Storage();
		$this->handler = new MIUWPF_Upload_Handler( $this->storage );
	}

	protected function tear_down() {
		unset( $_FILES['file'] );

		foreach ( $this->tmp_files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}

		parent::tear_down();
	}

	public function test_register_hooks_wires_up_both_the_priv_and_nopriv_ajax_actions() {

		Actions\expectAdded( 'wp_ajax_' . MIUWPF_Upload_Handler::ACTION )->once();
		Actions\expectAdded( 'wp_ajax_nopriv_' . MIUWPF_Upload_Handler::ACTION )->once();

		$this->handler->register_hooks();

		// Brain Monkey's expectation is verified in tear_down(); this just
		// keeps PHPUnit from flagging the test as performing no assertions.
		$this->addToAssertionCount( 1 );
	}

	public function test_handle_fails_with_400_when_no_file_was_submitted() {

		unset( $_FILES['file'] );

		$exception = $this->expect_ajax_failure();

		$this->assertSame( 400, $exception->status_code );
		$this->assertSame( 'Upload failed. Please try again.', $exception->response_data['message'] );
	}

	public function test_handle_fails_with_400_when_the_files_array_is_missing_required_keys() {

		$_FILES['file'] = array( 'name' => 'photo.jpg' ); // No error/tmp_name/size.

		$exception = $this->expect_ajax_failure();

		$this->assertSame( 400, $exception->status_code );
		$this->assertSame( 'Upload failed. Please try again.', $exception->response_data['message'] );
	}

	public function test_handle_fails_with_400_when_php_reports_an_upload_error() {

		$_FILES['file'] = array(
			'name'     => 'photo.jpg',
			'type'     => 'image/jpeg',
			'tmp_name' => $this->non_uploaded_tmp_file(),
			'error'    => UPLOAD_ERR_INI_SIZE,
			'size'     => 1000,
		);

		$exception = $this->expect_ajax_failure();

		$this->assertSame( 400, $exception->status_code );
		$this->assertSame( 'Upload failed. Please try again.', $exception->response_data['message'] );
	}

	public function test_handle_fails_with_400_for_a_file_that_php_never_registered_as_an_upload() {

		$_FILES['file'] = array(
			'name'     => 'photo.jpg',
			'type'     => 'image/jpeg',
			'tmp_name' => $this->non_uploaded_tmp_file(),
			'error'    => UPLOAD_ERR_OK,
			'size'     => 1000,
		);

		$exception = $this->expect_ajax_failure();

		$this->assertSame( 400, $exception->status_code );
		$this->assertSame( 'Upload failed. Please try again.', $exception->response_data['message'] );
	}

	public function test_ingest_stores_a_valid_image_and_returns_its_token() {

		$this->detect_as( 'png', 'image/png' );
		$path = $this->non_uploaded_tmp_file();

		$result = $this->handler->ingest( $path, 'My Photo.png' );

		$this->assertNull( $result['error'] );
		$this->assertSame( 200, $result['status'] );
		$this->assertInstanceOf( MIUWPF_Token::class, $result['token'] );
		$this->assertSame( 'My-Photo.png', $result['token']->original_filename() );
		$this->assertTrue( $this->storage->exists( $result['token'] ) );
		$this->assertSame( array( $path ), $this->storage->stored_paths );
	}

	public function test_ingest_cleans_up_stale_files_before_storing() {

		$this->detect_as( 'png', 'image/png' );

		$this->handler->ingest( $this->non_uploaded_tmp_file(), 'photo.png' );

		$this->assertTrue( $this->storage->cleanup_called );
	}

	public function test_ingest_rejects_an_invalid_image_without_storing_or_cleaning_up() {

		$this->detect_as( 'png', 'text/plain' );

		$result = $this->handler->ingest( $this->non_uploaded_tmp_file(), 'photo.png' );

		$this->assertNull( $result['token'] );
		$this->assertSame( 'Only valid images are allowed.', $result['error'] );
		$this->assertSame( 400, $result['status'] );
		$this->assertSame( array(), $this->storage->stored_paths );
		$this->assertFalse( $this->storage->cleanup_called );
	}

	public function test_ingest_reports_a_500_when_the_file_cannot_be_stored() {

		$this->detect_as( 'png', 'image/png' );
		$this->storage->store_result = false;

		$result = $this->handler->ingest( $this->non_uploaded_tmp_file(), 'photo.png' );

		$this->assertNull( $result['token'] );
		$this->assertSame( 'Could not store the file.', $result['error'] );
		$this->assertSame( 500, $result['status'] );
	}

	public function test_ingest_saves_a_misnamed_image_under_its_real_extension() {

		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'             => 'png',
				'type'            => 'image/png',
				'proper_filename' => 'photo.png',
			)
		);
		Functions\when( 'wp_getimagesize' )->justReturn( array( 40, 30 ) );

		$result = $this->handler->ingest( $this->non_uploaded_tmp_file(), 'photo.jpg' );

		$this->assertSame( 'photo.png', $result['token']->original_filename() );
	}

	public function test_ingest_names_a_nameless_file_after_its_detected_type() {

		$this->detect_as( 'jpg', 'image/jpeg' );

		$result = $this->handler->ingest( $this->non_uploaded_tmp_file(), '***' );

		$this->assertSame( 'image.jpg', $result['token']->original_filename() );
	}

	/**
	 * Make WordPress "detect" the given type for any file.
	 */
	private function detect_as( $ext, $type ) {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'  => $ext,
				'type' => $type,
			)
		);
		Functions\when( 'wp_getimagesize' )->justReturn( array( 40, 30 ) );
	}

	private function non_uploaded_tmp_file() {

		$path = sys_get_temp_dir() . '/miuwpf_test_upload_' . uniqid( '', true ) . '.jpg';
		file_put_contents( $path, 'not-a-real-http-upload' );

		$this->tmp_files[] = $path;

		return $path;
	}

	private function expect_ajax_failure() {

		try {
			$this->handler->handle();
			$this->fail( 'Expected handle() to short-circuit via wp_send_json_error().' );
		} catch ( MIUWPF_Tests_Ajax_Response_Exception $exception ) {
			$this->assertFalse( $exception->response_success );

			return $exception;
		}
	}
}
