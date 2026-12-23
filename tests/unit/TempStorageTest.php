<?php
/**
 * Tests for MIUWPF_Temp_Storage.
 *
 * wp_upload_dir(), wp_mkdir_p(), wp_upload_bits(), wp_delete_file()
 * and WP_Filesystem() are mocked to operate against a real, disposable
 * temp directory (via MIUWPF_Tests_Fake_Wp_Filesystem for the move()
 * call) so these tests exercise genuine filesystem behaviour rather
 * than asserting on mock call counts.
 *
 * @package MIUWPF
 */

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

final class TempStorageTest extends MIUWPF_TestCase {

	/** @var string */
	private $base_dir;

	/** @var string */
	private $uploads_dir;

	/** @var MIUWPF_Temp_Storage */
	private $storage;

	protected function set_up() {
		parent::set_up();

		$this->base_dir    = sys_get_temp_dir() . '/miuwpf_test_' . uniqid( '', true );
		$this->uploads_dir = $this->base_dir . '/uploads';
		mkdir( $this->uploads_dir, 0777, true );

		Functions\when( 'wp_upload_dir' )->justReturn(
			array(
				'basedir' => $this->uploads_dir,
				'baseurl' => 'http://example.test/wp-content/uploads',
				'error'   => false,
			)
		);

		Functions\when( 'wp_mkdir_p' )->alias(
			function ( $target ) {
				return is_dir( $target ) || mkdir( $target, 0777, true );
			}
		);

		Functions\when( 'wp_delete_file' )->alias(
			function ( $file ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
			}
		);

		Functions\when( 'WP_Filesystem' )->justReturn( true );

		global $wp_filesystem;
		$wp_filesystem = new MIUWPF_Tests_Fake_Wp_Filesystem();

		$this->storage = new MIUWPF_Temp_Storage();
	}

	protected function tear_down() {
		global $wp_filesystem;
		$wp_filesystem = null;

		$this->remove_dir( $this->base_dir );
		parent::tear_down();
	}

