<?php
/**
 * Tests for MIUWPF_Html::data_attrs() (output of the miuwpf_field_display_attrs filter).
 *
 * @package MIUWPF
 */

final class HtmlTest extends MIUWPF_TestCase {

	public function test_data_attributes_are_output_in_order_with_a_leading_space() {
		$html = MIUWPF_Html::data_attrs(
			array(
				'data-max'  => 5,
				'data-exts' => 'jpg,png',
			)
		);

		$this->assertSame( ' data-max="5" data-exts="jpg,png"', $html );
	}

	public function test_values_are_escaped() {
		$html = MIUWPF_Html::data_attrs( array( 'data-x' => '"><script>alert(1)</script>' ) );

		$this->assertSame( ' data-x="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html );
	}

	public function test_names_that_are_not_data_attributes_are_dropped() {
		$html = MIUWPF_Html::data_attrs(
			array(
				'class'             => 'x',
				'onclick'           => 'alert(1)',
				'style'             => 'display:none',
				'data-a onclick'    => 'alert(1)',
				'data-"><script>'   => 'x',
				'data-'             => 'x',
				'data-wp-on--click' => 'actions.open',
			)
		);

		$this->assertSame( ' data-wp-on--click="actions.open"', $html );
	}

	public function test_names_are_lowercased() {
		$this->assertSame( ' data-max="5"', MIUWPF_Html::data_attrs( array( 'DATA-MAX' => 5 ) ) );
	}

	public function test_booleans_become_1_or_0_and_non_scalars_are_skipped() {
		$html = MIUWPF_Html::data_attrs(
			array(
				'data-on'   => true,
				'data-off'  => false,
				'data-list' => array( 1, 2 ),
				'data-null' => null,
			)
		);

		$this->assertSame( ' data-on="1" data-off="0"', $html );
	}

	public function test_an_empty_array_gives_an_empty_string() {
		$this->assertSame( '', MIUWPF_Html::data_attrs( array() ) );
	}
}
