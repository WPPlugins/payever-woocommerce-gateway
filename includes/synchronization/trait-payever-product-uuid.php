<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Product_Uuid_Trait' ) ) {
	return;
}

trait Payever_Product_Uuid_Trait {

	/** @var Payever_Product_Uuid */
	private $product_uuid_manager;

	/**
	 * @param Payever_Product_Uuid $product_uuid_manager
	 *
	 * @return $this
	 * @internal
	 */
	public function set_product_uuid_manager( Payever_Product_Uuid $product_uuid_manager ) {
		$this->product_uuid_manager = $product_uuid_manager;

		return $this;
	}

	/**
	 * @return Payever_Product_Uuid
	 * @codeCoverageIgnore
	 */
	private function get_product_uuid_manager() {
		return null === $this->product_uuid_manager
			? $this->product_uuid_manager = new Payever_Product_Uuid()
			: $this->product_uuid_manager;
	}
}
