<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Api_Invoice_Service_Trait {
	/**
	 * @var Payever_Api_Invoice_Service
	 */
	private $api_invoice_service;

	/**
	 * @param Payever_Api_Invoice_Service $service
	 *
	 * @return $this
	 * @internal
	 * @codeCoverageIgnore
	 */
	public function set_api_invoice_service( Payever_Api_Invoice_Service $service ) {
		$this->api_invoice_service = $service;

		return $this;
	}

	/**
	 * @return Payever_Api_Invoice_Service
	 * @codeCoverageIgnore
	 */
	protected function get_api_invoice_service() {
		return null === $this->api_invoice_service
			? $this->api_invoice_service = new Payever_Api_Invoice_Service()
			: $this->api_invoice_service;
	}
}
