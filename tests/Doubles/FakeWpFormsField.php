<?php
/**
 * Stand-in for WPForms' base field class: calls init() like the real one.
 *
 * @package MIUWPF
 */

abstract class WPForms_Field {

	/** @var string */
	public $name;

	/** @var string */
	public $type;

	/** @var string */
	public $icon;

	/** @var int */
	public $order;

	/** @var string */
	public $group;

	public function __construct( $init = true ) {
		$this->init();
	}

	abstract public function init();
}
