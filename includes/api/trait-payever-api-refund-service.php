<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Api_Refund_Service_Trait {
	/**
	 * @var Payever_Api_Refund_Service
	 */
	private $api_refund_service;

	/**
	 * @param Payever_Api_Refund_Service $api_refund_service
	 *
	 * @return $this
	 * @internal
	 * @codeCoverageIgnore
	 */
	public function set_api_refund_service( Payever_Api_Refund_Service $api_refund_service ) {
		$this->api_refund_service = $api_refund_service;

		return $this;
	}

	/**
	 * @return Payever_Api_Refund_Service
	 * @codeCoverageIgnore
	 */
	protected function get_api_refund_service() {
		return null === $this->api_refund_service
			? $this->api_refund_service = new Payever_Api_Refund_Service()
			: $this->api_refund_service;
	}
}
