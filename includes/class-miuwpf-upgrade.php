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
 * Tells site owners that Multimage Pro exists, only where they already work
 * with this plugin: its row on the Plugins screen, and a "Pro" tab and one
 * line in the field's builder options.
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

		// Priority 20: after the option rows other extensions add at 10. The tab
		// comes before the note, because the tab's CSS hides the note that follows it.
		add_action( 'miuwpf_field_options', array( $this, 'builder_tab' ), 20 );
		add_action( 'miuwpf_field_options', array( $this, 'builder_note' ), 21 );
		add_action( 'wpforms_builder_enqueues', array( $this, 'tab_style' ) );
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
	 * Print a "Pro" tab that says what Multimage Pro adds.
	 *
	 * WPForms turns every .wpforms-field-option-group with a toggle link into a
	 * tab. This one has only text and a link: no switched-off options that look
	 * usable, because WordPress.org doesn't want locked features in free plugins.
	 *
	 * @return void
	 */
	public function builder_tab(): void {

		if ( $this->has_pro() ) {
			return;
		}

		$features = array(
			__( 'See all submissions and photos in a gallery inside WordPress', 'multimage-image-uploads-for-wpforms' ),
			__( 'Add a "Take photo" button that opens the phone camera', 'multimage-image-uploads-for-wpforms' ),
			__( 'Accept large photos, even when your server\'s upload limit is low', 'multimage-image-uploads-for-wpforms' ),
			__( 'Remove GPS location and camera data from photos', 'multimage-image-uploads-for-wpforms' ),
			__( 'Email one ZIP file or secret download links', 'multimage-image-uploads-for-wpforms' ),
			__( 'Convert to WebP, name files your way and delete old photos automatically', 'multimage-image-uploads-for-wpforms' ),
		);

		printf(
			'<div class="wpforms-field-option-group wpforms-field-option-group-miuwpf-upgrade"><a href="#" class="wpforms-field-option-group-toggle">%1$s</a><div class="wpforms-field-option-group-inner"><p class="miuwpf-upgrade-title">%2$s</p><ul>',
			esc_html__( 'Pro', 'multimage-image-uploads-for-wpforms' ),
			esc_html__( 'With Multimage Pro you can:', 'multimage-image-uploads-for-wpforms' )
		);

		foreach ( $features as $feature ) {
			printf( '<li>%s</li>', esc_html( $feature ) );
		}

		printf(
			'</ul><p>%1$s</p><p>%2$s</p></div></div>',
			esc_html__( 'Multimage Pro is a separate, paid add-on. This plugin keeps working without it.', 'multimage-image-uploads-for-wpforms' ),
			wp_kses_post( $this->link( __( 'See Multimage Pro', 'multimage-image-uploads-for-wpforms' ), 'wpforms-btn wpforms-btn-md wpforms-btn-orange' ) )
		);
	}

	/**
	 * Place and style the "Pro" tab.
	 *
	 * WPForms draws each tab label at a fixed spot (the last one, Smart Logic,
	 * at 281px), so an unknown tab would sit on top of "Advanced". The "closed"
	 * offset is the same spot minus the 400px wide sidebar, as in WPForms' CSS.
	 *
	 * @return void
	 */
	public function tab_style(): void {

		if ( $this->has_pro() ) {
			return;
		}

		$tab = '.wpforms-field-option-group-miuwpf-upgrade';
		$css = $tab . ' .wpforms-field-option-group-toggle{inset-inline-start:397px;max-width:80px}'
			. '.wpforms-panel-sidebar-closed ' . $tab . ' .wpforms-field-option-group-toggle{inset-inline-start:-3px;max-width:80px}'
			. $tab . ' p,' . $tab . ' li{margin:0 0 10px;font-size:14px;line-height:1.5}'
			. $tab . ' ul{margin:0 0 20px;padding-inline-start:18px;list-style:disc}'
			. $tab . ' .miuwpf-upgrade-title{font-size:16px;font-weight:600}'
			. $tab . ' .wpforms-btn{display:inline-block;margin-top:10px}'
			// The tab already says it all, so the short note is not needed below it.
			. $tab . '.active~.miuwpf-pro-note{display:none}';

		// The tab positions live in WPForms' "fields" builder stylesheet.
		$handle = wp_style_is( 'wpforms-builder-fields', 'registered' ) ? 'wpforms-builder-fields' : 'wpforms-builder';

		wp_add_inline_style( $handle, $css );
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
	 * @param string $text      Link text, not escaped yet.
	 * @param string $css_class CSS classes for the link.
	 *
	 * @return string Escaped HTML.
	 */
	private function link( string $text, string $css_class = '' ): string {
		return sprintf(
			'<a href="%1$s" class="%2$s" target="_blank" rel="noopener noreferrer">%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_url( self::URL ),
			esc_attr( $css_class ),
			esc_html( $text ),
			esc_html__( '(opens in a new tab)', 'multimage-image-uploads-for-wpforms' )
		);
	}
}
