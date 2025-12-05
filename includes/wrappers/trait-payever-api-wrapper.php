<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Api_Wrapper_Trait' ) ) {
	return;
}

trait Payever_Api_Wrapper_Trait {

	/** @var Payever_API_Wrapper */
	private $api_wrapper;

	/**
	 * @param Payever_API_Wrapper $api_wrapper
	 *
	 * @return $this
	 * @codeCoverageIgnore
	 */
	public function set_api_wrapper( Payever_API_Wrapper $api_wrapper ) {
		$this->api_wrapper = $api_wrapper;

		return $this;
	}

	/**
	 * @return Payever_API_Wrapper
	 * @codeCoverageIgnore
	 */
	protected function get_api_wrapper() {
		return null === $this->api_wrapper
			? $this->api_wrapper = new Payever_API_Wrapper()
			: $this->api_wrapper;
	}
}
