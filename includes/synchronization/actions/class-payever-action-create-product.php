<?php

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Synchronization_Action_Handler_CreateProduct' ) ) {
	return;
}

use Payever\Sdk\ThirdParty\Enum\ActionEnum;

class Payever_Synchronization_Action_Handler_CreateProduct extends Payever_Synchronization_Action_Handler_UpdateProduct {

	/**
	 * @inheritDoc
	 */
	public function getSupportedAction() {
		return ActionEnum::ACTION_CREATE_PRODUCT;
	}
}
