<?php
/**
 * Links to the paid add-on, Multimage Pro.
 *
 * @package MIUWPF
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells site owners that Multimage Pro exists, in two quiet places: the
 * plugin's row on the Plugins screen and below the field's builder options.
 *
 * Why no admin notices: WordPress.org asks plugins not to fill the dashboard
 * with upgrade prompts, and nothing here is urgent.
 */
final class MIUWPF_Upgrade {

	/**
	 * Page that describes Multimage Pro.
	 */
	public const URL = 'https://multimage.asaxenadev.com/';

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'plugin_action_links_' . plugin_basename( MIUWPF_PLUGIN_FILE ), array( $this, 'action_link' ) );

		// Priority 20: after the option rows other extensions add at 10.
		add_action( 'miuwpf_field_options', array( $this, 'builder_note' ), 20 );
	}

	/**
	 * Add "Upgrade to Pro" to the plugin's row on the Plugins screen.
	 *
	 * The parameter has no type on purpose: another plugin's filter may have
	 * returned something else than an array, and that must not end the request.
	 *
	 * @param string[] $links Action links.
	 *
	 * @return string[]
	 */
	public function action_link( $links ) {

		if ( ! is_array( $links ) || $this->has_pro() ) {
			return $links;
		}

		$links['miuwpf-pro'] = $this->link( __( 'Upgrade to Pro', 'multimage-image-uploads-for-wpforms' ) );

		return $links;
	}

	/**
	 * Print one line below the field's options in the form builder.
	 *
	 * @return void
	 */
	public function builder_note(): void {

		if ( $this->has_pro() ) {
			return;
		}

		printf(
			'<p class="miuwpf-pro-note" style="margin:0;padding:15px 20px;font-size:13px;line-height:1.5;">%1$s %2$s</p>',
			esc_html__( 'Multimage Pro adds a photo gallery, a phone camera button and large uploads.', 'multimage-image-uploads-for-wpforms' ),
			wp_kses_post( $this->link( __( 'See Multimage Pro', 'multimage-image-uploads-for-wpforms' ) ) )
		);
	}

	/**
	 * Is Multimage Pro active on this site?
	 *
	 * Checked when the links are shown, not in register_hooks(): Pro may load
	 * after this plugin, so its constant can still be missing at that point.
	 *
	 * @return bool
	 */
	private function has_pro(): bool {
		return defined( 'MIUWPF_PRO_VERSION' );
	}

	/**
	 * Build a link to the Pro page that opens in a new tab.
	 *
	 * @param string $text Link text, not escaped yet.
	 *
	 * @return string Escaped HTML.
	 */
	private function link( string $text ): string {
		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a>',
			esc_url( self::URL ),
			esc_html( $text ),
			esc_html__( '(opens in a new tab)', 'multimage-image-uploads-for-wpforms' )
		);
	}
}
