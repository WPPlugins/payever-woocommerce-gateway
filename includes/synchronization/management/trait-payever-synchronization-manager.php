<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Synchronization_Manager_Trait' ) ) {
	return;
}

trait Payever_Synchronization_Manager_Trait {

	/** @var Payever_Synchronization_Manager */
	private $sync_manager;

	/**
	 * @param Payever_Synchronization_Manager $sync_manager
	 *
	 * @return $this
	 * @internal
	 */
	public function set_synchronization_manager( Payever_Synchronization_Manager $sync_manager ) {
		$this->sync_manager = $sync_manager;

		return $this;
	}

	/**
	 * @return Payever_Synchronization_Manager
	 * @codeCoverageIgnore
	 */
	private function get_synchronization_manager() {
		return null === $this->sync_manager
			? $this->sync_manager = new Payever_Synchronization_Manager()
			: $this->sync_manager;
	}
}
