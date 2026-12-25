<?php
/**
 * Tests for MIUWPF_Plugin::ingest_file(), the entry point other plugins use.
 *
 * @package MIUWPF
 */

use Brain\Monkey\Functions;

final class PluginTest extends MIUWPF_TestCase {

	/** @var string */
	private $file;

	protected function set_up() {
		parent::set_up();

		$this->file = tempnam( sys_get_temp_dir(), 'miuwpf' );
		file_put_contents( $this->file, 'image' );
	}

	protected function tear_down() {
		if ( is_file( $this->file ) ) {
			unlink( $this->file );
		}
		parent::tear_down();
	}

	/** A fresh, not booted plugin (the constructor is private). */
	private function plugin(): MIUWPF_Plugin {
		return ( new ReflectionClass( MIUWPF_Plugin::class ) )->newInstanceWithoutConstructor();
	}

	/** A plugin whose upload handler works on the fake storage. */
	private function plugin_with_storage( MIUWPF_Storage $storage ): MIUWPF_Plugin {
		$plugin = $this->plugin();
		( new ReflectionProperty( $plugin, 'upload_handler' ) )->setValue( $plugin, new MIUWPF_Upload_Handler( $storage ) );

		return $plugin;
	}

	public function test_instance_is_shared() {
		$this->assertSame( MIUWPF_Plugin::instance(), MIUWPF_Plugin::instance() );
	}

	public function test_ingest_file_returns_null_before_boot() {
		$this->assertNull( $this->plugin()->ingest_file( $this->file, 'photo.png' ) );
	}

	public function test_boot_sets_up_the_upload_handler() {
		Functions\when( 'plugin_basename' )->justReturn( 'multimage/multimage.php' );

		$plugin = $this->plugin();
		$plugin->boot();

		$this->assertNotFalse( has_action( 'init', array( $plugin, 'register_field' ) ) );
		$this->assertTrue( has_filter( 'plugin_action_links_multimage/multimage.php' ) );
		// The handler exists now, so a missing file is rejected by its checks.
		$this->assertNull( $plugin->ingest_file( $this->file . '-missing', 'photo.png' ) );
	}

	public function test_ingest_file_returns_the_token_string() {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'             => 'png',
				'type'            => 'image/png',
				'proper_filename' => false,
			)
		);
		Functions\when( 'wp_getimagesize' )->justReturn( array( 1, 1 ) );

		$token = $this->plugin_with_storage( new MIUWPF_Tests_Fake_Storage() )->ingest_file( $this->file, 'photo.png' );

		$this->assertIsString( $token );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{16}-photo\.png$/', $token );
	}

	public function test_ingest_file_returns_null_for_a_rejected_file() {
		Functions\when( 'wp_check_filetype_and_ext' )->justReturn(
			array(
				'ext'             => false,
				'type'            => false,
				'proper_filename' => false,
			)
		);

		$this->assertNull( $this->plugin_with_storage( new MIUWPF_Tests_Fake_Storage() )->ingest_file( $this->file, 'photo.png' ) );
	}

	public function test_ingest_file_returns_null_for_a_null_path() {
		// is_file( null ) only gives a deprecation notice; a typed parameter would be a fatal error.
		$this->assertNull( @$this->plugin_with_storage( new MIUWPF_Tests_Fake_Storage() )->ingest_file( null, 'photo.png' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- The notice is expected.
	}
}
