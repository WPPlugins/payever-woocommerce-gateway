<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Api_Payment_Service_Trait {
	/**
	 * @var Payever_Api_Payment_Service
	 */
	private $api_payment_service;

	/**
	 * @param Payever_Api_Payment_Service $service
	 *
	 * @return $this
	 * @internal
	 * @codeCoverageIgnore
	 */
	public function set_api_payment_service(
		Payever_Api_Payment_Service $service
	) {
		$this->api_payment_service = $service;

		return $this;
	}

	/**
	 * @return Payever_Api_Payment_Service
	 * @codeCoverageIgnore
	 */
	private function get_api_payment_service() {
		return null === $this->api_payment_service
			? $this->api_payment_service = new Payever_Api_Payment_Service()
			: $this->api_payment_service;
	}
}
