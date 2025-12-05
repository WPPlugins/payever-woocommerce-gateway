<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Payments_Api_Client_Trait' ) ) {
	return;
}

use Payever\Sdk\Payments\PaymentsApiClient;

trait Payever_Payments_Api_Client_Trait {

	/** @var PaymentsApiClient */
	private $payments_api_client;

	/**
	 * @param PaymentsApiClient $payments_api_client
	 * @return $this
	 * @internal
	 */
	public function set_payments_api_client( PaymentsApiClient $payments_api_client ) {
		$this->payments_api_client = $payments_api_client;

		return $this;
	}

	/**
	 * @return PaymentsApiClient
	 * @throws Exception
	 */
	private function get_payments_api_client() {
		return null === $this->payments_api_client
			? $this->payments_api_client = Payever_Api::get_instance()->get_payments_api_client()
			: $this->payments_api_client;
	}
}