	private function remove_dir( $dir ) {

		if ( ! is_dir( $dir ) ) {
			return;
		}

		foreach ( scandir( $dir ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$path = $dir . '/' . $entry;

			is_dir( $path ) ? $this->remove_dir( $path ) : unlink( $path );
		}

		rmdir( $dir );
	}

	private function tmp_dir_path() {
		return $this->uploads_dir . '/' . MIUWPF_Temp_Storage::TMP_DIR;
	}

	private function token( $filename = 'photo.jpg' ) {
		return MIUWPF_Token::from_input( 'abcd1234abcd1234-' . $filename );
	}

	public function test_exists_creates_the_tmp_subdirectory_with_an_index_file() {

		$this->storage->exists( $this->token() );

		$this->assertDirectoryExists( $this->tmp_dir_path() );
		$this->assertFileExists( $this->tmp_dir_path() . '/index.html' );
	}

	public function test_exists_is_false_when_no_file_is_stored_for_the_token() {
		$this->assertFalse( $this->storage->exists( $this->token() ) );
	}

	public function test_exists_is_true_once_a_file_is_present_for_the_token() {

		$token = $this->token();
		mkdir( $this->tmp_dir_path(), 0777, true );
		file_put_contents( $this->tmp_dir_path() . '/' . $token->value(), 'stub-bytes' );

		$this->assertTrue( $this->storage->exists( $token ) );
	}

	public function test_size_is_zero_when_the_token_has_no_stored_file() {
		$this->assertSame( 0, $this->storage->size( $this->token() ) );
	}

	public function test_size_reflects_the_actual_stored_byte_count() {

		$token   = $this->token();
		$content = str_repeat( 'x', 12345 );
		mkdir( $this->tmp_dir_path(), 0777, true );
		file_put_contents( $this->tmp_dir_path() . '/' . $token->value(), $content );

		$this->assertSame( 12345, $this->storage->size( $token ) );
	}

	public function test_store_upload_returns_false_when_the_uploads_dir_errors() {

		Functions\when( 'wp_upload_dir' )->justReturn( array( 'error' => 'disk unavailable' ) );

		$source = $this->base_dir . '/source.jpg';
		file_put_contents( $source, 'bytes' );

		$this->assertFalse( $this->storage->store_upload( $source, $this->token() ) );
	}

	/**
	 * MIUWPF_Upload_Handler already verifies is_uploaded_file() before
	 * calling store_upload(), so this method's own job is just "move
	 * the given path into the tmp dir" — which, via WP_Filesystem, is
	 * finally testable end to end (the old move_uploaded_file()-based
	 * implementation could only ever fail in a CLI test).
	 */
	public function test_store_upload_moves_the_source_file_into_the_tmp_dir() {

		$token  = $this->token( 'photo.jpg' );
		$source = $this->base_dir . '/source.jpg';
		file_put_contents( $source, 'image-bytes' );

		$this->assertTrue( $this->storage->store_upload( $source, $token ) );
		$this->assertFileExists( $this->tmp_dir_path() . '/' . $token->value() );
		$this->assertFileDoesNotExist( $source, 'the source file should be moved, not copied' );
		$this->assertSame( 'image-bytes', file_get_contents( $this->tmp_dir_path() . '/' . $token->value() ) );
	}

	public function test_store_upload_returns_false_when_wp_filesystem_cannot_initialize() {

		Functions\when( 'WP_Filesystem' )->justReturn( false );

		$source = $this->base_dir . '/source.jpg';
		file_put_contents( $source, 'bytes' );

		$this->assertFalse( $this->storage->store_upload( $source, $this->token() ) );
	}

	public function test_promote_returns_null_when_no_file_is_stored_for_the_token() {
		$this->assertNull( $this->storage->promote( $this->token() ) );
	}

	public function test_promote_moves_the_file_and_deletes_the_temp_copy() {

		$token = $this->token( 'photo.jpg' );
		mkdir( $this->tmp_dir_path(), 0777, true );
		$tmp_path = $this->tmp_dir_path() . '/' . $token->value();
		file_put_contents( $tmp_path, 'image-bytes' );

		$final_path = $this->uploads_dir . '/photo.jpg';

		Functions\when( 'wp_upload_bits' )->alias(
			function ( $filename, $deprecated, $bits ) use ( $final_path ) {
				file_put_contents( $final_path, $bits );

				return array(
					'file'  => $final_path,
					'url'   => 'http://example.test/wp-content/uploads/' . $filename,
					'error' => false,
				);
			}
		);

		$result = $this->storage->promote( $token );

		$this->assertSame( $final_path, $result['file'] );
		$this->assertSame( 'http://example.test/wp-content/uploads/photo.jpg', $result['url'] );
		$this->assertFileExists( $final_path );
		$this->assertFileDoesNotExist( $tmp_path );
	}

	public function test_promote_returns_null_and_still_cleans_up_when_wp_upload_bits_errors() {

		$token = $this->token();
		mkdir( $this->tmp_dir_path(), 0777, true );
		$tmp_path = $this->tmp_dir_path() . '/' . $token->value();
		file_put_contents( $tmp_path, 'image-bytes' );

		Functions\when( 'wp_upload_bits' )->justReturn( array( 'error' => 'destination folder is not writable' ) );

		$result = $this->storage->promote( $token );

		$this->assertNull( $result );
		$this->assertFileDoesNotExist( $tmp_path );
	}

	public function test_cleanup_stale_removes_only_files_older_than_the_ttl() {

		mkdir( $this->tmp_dir_path(), 0777, true );

		$old_file    = $this->tmp_dir_path() . '/old.tmp';
		$recent_file = $this->tmp_dir_path() . '/recent.tmp';
		$index_file  = $this->tmp_dir_path() . '/index.html';

		file_put_contents( $old_file, 'x' );
		file_put_contents( $recent_file, 'x' );
		file_put_contents( $index_file, '' );

		touch( $old_file, time() - MIUWPF_Temp_Storage::TTL - 10 );
		touch( $index_file, time() - MIUWPF_Temp_Storage::TTL - 10 );

		$this->storage->cleanup_stale();

		$this->assertFileDoesNotExist( $old_file );
		$this->assertFileExists( $recent_file );
		$this->assertFileExists( $index_file, 'index.html must never be cleaned up regardless of age' );
	}

	public function test_cleanup_stale_does_not_throw_when_the_uploads_dir_is_unavailable() {

		Functions\when( 'wp_upload_dir' )->justReturn( array( 'error' => 'disk unavailable' ) );

		$this->storage->cleanup_stale();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Put a temp file in place for a token and fake wp_upload_bits(), which
	 * (like WordPress) runs the upload_dir filter through apply_target_dir().
	 *
	 * @return array{token: MIUWPF_Token, calls: ArrayObject}
	 */
	private function promotable( $filename = 'photo.jpg' ) {

		$token = $this->token( $filename );
		if ( ! is_dir( $this->tmp_dir_path() ) ) {
			mkdir( $this->tmp_dir_path(), 0777, true );
		}
		file_put_contents( $this->tmp_dir_path() . '/' . $token->value(), 'image-bytes' );

		$calls   = new ArrayObject();
		$storage = $this->storage;
		$uploads = $this->uploads_dir;

		Functions\when( 'wp_upload_bits' )->alias(
			function ( $name ) use ( $calls, $storage, $uploads ) {
				$dir = $storage->apply_target_dir(
					array(
						'basedir' => $uploads,
						'baseurl' => 'http://example.test/wp-content/uploads',
						'subdir'  => '/2026/12',
						'path'    => $uploads . '/2026/12',
						'url'     => 'http://example.test/wp-content/uploads/2026/12',
						'error'   => false,
					)
				);

				$calls[] = array(
					'name'   => $name,
					'subdir' => $dir['subdir'],
				);

				return array(
					'file'  => $dir['path'] . '/' . $name,
					'url'   => $dir['url'] . '/' . $name,
					'error' => false,
				);
			}
		);

		return array(
			'token' => $token,
			'calls' => $calls,
		);
	}

	public function test_promote_keeps_the_default_folder_and_name_when_nothing_filters_the_target() {

		$p = $this->promotable( 'photo.jpg' );

		$result = $this->storage->promote( $p['token'] );

		$this->assertSame( 'photo.jpg', $p['calls'][0]['name'] );
		$this->assertSame( '/2026/12', $p['calls'][0]['subdir'] );
		$this->assertSame( 'http://example.test/wp-content/uploads/2026/12/photo.jpg', $result['url'] );
	}

	public function test_promote_target_filter_gets_the_default_target_and_context() {

		$p      = $this->promotable( 'photo.jpg' );
		$config = MIUWPF_Field_Config::from_field( array() );
		$form   = array( 'id' => 7 );

		Filters\expectApplied( 'miuwpf_promote_target' )
			->once()
			->with(
				array(
					'dir'      => '',
					'filename' => 'photo.jpg',
				),
				$p['token'],
				$config,
				$form
			);

		$this->storage->promote( $p['token'], $config, $form );

		$this->addToAssertionCount( 1 );
	}

	public function test_promote_target_filter_can_change_the_folder_and_file_name() {

		$p = $this->promotable();

		Filters\expectApplied( 'miuwpf_promote_target' )->andReturn(
			array(
				'dir'      => 'forms/contact',
				'filename' => 'entry-42.jpg',
			)
		);

		$result = $this->storage->promote( $p['token'] );

		$this->assertSame( 'entry-42.jpg', $p['calls'][0]['name'] );
		$this->assertSame( '/forms/contact', $p['calls'][0]['subdir'] );
		$this->assertSame( 'http://example.test/wp-content/uploads/forms/contact/entry-42.jpg', $result['url'] );
	}

	public function test_promote_target_folder_cannot_escape_the_uploads_directory() {

		$p = $this->promotable();

		Filters\expectApplied( 'miuwpf_promote_target' )->andReturn(
			array(
				'dir'      => '../../wp-config/..\\..//0/x',
				'filename' => '../evil.php',
			)
		);

		$this->storage->promote( $p['token'] );

		$this->assertSame( '/wp-config/0/x', $p['calls'][0]['subdir'] );
		$this->assertStringNotContainsString( '/', $p['calls'][0]['name'] );
	}

	public function test_a_broken_promote_target_falls_back_to_the_default() {

		$p = $this->promotable( 'photo.jpg' );

		Filters\expectApplied( 'miuwpf_promote_target' )->andReturn( 'not-an-array' );

		$this->storage->promote( $p['token'] );

		$this->assertSame( 'photo.jpg', $p['calls'][0]['name'] );
		$this->assertSame( '/2026/12', $p['calls'][0]['subdir'] );
	}

	public function test_a_filtered_file_name_may_switch_to_another_image_extension() {

		$p = $this->promotable( 'photo.jpg' );

		Filters\expectApplied( 'miuwpf_promote_target' )->andReturn(
			array(
				'dir'      => '',
				'filename' => 'photo.webp',
			)
		);

		$this->storage->promote( $p['token'] );

		$this->assertSame( 'photo.webp', $p['calls'][0]['name'] );
	}

	public function test_a_filtered_file_name_with_a_non_image_extension_keeps_the_original_name() {

		$bad = array( 'photo.svg', 'photo.html', 'photo.php', 'photo', 'photo.jpg.exe' );

		Filters\expectApplied( 'miuwpf_promote_target' )->times( count( $bad ) )->andReturnValues(
			array_map(
				function ( $name ) {
					return array(
						'dir'      => '',
						'filename' => $name,
					);
				},
				$bad
			)
		);

		foreach ( $bad as $i => $name ) {
			$p = $this->promotable( "photo{$i}.jpg" );

			$this->storage->promote( $p['token'] );

			$this->assertSame( "photo{$i}.jpg", $p['calls'][0]['name'], $name );
		}
	}

	public function test_an_empty_filtered_file_name_keeps_the_original_name() {

		$p = $this->promotable( 'photo.jpg' );

		Filters\expectApplied( 'miuwpf_promote_target' )->andReturn(
			array(
				'dir'      => 'x',
				'filename' => '',
			)
		);

		$this->storage->promote( $p['token'] );

		$this->assertSame( 'photo.jpg', $p['calls'][0]['name'] );
	}

	public function test_promote_removes_its_upload_dir_filter_afterwards() {

		$p = $this->promotable();

		$this->storage->promote( $p['token'] );

		$this->assertFalse( has_filter( 'upload_dir', array( $this->storage, 'apply_target_dir' ) ) );
	}

	public function test_apply_target_dir_leaves_the_uploads_dir_alone_outside_promote() {

		$uploads = array(
			'basedir' => '/u',
			'baseurl' => 'http://x/u',
			'subdir'  => '/2026/12',
			'path'    => '/u/2026/12',
			'url'     => 'http://x/u/2026/12',
			'error'   => false,
		);

		$this->assertSame( $uploads, $this->storage->apply_target_dir( $uploads ) );
	}

	public function test_promoted_action_fires_with_the_result_and_context() {

		$p      = $this->promotable( 'photo.jpg' );
		$config = MIUWPF_Field_Config::from_field( array() );
		$form   = array( 'id' => 7 );

		Actions\expectDone( 'miuwpf_promoted' )
			->once()
			->with(
				array(
					'url'  => 'http://example.test/wp-content/uploads/2026/12/photo.jpg',
					'file' => $this->uploads_dir . '/2026/12/photo.jpg',
				),
				$p['token'],
				$config,
				$form
			);

		$this->storage->promote( $p['token'], $config, $form );

		$this->addToAssertionCount( 1 );
	}

	public function test_promoted_action_does_not_fire_when_saving_fails() {

		$token = $this->token();
		mkdir( $this->tmp_dir_path(), 0777, true );
		file_put_contents( $this->tmp_dir_path() . '/' . $token->value(), 'image-bytes' );

		Functions\when( 'wp_upload_bits' )->justReturn( array( 'error' => 'not writable' ) );
		Actions\expectDone( 'miuwpf_promoted' )->never();

		$this->assertNull( $this->storage->promote( $token ) );
	}

	public function test_cleanup_ttl_filter_changes_how_old_a_file_must_be() {

		mkdir( $this->tmp_dir_path(), 0777, true );
		$file = $this->tmp_dir_path() . '/two-minutes-old.tmp';
		file_put_contents( $file, 'x' );
		touch( $file, time() - 120 );

		Filters\expectApplied( 'miuwpf_cleanup_ttl' )->once()->with( MIUWPF_Temp_Storage::TTL )->andReturn( 60 );

		$this->storage->cleanup_stale();

		$this->assertFileDoesNotExist( $file );
	}

	public function test_a_broken_cleanup_ttl_falls_back_to_one_day() {

		mkdir( $this->tmp_dir_path(), 0777, true );
		$file = $this->tmp_dir_path() . '/two-minutes-old.tmp';
		file_put_contents( $file, 'x' );
		touch( $file, time() - 120 );

		Filters\expectApplied( 'miuwpf_cleanup_ttl' )->andReturn( 0 );

		$this->storage->cleanup_stale();

		$this->assertFileExists( $file );
	}

	public function test_path_is_the_token_file_inside_the_tmp_dir() {
		$token = $this->token( 'photo.jpg' );

		$this->assertSame( $this->tmp_dir_path() . '/' . $token->value(), $this->storage->path( $token ) );
	}
}
