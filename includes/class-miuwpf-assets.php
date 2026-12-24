<?php
/**
 * Frontend asset registration and conditional enqueueing.
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the frontend script and style, and enqueues them only on pages that render the field.
 */
final class MIUWPF_Assets {

	/**
	 * Style handle.
	 */
	const HANDLE = 'miuwpf-frontend';

	/**
	 * Script module ID (an ES module using the Interactivity API).
	 */
	const MODULE = 'miuwpf-view';

	/**
	 * Attach WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register' ) );
	}

	/**
	 * Register (not enqueue) the assets.
	 *
	 * @return void
	 */
	public function register(): void {

		wp_register_style(
			self::HANDLE,
			MIUWPF_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			MIUWPF_VERSION
		);

		// Plain ES module, no build step: '@wordpress/interactivity' is resolved
		// by WordPress' import map.
		wp_register_script_module(
			self::MODULE,
			MIUWPF_PLUGIN_URL . 'assets/js/view.js',
			array( '@wordpress/interactivity' ),
			MIUWPF_VERSION
		);
	}

	/**
	 * Enqueue the registered assets (called when the field renders).
	 *
	 * @return void
	 */
	public function enqueue(): void {

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script_module( self::MODULE );

		// Classic wp.hooks, so extensions can filter the upload flow from their own scripts.
		wp_enqueue_script( 'wp-hooks' );

		// Read in the store with getConfig( 'miuwpf' ); printed once in the footer.
		wp_interactivity_config(
			'miuwpf',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( MIUWPF_Upload_Handler::NONCE ),
				'i18n'    => array(
					/* translators: %d: maximum number of images allowed. */
					'maxFiles'     => __( 'Maximum %d images allowed.', 'multimage-image-uploads-for-wpforms' ),
					/* translators: %s: name of the rejected file. */
					'badType'      => __( 'File type not allowed: %s', 'multimage-image-uploads-for-wpforms' ),
					/* translators: %s: name of the rejected file. */
					'tooLarge'     => __( 'Too large: %s', 'multimage-image-uploads-for-wpforms' ),
					'uploadFailed' => __( 'Upload failed. Please try again.', 'multimage-image-uploads-for-wpforms' ),
					'network'      => __( 'Upload failed. Check your connection.', 'multimage-image-uploads-for-wpforms' ),
					'uploading'    => __( 'uploading…', 'multimage-image-uploads-for-wpforms' ),
				),
			)
		);
	}
}
