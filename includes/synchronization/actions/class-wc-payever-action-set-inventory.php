<?php

if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Synchronization_Action_Handler_SetInventory' ) ) {
	return;
}

use Payever\ExternalIntegration\Inventory\Http\MessageEntity\InventoryChangedEntity;
use Payever\ExternalIntegration\ThirdParty\Action\ActionPayload;
use Payever\ExternalIntegration\ThirdParty\Action\ActionResult;
use Payever\ExternalIntegration\ThirdParty\Enum\ActionEnum;

class WC_Payever_Synchronization_Action_Handler_SetInventory extends WC_Payever_Synchronization_Action_Handler_InventoryBase {

	/**
	 * @inheritdoc
	 */
	public function getSupportedAction() {
		return ActionEnum::ACTION_SET_INVENTORY;
	}

	/**
	 * @inheritdoc
	 *
	 * @throws Exception
	 */
	public function handle( ActionPayload $action_payload, ActionResult $action_result ) {
		/** @var InventoryChangedEntity $inventoryChangedEntity */
		$inventoryChangedEntity = $action_payload->getPayloadEntity();

		$this->change_stock(
			$inventoryChangedEntity->getSku(),
			$inventoryChangedEntity->getStock()
		);

		$action_result->incrementUpdated();
	}
}
