<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Action_Decider_Wrapper_Trait' ) ) {
	return;
}

trait Payever_Action_Decider_Wrapper_Trait {

	/** @var Payever_Action_Decider_Wrapper */
	private $action_decider_wrapper;

	/**
	 * @param Payever_Action_Decider_Wrapper $action_decider_wrapper
	 *
	 * @return $this
	 * @codeCoverageIgnore
	 * @codeCoverageIgnorecatch
	 */
	public function set_action_decider_wrapper( Payever_Action_Decider_Wrapper $action_decider_wrapper ) {
		$this->action_decider_wrapper = $action_decider_wrapper;

		return $this;
	}

	/**
	 * @return Payever_Action_Decider_Wrapper
	 * @codeCoverageIgnore
	 */
	private function get_action_decider_wrapper() {
		return null === $this->action_decider_wrapper
			? $this->action_decider_wrapper = new Payever_Action_Decider_Wrapper()
			: $this->action_decider_wrapper;
	}
}
