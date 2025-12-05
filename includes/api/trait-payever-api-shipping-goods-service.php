<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Api_Shipping_Goods_Service_Trait {
	/**
	 * @var Payever_Api_Shipping_Goods_Service
	 */
	private $api_shipping_goods_service;

	/**
	 * @param Payever_Api_Shipping_Goods_Service $shipping_goods_service
	 *
	 * @return $this
	 * @internal
	 * @codeCoverageIgnore
	 */
	public function set_api_shipping_goods_service( Payever_Api_Shipping_Goods_Service $shipping_goods_service ) {
		$this->api_shipping_goods_service = $shipping_goods_service;

		return $this;
	}

	/**
	 * @return Payever_Api_Shipping_Goods_Service
	 * @codeCoverageIgnore
	 */
	protected function get_api_shipping_goods_service() {
		return null === $this->api_shipping_goods_service
			? $this->api_shipping_goods_service = new Payever_Api_Shipping_Goods_Service()
			: $this->api_shipping_goods_service;
	}
}
