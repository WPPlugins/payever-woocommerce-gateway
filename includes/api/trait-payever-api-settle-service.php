<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Api_Settle_Service_Trait {
	/**
	 * @var Payever_Api_Settle_Service
	 */
	private $api_settle_service;

	/**
	 * @param Payever_Api_Settle_Service $service
	 *
	 * @return $this
	 * @internal
	 * @codeCoverageIgnore
	 */
	public function set_api_settle_service( Payever_Api_Settle_Service $service ) {
		$this->api_settle_service = $service;

		return $this;
	}

	/**
	 * @return Payever_Api_Settle_Service
	 * @codeCoverageIgnore
	 */
	protected function get_api_settle_service() {
		return null === $this->api_settle_service
			? $this->api_settle_service = new Payever_Api_Settle_Service()
			: $this->api_settle_service;
	}
}
