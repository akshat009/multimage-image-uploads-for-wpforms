<?php
/**
 * Tests for MIUWPF_Email_Attachments.
 *
 * @package MIUWPF
 */

use Brain\Monkey\Filters;

final class EmailAttachmentsTest extends MIUWPF_TestCase {

	public function test_register_hooks_adds_the_email_atts_filter() {

		Filters\expectAdded( 'wpforms_entry_email_atts' )->once();
		Filters\expectAdded( 'wpforms_emails_send_email_data' )->once();

		( new MIUWPF_Email_Attachments() )->register_hooks();

		// Brain Monkey's expectation is verified in tear_down(); this just
		// keeps PHPUnit from flagging the test as performing no assertions.
		$this->addToAssertionCount( 1 );
	}

	public function test_filter_email_returns_email_unmodified_when_nothing_collected() {

		$email      = array( 'subject' => 'Hi' );
		$attachments = new MIUWPF_Email_Attachments();

		$result = $attachments->filter_email( $email, array(), array(), array() );

		$this->assertSame( $email, $result );
	}

	public function test_filter_email_adds_collected_paths_as_attachments() {

		$attachments = new MIUWPF_Email_Attachments();
		$attachments->collect( 1, array( '/uploads/a.jpg', '/uploads/b.jpg' ) );

		$result = $attachments->filter_email( array( 'subject' => 'Hi' ), array(), array(), array() );

		$this->assertSame( array( '/uploads/a.jpg', '/uploads/b.jpg' ), $result['attachments'] );
		$this->assertSame( 'Hi', $result['subject'] );
	}

	public function test_filter_email_merges_paths_collected_from_multiple_fields() {

		$attachments = new MIUWPF_Email_Attachments();
		$attachments->collect( 1, array( '/uploads/a.jpg' ) );
		$attachments->collect( 2, array( '/uploads/b.jpg', '/uploads/c.jpg' ) );

		$result = $attachments->filter_email( array(), array(), array(), array() );

		$this->assertCount( 3, $result['attachments'] );
		$this->assertContains( '/uploads/a.jpg', $result['attachments'] );
		$this->assertContains( '/uploads/b.jpg', $result['attachments'] );
		$this->assertContains( '/uploads/c.jpg', $result['attachments'] );
	}

	public function test_filter_email_appends_to_pre_existing_attachments() {

		$attachments = new MIUWPF_Email_Attachments();
		$attachments->collect( 1, array( '/uploads/new.jpg' ) );

		$result = $attachments->filter_email( array( 'attachments' => array( '/uploads/existing.pdf' ) ), array(), array(), array() );

		$this->assertSame( array( '/uploads/existing.pdf', '/uploads/new.jpg' ), $result['attachments'] );
	}

	public function test_collecting_again_for_the_same_field_id_replaces_rather_than_merges() {

		$attachments = new MIUWPF_Email_Attachments();
		$attachments->collect( 1, array( '/uploads/first.jpg' ) );
		$attachments->collect( 1, array( '/uploads/second.jpg' ) );

		$result = $attachments->filter_email( array(), array(), array(), array() );

		$this->assertSame( array( '/uploads/second.jpg' ), $result['attachments'] );
	}

	public function test_collect_normalizes_the_field_id_with_absint() {

		$attachments = new MIUWPF_Email_Attachments();
		$attachments->collect( '5', array( '/uploads/a.jpg' ) );
		$attachments->collect( 5, array( '/uploads/b.jpg' ) );

		$result = $attachments->filter_email( array(), array(), array(), array() );

		// Both calls resolve to the same integer key, so the second replaces the first.
		$this->assertSame( array( '/uploads/b.jpg' ), $result['attachments'] );
	}

	public function test_collecting_an_empty_array_still_results_in_no_attachments_key() {

		$attachments = new MIUWPF_Email_Attachments();
		$attachments->collect( 1, array() );

		$result = $attachments->filter_email( array( 'subject' => 'Hi' ), array(), array(), array() );

		$this->assertArrayNotHasKey( 'attachments', $result );
	}

	private function mailer( $form_id, $notification_id ) {
		return (object) array(
			'form_data'       => array( 'id' => $form_id ),
			'notification_id' => $notification_id,
		);
	}

	private function ready_to_send( array $paths ) {
		$attachments = new MIUWPF_Email_Attachments();
		$attachments->collect( 1, $paths );
		$attachments->filter_email( array(), array(), array(), array( 'id' => '12' ), 1 );
		return $attachments;
	}

	public function test_attach_gives_wpforms_the_existing_files_once() {

		$attachments = $this->ready_to_send( array( __FILE__, '/uploads/missing.jpg' ) );
		$mailer      = $this->mailer( 12, 1 );

		$this->assertSame( array( __FILE__ ), $attachments->attach( array( 'attachments' => array() ), $mailer )['attachments'] );
		$this->assertSame( array( __FILE__ ), $attachments->attach( array( 'attachments' => array( __FILE__ ) ), $mailer )['attachments'] );
		$this->assertSame( array( '/a.pdf', '/b.pdf', __FILE__ ), $attachments->attach( array( 'attachments' => "/a.pdf\n/b.pdf" ), $mailer )['attachments'] );
	}

	public function test_attach_never_adds_files_to_another_email() {

		$attachments = $this->ready_to_send( array( __FILE__ ) );
		$data        = array( 'attachments' => array() );

		$this->assertSame( $data, $attachments->attach( $data, $this->mailer( 12, 2 ) ) );
		$this->assertSame( $data, $attachments->attach( $data, $this->mailer( 13, 1 ) ) );
		$this->assertSame( $data, $attachments->attach( $data, (object) array() ) );
		$this->assertSame( $data, $attachments->attach( $data ) );
	}

	public function test_the_next_notification_does_not_inherit_files() {

		$attachments = $this->ready_to_send( array( __FILE__ ) );
		$attachments->collect( 1, array() );
		$attachments->filter_email( array(), array(), array(), array( 'id' => 12 ), 1 );

		$this->assertSame( array(), $attachments->attach( array(), $this->mailer( 12, 1 ) ) );
	}
}
