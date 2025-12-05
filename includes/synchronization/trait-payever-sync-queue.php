<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Logger_Trait' ) ) {
	return;
}

trait Payever_Synchronization_Queue_Trait {

	/** @var Payever_Synchronization_Queue */
	private $sync_queue_manager;

	/**
	 * @param Payever_Synchronization_Queue $sync_queue_manager
	 *
	 * @return $this
	 * @internal
	 */
	public function set_sync_queue_manager( Payever_Synchronization_Queue $sync_queue_manager ) {
		$this->sync_queue_manager = $sync_queue_manager;

		return $this;
	}

	/**
	 * @return Payever_Synchronization_Queue
	 * @codeCoverageIgnore
	 */
	private function get_sync_queue_manager() {
		return null === $this->sync_queue_manager
			? $this->sync_queue_manager = new Payever_Synchronization_Queue()
			: $this->sync_queue_manager;
	}
}
