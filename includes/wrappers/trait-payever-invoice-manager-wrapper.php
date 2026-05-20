<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Invoice_Manager_Wrapper_Trait' ) ) {
	return;
}

trait Payever_Invoice_Manager_Wrapper_Trait {

	/**
	 * @var Payever_Invoice_Manager
	 */
	private $invoice_manager_wrapper;

	/**
	 * @param Payever_Invoice_Manager $invoice_manager_wrapper
	 *
	 * @return $this
	 * @internal
	 */
	public function set_invoice_manager_wrapper( Payever_Invoice_Manager $invoice_manager_wrapper ) {
		$this->invoice_manager_wrapper = $invoice_manager_wrapper;

		return $this;
	}

	/**
	 * @return Payever_Invoice_Manager
	 * @codeCoverageIgnore
	 */
	protected function get_invoice_manager_wrapper() {
		return null === $this->invoice_manager_wrapper
			? $this->invoice_manager_wrapper = new Payever_Invoice_Manager()
			: $this->invoice_manager_wrapper;
	}
}
