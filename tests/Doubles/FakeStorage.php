<?php
/**
 * In-memory MIUWPF_Storage test double, keyed by token value.
 *
 * @package MIUWPF
 */

final class MIUWPF_Tests_Fake_Storage implements MIUWPF_Storage {

	/** @var array<string,int> Token value => size in bytes. */
	private $sizes = array();

	/** @var bool */
	public $cleanup_called = false;

	/** @var bool What store_upload() returns; set false to simulate a failed store. */
	public $store_result = true;

	/** @var string[] Paths passed to store_upload(), in order. */
	public $stored_paths = array();

	/** @var array|null Fixed return value for promote(), when set. */
	private $promote_result = null;

	/**
	 * Register a token as "existing" with a given size.
	 *
	 * @param string $token_value Token value.
	 * @param int    $size        Size in bytes.
	 */
	public function put( $token_value, $size ) {
		$this->sizes[ $token_value ] = $size;
	}

	public function set_promote_result( $result ) {
		$this->promote_result = $result;
	}

	public function store_upload( string $tmp_name, MIUWPF_Token $token ): bool {
		$this->stored_paths[] = $tmp_name;

		if ( ! $this->store_result ) {
			return false;
		}

		$size = filesize( $tmp_name );

		$this->sizes[ $token->value() ] = false !== $size ? $size : 0;

		return true;
	}

	public function exists( MIUWPF_Token $token ): bool {
		return isset( $this->sizes[ $token->value() ] );
	}

	public function size( MIUWPF_Token $token ): int {
		return isset( $this->sizes[ $token->value() ] ) ? $this->sizes[ $token->value() ] : 0;
	}

	public function path( MIUWPF_Token $token ): string {
		return '/fake-tmp/' . $token->value();
	}

	public function promote( MIUWPF_Token $token, ?MIUWPF_Field_Config $config = null, array $form_data = array() ): ?array {
		return $this->promote_result;
	}

	public function cleanup_stale(): void {
		$this->cleanup_called = true;
	}
}
