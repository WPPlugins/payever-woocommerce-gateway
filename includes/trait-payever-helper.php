<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Helper_Trait {

	/** @var Payever_Helper */
	private $helper;

	/**
	 * @param Payever_Helper $helper
	 *
	 * @return $this
	 * @internal
	 */
	public function set_helper( Payever_Helper $helper ) {
		$this->helper = $helper;

		return $this;
	}

	/**
	 * @return Payever_Helper
	 * @codeCoverageIgnore
	 */
	protected function get_helper() {
		return null === $this->helper
			? $this->helper = Payever_Helper::instance()
			: $this->helper;
	}
}
