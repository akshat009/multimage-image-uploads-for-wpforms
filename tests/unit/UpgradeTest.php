<?php
/**
 * Tests for MIUWPF_Upgrade: the links to Multimage Pro.
 *
 * @package MIUWPF
 */

use Brain\Monkey\Functions;

final class UpgradeTest extends MIUWPF_TestCase {

	protected function set_up() {
		parent::set_up();
		// The other escaping and translation functions come from wp-stubs.php.
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'wp_kses_post' )->returnArg();
	}

	public function test_hooks_use_this_plugins_own_row() {
		Functions\when( 'plugin_basename' )->justReturn( 'multimage/multimage.php' );

		$upgrade = new MIUWPF_Upgrade();
		$upgrade->register_hooks();

		$this->assertNotFalse( has_filter( 'plugin_action_links_multimage/multimage.php', array( $upgrade, 'action_link' ) ) );
		$this->assertSame( 20, has_action( 'miuwpf_field_options', array( $upgrade, 'builder_note' ) ) );
	}

	private function note(): string {
		ob_start();
		( new MIUWPF_Upgrade() )->builder_note();

		return (string) ob_get_clean();
	}

	public function test_action_link_is_added_after_the_existing_links() {
		$links = ( new MIUWPF_Upgrade() )->action_link( array( 'deactivate' => '<a href="#">Deactivate</a>' ) );

		$this->assertSame( array( 'deactivate', 'miuwpf-pro' ), array_keys( $links ) );
		$this->assertStringContainsString( 'href="' . MIUWPF_Upgrade::URL . '"', $links['miuwpf-pro'] );
		$this->assertStringContainsString( 'Upgrade to Pro', $links['miuwpf-pro'] );
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $links['miuwpf-pro'] );
	}

	public function test_action_link_leaves_a_broken_value_alone() {
		$this->assertNull( ( new MIUWPF_Upgrade() )->action_link( null ) );
	}

	public function test_builder_note_links_to_pro() {
		$html = $this->note();

		$this->assertStringContainsString( 'Multimage Pro adds a photo gallery', $html );
		$this->assertStringContainsString( 'href="' . MIUWPF_Upgrade::URL . '"', $html );
	}

	/**
	 * Runs alone: a constant can't be removed again for the other tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_both_links_are_hidden_when_pro_is_active() {
		define( 'MIUWPF_PRO_VERSION', '1.0.0' );

		$links = array( 'deactivate' => '<a href="#">Deactivate</a>' );

		$this->assertSame( $links, ( new MIUWPF_Upgrade() )->action_link( $links ) );
		$this->assertSame( '', $this->note() );
	}
}
