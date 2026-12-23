<?php
/**
 * Tests for the developer hooks that live outside the storage class
 * (those are in TempStorageTest; the builder/display hooks need WPForms
 * and are checked on a real site).
 *
 * @package MIUWPF
 */

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

final class DeveloperHooksTest extends MIUWPF_TestCase {

	/** @var string[] */
	private $files = array();

	protected function tear_down() {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}

		parent::tear_down();
	}

	private function file_of_size( $bytes ) {
		$path = tempnam( sys_get_temp_dir(), 'miuwpf_hook_' );
		$fh   = fopen( $path, 'r+' );
		ftruncate( $fh, $bytes );
		fclose( $fh );

		$this->files[] = $path;

		return $path;
	}

	private function detect_valid_png() {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'  => 'png',
				'type' => 'image/png',
			)
		);
		Functions\when( 'wp_getimagesize' )->justReturn( array( 1, 1 ) );
	}

	// miuwpf_hard_max_size.

	public function test_hard_max_size_defaults_to_10_mb_and_is_filterable() {

		Filters\expectApplied( 'miuwpf_hard_max_size' )->once()->with( 10485760 )->andReturn( 52428800 );

		$this->assertSame( 52428800, MIUWPF_Field_Config::hard_max_size() );
	}

	public function test_a_broken_hard_max_size_falls_back_to_10_mb() {

		Filters\expectApplied( 'miuwpf_hard_max_size' )->andReturn( 0 );

		$this->assertSame( MIUWPF_Field_Config::HARD_MAX_SIZE, MIUWPF_Field_Config::hard_max_size() );
	}

	public function test_a_raised_cap_lets_the_field_setting_go_higher() {

		Filters\expectApplied( 'miuwpf_hard_max_size' )->andReturn( 52428800 );

		$config = MIUWPF_Field_Config::from_field( array( 'max_size' => 20 ) );

		$this->assertSame( 20971520, $config->max_bytes() );
	}

	public function test_the_upload_check_uses_the_filtered_cap() {

		$this->detect_valid_png();
		Filters\expectApplied( 'miuwpf_hard_max_size' )->andReturn( 20971520 );

		$result = MIUWPF_Validator::check_image_file( $this->file_of_size( 15728640 ), 'big.png' );

		$this->assertNull( $result['error'] );
	}

	// miuwpf_validate_image.

	private function stored_token( MIUWPF_Tests_Fake_Storage $storage ) {
		$token = MIUWPF_Token::from_input( 'abcd1234abcd1234-photo.jpg' );
		$storage->put( $token->value(), 100 );

		return $token;
	}

	public function test_validate_image_filter_gets_the_temp_path_and_config() {

		$storage = new MIUWPF_Tests_Fake_Storage();
		$token   = $this->stored_token( $storage );
		$config  = MIUWPF_Field_Config::from_field( array() );

		Filters\expectApplied( 'miuwpf_validate_image' )->once()->with( null, '/fake-tmp/' . $token->value(), $config );

		$this->assertNull( ( new MIUWPF_Validator( $storage ) )->validate( $config, array( $token ) ) );
	}

	public function test_validate_image_filter_can_reject_the_submission() {

		$storage = new MIUWPF_Tests_Fake_Storage();
		$token   = $this->stored_token( $storage );

		Filters\expectApplied( 'miuwpf_validate_image' )->andReturn( 'Image must be at least 800px wide.' );

		$error = ( new MIUWPF_Validator( $storage ) )->validate( MIUWPF_Field_Config::from_field( array() ), array( $token ) );

		$this->assertSame( 'Image must be at least 800px wide.', $error );
	}

	public function test_validate_image_filter_ignores_non_string_and_empty_returns() {

		$storage   = new MIUWPF_Tests_Fake_Storage();
		$token     = $this->stored_token( $storage );
		$validator = new MIUWPF_Validator( $storage );
		$config    = MIUWPF_Field_Config::from_field( array() );

		Filters\expectApplied( 'miuwpf_validate_image' )->twice()->andReturn( false, '' );

		$this->assertNull( $validator->validate( $config, array( $token ) ) );
		$this->assertNull( $validator->validate( $config, array( $token ) ) );
	}

	public function test_validate_image_filter_does_not_run_when_a_built_in_check_fails() {

		$storage = new MIUWPF_Tests_Fake_Storage();
		$token   = MIUWPF_Token::from_input( 'abcd1234abcd1234-photo.jpg' ); // Not stored: expired.

		Filters\expectApplied( 'miuwpf_validate_image' )->never();

		( new MIUWPF_Validator( $storage ) )->validate( MIUWPF_Field_Config::from_field( array() ), array( $token ) );

		$this->addToAssertionCount( 1 );
	}

	// miuwpf_after_temp_store.

	public function test_after_temp_store_fires_with_the_stored_path_and_token() {

		$this->detect_valid_png();
		$storage = new MIUWPF_Tests_Fake_Storage();

		Actions\expectDone( 'miuwpf_after_temp_store' )
			->once()
			->with(
				Mockery::on(
					function ( $path ) {
						return 0 === strpos( $path, '/fake-tmp/' );
					}
				),
				Mockery::type( MIUWPF_Token::class )
			);

		$result = ( new MIUWPF_Upload_Handler( $storage ) )->ingest( $this->file_of_size( 100 ), 'photo.png' );

		$this->assertNotNull( $result['token'] );
	}

	public function test_after_temp_store_does_not_fire_for_a_rejected_or_unstored_file() {

		$storage = new MIUWPF_Tests_Fake_Storage();
		$handler = new MIUWPF_Upload_Handler( $storage );

		Actions\expectDone( 'miuwpf_after_temp_store' )->never();

		// Rejected: not an image.
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'  => 'png',
				'type' => 'text/plain',
			)
		);
		Functions\when( 'wp_getimagesize' )->justReturn( false );
		$handler->ingest( $this->file_of_size( 100 ), 'photo.png' );

		// Valid, but storing fails.
		$this->detect_valid_png();
		$storage->store_result = false;
		$handler->ingest( $this->file_of_size( 100 ), 'photo.png' );

		$this->addToAssertionCount( 1 );
	}

	// miuwpf_email_attachments.

	private function email_with( array $paths ) {
		$email = new MIUWPF_Email_Attachments();
		$email->collect( 1, $paths );

		return $email;
	}

	public function test_email_attachments_filter_gets_the_paths_email_and_form() {

		Filters\expectApplied( 'miuwpf_email_attachments' )
			->once()
			->with( array( '/u/a.jpg', '/u/b.jpg' ), array( 'subject' => 'Hi' ), array( 'id' => 9 ) );

		$this->email_with( array( '/u/a.jpg', '/u/b.jpg' ) )->filter_email( array( 'subject' => 'Hi' ), array(), array(), array( 'id' => 9 ) );

		$this->addToAssertionCount( 1 );
	}

	public function test_email_attachments_filter_can_replace_the_files() {

		Filters\expectApplied( 'miuwpf_email_attachments' )->andReturn( array( '/u/images.zip' ) );

		$email = $this->email_with( array( '/u/a.jpg' ) )->filter_email( array( 'attachments' => array( '/x.pdf' ) ), array(), array(), array() );

		$this->assertSame( array( '/x.pdf', '/u/images.zip' ), $email['attachments'] );
	}

	public function test_email_attachments_filter_can_attach_nothing() {

		Filters\expectApplied( 'miuwpf_email_attachments' )->andReturn( array() );

		$email = $this->email_with( array( '/u/a.jpg' ) )->filter_email( array( 'subject' => 'Hi' ), array(), array(), array() );

		$this->assertArrayNotHasKey( 'attachments', $email );
	}

	public function test_a_broken_email_attachments_filter_attaches_nothing_unsafe() {

		Filters\expectApplied( 'miuwpf_email_attachments' )->twice()->andReturn( 'oops', array( '/u/a.jpg', array( 'x' ), 42 ) );

		$this->assertArrayNotHasKey( 'attachments', $this->email_with( array( '/u/a.jpg' ) )->filter_email( array(), array(), array(), array() ) );
		$this->assertSame( array( '/u/a.jpg' ), $this->email_with( array( '/u/a.jpg' ) )->filter_email( array(), array(), array(), array() )['attachments'] );
	}
}
