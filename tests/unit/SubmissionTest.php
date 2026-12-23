<?php
/**
 * Tests for MIUWPF_Submission (the miuwpf_submission_complete action).
 *
 * @package MIUWPF
 */

use Brain\Monkey\Actions;

final class SubmissionTest extends MIUWPF_TestCase {

	public function test_register_hooks_listens_for_wpforms_process_complete() {

		Actions\expectAdded( 'wpforms_process_complete' )->once();

		( new MIUWPF_Submission() )->register_hooks();

		$this->addToAssertionCount( 1 );
	}

	public function test_complete_announces_every_field_with_saved_images() {

		$submission = new MIUWPF_Submission();
		$image      = array(
			'url'  => 'http://example.test/a.jpg',
			'file' => '/u/a.jpg',
		);

		$submission->collect( 3, array( $image ) );
		$submission->collect( 5, array() );

		Actions\expectDone( 'miuwpf_submission_complete' )
			->once()
			->with( array( 3 => array( $image ) ), array( 'f' ), array( 'e' ), array( 'id' => 9 ) );

		$submission->complete( array( 'f' ), array( 'e' ), array( 'id' => 9 ), 0 );

		$this->addToAssertionCount( 1 );
	}

	public function test_complete_stays_quiet_when_no_images_were_saved() {

		$submission = new MIUWPF_Submission();
		$submission->collect( 3, array() );

		Actions\expectDone( 'miuwpf_submission_complete' )->never();

		$submission->complete( array(), array(), array(), 0 );

		$this->addToAssertionCount( 1 );
	}

	public function test_complete_resets_so_the_next_submission_starts_clean() {

		$submission = new MIUWPF_Submission();
		$submission->collect(
			3,
			array(
				array(
					'url'  => 'u',
					'file' => 'f',
				),
			)
		);

		Actions\expectDone( 'miuwpf_submission_complete' )->once();

		$submission->complete( array(), array(), array(), 0 );
		$submission->complete( array(), array(), array(), 0 );

		$this->addToAssertionCount( 1 );
	}
}
