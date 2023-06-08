<?php

use Payever\ExternalIntegration\Payments\Action\ActionDecider;
use Payever\ExternalIntegration\Payments\Base\PaymentsApiClientInterface;

class WC_Payever_Action_Decider_Wrapper {

	/**
	 * @param PaymentsApiClientInterface $api
	 *
	 * @return ActionDecider
	 */
	public function get_action_decider( PaymentsApiClientInterface $api ) {
		return new ActionDecider( $api );
	}
}
