<?php
/**
 * Composition root.
 *
 * The only place where concrete classes are instantiated and wired
 * together. Every other class receives its dependencies through its
 * constructor and attaches its own hooks via register_hooks().
 *
 * @package MIUWPF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap: creates the services and wires their hooks.
 */
final class MIUWPF_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Storage service.
	 *
	 * @var MIUWPF_Storage
	 */
	private MIUWPF_Storage $storage;

	/**
	 * Assets service.
	 *
	 * @var MIUWPF_Assets
	 */
	private MIUWPF_Assets $assets;

	/**
	 * Email attachments service.
	 *
	 * @var MIUWPF_Email_Attachments
	 */
	private MIUWPF_Email_Attachments $email;

	/**
	 * Submission collector.
	 *
	 * @var MIUWPF_Submission
	 */
	private MIUWPF_Submission $submission;

	/**
	 * Upload handler (AJAX endpoint and shared ingest path), null until boot().
	 *
	 * @var MIUWPF_Upload_Handler|null
	 */
	private ?MIUWPF_Upload_Handler $upload_handler = null;

	/**
	 * Get the shared instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {}

	/**
	 * Wire services and attach hooks.
	 *
	 * @return void
	 */
	public function boot(): void {

		$this->storage = new MIUWPF_Temp_Storage();
		$this->assets  = new MIUWPF_Assets();
		$this->email      = new MIUWPF_Email_Attachments();
		$this->submission = new MIUWPF_Submission();

		$this->upload_handler = new MIUWPF_Upload_Handler( $this->storage );

		$this->assets->register_hooks();
		$this->email->register_hooks();
		$this->submission->register_hooks();
		$this->upload_handler->register_hooks();
		( new MIUWPF_Upgrade() )->register_hooks();

		// On init, like WPForms' own fields: the field constructor translates its
		// name, and translating on wpforms_loaded (during plugins_loaded) is too early (WP 6.7+ notice).
		add_action( 'init', array( $this, 'register_field' ) );
	}

	/**
	 * Register the WPForms field once WPForms is available.
	 *
	 * @return void
	 */
	public function register_field(): void {

		if ( ! class_exists( 'WPForms_Field' ) ) {
			return;
		}

		require_once MIUWPF_PLUGIN_DIR . 'includes/class-miuwpf-field.php';

		new MIUWPF_Field(
			$this->storage,
			new MIUWPF_Validator( $this->storage ),
			$this->email,
			$this->assets,
			$this->submission
		);
	}

	/**
	 * Turn a file already on the server into an upload token.
	 *
	 * For extensions that build a file on the server (e.g. from chunks) instead
	 * of receiving it as one PHP upload. Runs exactly the same checks as the
	 * AJAX upload. The file is moved into temp storage.
	 *
	 * The parameters have no type on purpose: other plugins call this, and a
	 * wrong value must be rejected (null), not end the request with a TypeError.
	 *
	 * @since 2.0.0
	 *
	 * @param string $path Absolute path of the file.
	 * @param string $name Original file name.
	 *
	 * @return string|null Token value, or null if the file was rejected or the plugin is not booted.
	 */
	public function ingest_file( $path, $name ): ?string {

		if ( null === $this->upload_handler ) {
			return null;
		}

		$result = $this->upload_handler->ingest( $path, $name );

		return $result['token']?->value();
	}
}
