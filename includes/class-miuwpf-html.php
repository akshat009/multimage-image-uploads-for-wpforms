<?php
/**
 * Small HTML helpers.
 *
 * @package MIUWPF
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds HTML attribute strings from (possibly filtered) arrays, safely.
 */
final class MIUWPF_Html {

	/**
	 * Build a string of data-* attributes, e.g. ` data-max="5" data-size="1024"`.
	 *
	 * Only data-* names are allowed, so a filter can add settings for scripts
	 * but can't add class, style or event handlers, or break the markup.
	 * Values are escaped; non-scalar values are skipped.
	 *
	 * @param array $attrs Attribute name => value.
	 *
	 * @return string Escaped attributes, each with a leading space.
	 */
	public static function data_attrs( array $attrs ): string {

		$html = '';

		foreach ( $attrs as $name => $value ) {

			$name = strtolower( (string) $name );

			if ( ! preg_match( '/^data-[a-z0-9_-]+$/', $name ) || ! is_scalar( $value ) ) {
				continue;
			}

			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			}

			$html .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}

		return $html;
	}
}
