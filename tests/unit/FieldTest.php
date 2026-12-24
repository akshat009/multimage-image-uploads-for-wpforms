<?php
/**
 * Tests for MIUWPF_Field: submitted tokens in, WPForms values out.
 *
 * @package MIUWPF
 */

use Brain\Monkey\Functions;

final class FieldTest extends MIUWPF_TestCase {

	const TOKEN = 'abcdefghij123456-photo.png';

	/** @var MIUWPF_Tests_Fake_Storage */
	private $storage;

	/** @var MIUWPF_Field */
	private $field;

	/** @var stdClass Stand-in for wpforms()->process. */
	private $process;

	protected function set_up() {
		parent::set_up();

		$this->storage = new MIUWPF_Tests_Fake_Storage();
		$this->field   = new MIUWPF_Field(
			$this->storage,
			new MIUWPF_Validator( $this->storage ),
			new MIUWPF_Email_Attachments(),
			new MIUWPF_Assets(),
			new MIUWPF_Submission()
		);

		$this->process = (object) array(
			'errors' => array(),
			'fields' => array(),
		);
		Functions\when( 'wpforms' )->justReturn( (object) array( 'process' => $this->process ) );
	}

	private function form_data(): array {
		return array(
			'id'     => '7',
			'fields' => array(
				3 => array(
					'id'       => '3',
					'label'    => 'Photos',
					'required' => '1',
				),
			),
		);
	}

	public function test_type_is_set() {
		$this->assertSame( 'miuwpf_multi_image', $this->field->type );
	}

	public function test_validate_reports_a_missing_required_image() {
		$this->field->validate( 3, '', $this->form_data() );

		$this->assertSame( 'Please upload at least one image.', $this->process->errors[7][3] );
	}

	public function test_validate_accepts_a_stored_token() {
		$this->storage->put( self::TOKEN, 100 );

		$this->field->validate( 3, array( self::TOKEN ), $this->form_data() );

		$this->assertSame( array(), $this->process->errors );
	}

	public function test_format_saves_each_valid_token_once() {
		$this->storage->set_promote_result(
			array(
				'url'  => 'http://example.test/photo.png',
				'file' => '/uploads/photo.png',
			)
		);

		$this->field->format( 3, array( self::TOKEN, self::TOKEN, 'not a token' ), $this->form_data() );

		$this->assertSame(
			array(
				'name'  => 'Photos',
				'value' => 'http://example.test/photo.png',
				'id'    => 3,
				'type'  => 'miuwpf_multi_image',
			),
			$this->process->fields[3]
		);
	}

	public function test_format_accepts_a_field_without_images() {
		$this->field->format( 3, null, $this->form_data() );

		$this->assertSame( '', $this->process->fields[3]['value'] );
	}
}
