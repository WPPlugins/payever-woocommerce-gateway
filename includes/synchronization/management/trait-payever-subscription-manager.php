<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Subscription_Manager_Trait' ) ) {
	return;
}

trait Payever_Subscription_Manager_Trait {

	/** @var Payever_Subscription_Manager */
	private $subscription_manager;

	/**
	 * @param Payever_Subscription_Manager $subscription_manager
	 *
	 * @return $this
	 * @internal
	 */
	public function set_subscription_manager( Payever_Subscription_Manager $subscription_manager ) {
		$this->subscription_manager = $subscription_manager;

		return $this;
	}

	/**
	 * @return Payever_Subscription_Manager
	 * @codeCoverageIgnore
	 */
	private function get_subscription_manager() {
		return null === $this->subscription_manager
			? $this->subscription_manager = new Payever_Subscription_Manager()
			: $this->subscription_manager;
	}
}
