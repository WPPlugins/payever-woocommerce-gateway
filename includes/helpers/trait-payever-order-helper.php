<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Order_Helper_Trait {
	/**
	 * @var Payever_Order_Helper
	 */
	protected $order_helper;

	/**
	 * @param Payever_Order_Helper $order_helper
	 *
	 * @return $this
	 * @internal
	 */
	public function set_order_helper( Payever_Order_Helper $order_helper ) {
		$this->order_helper = $order_helper;

		return $this;
	}

	/**
	 * @return Payever_Order_Helper
	 * @codeCoverageIgnore
	 */
	protected function get_order_helper() {
		if ( null === $this->order_helper ) {
			$this->order_helper = new Payever_Order_Helper();
		}

		return $this->order_helper;
	}
}
