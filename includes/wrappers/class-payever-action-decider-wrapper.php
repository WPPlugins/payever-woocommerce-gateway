<?php

defined( 'ABSPATH' ) || exit;

use Payever\Sdk\Payments\Action\ActionDecider;
use Payever\Sdk\Payments\Base\PaymentsApiClientInterface;

class Payever_Action_Decider_Wrapper {

	/**
	 * @param PaymentsApiClientInterface $api
	 *
	 * @return ActionDecider
	 */
	public function get_action_decider( PaymentsApiClientInterface $api ) {
		return new ActionDecider( $api );
	}
}
