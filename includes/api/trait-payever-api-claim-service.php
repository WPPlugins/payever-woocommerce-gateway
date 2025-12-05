<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Api_Claim_Service_Trait {
	/**
	 * @var Payever_Api_Claim_Service
	 */
	private $api_claim_service;

	/**
	 * @param Payever_Api_Claim_Service $api_claim_service
	 *
	 * @return $this
	 * @internal
	 * @codeCoverageIgnore
	 */
	public function set_api_claim_service( Payever_Api_Claim_Service $api_claim_service ) {
		$this->api_claim_service = $api_claim_service;

		return $this;
	}

	/**
	 * @return Payever_Api_Claim_Service
	 * @codeCoverageIgnore
	 */
	protected function get_api_claim_service() {
		return null === $this->api_claim_service
			? $this->api_claim_service = new Payever_Api_Claim_Service()
			: $this->api_claim_service;
	}
}
