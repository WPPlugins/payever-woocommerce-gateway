<?php

use Payever\ExternalIntegration\Payments\PaymentsApiClient;
use Psr\Log\LogLevel;

class WC_Payever_API_Wrapper {

	/**
	 * @return \Payever\ExternalIntegration\Payments\PaymentsApiClient
	 * @throws Exception
	 */
	public function get_payments_api_client() {
		return WC_Payever_Api::getInstance()->getPaymentsApiClient();
	}

	/**
	 * @return \Payever\ExternalIntegration\Core\Http\ResponseEntity
	 * @throws Exception
	 */
	public function get_response_entity() {
		$pluginsApiClient = WC_Payever_Api::getInstance()->getPluginsApiClient();
		$pluginsApiClient->setHttpClientRequestFailureLogLevelOnce( LogLevel::NOTICE );

		return $pluginsApiClient->getLatestPluginVersion()->getResponseEntity();
	}

	/**
	 * @param PaymentsApiClient $apiClient
	 * @param int $paymentId
	 * @param mixed $amount
	 *
	 * @return mixed
	 * @throws Exception
	 */
	public function refund_payment_request( $apiClient, $paymentId, $amount ) {
		return $apiClient->refundPaymentRequest( $paymentId, $amount );
	}

	/**
	 * @param PaymentsApiClient $apiClient
	 * @param int $paymentId
	 * @param mixed $items
	 *
	 * @return mixed
	 * @throws Exception
	 */
	public function refund_items_payment_request( $apiClient, $paymentId, $items ) {
		return $apiClient->refundItemsPaymentRequest( $paymentId, $items );
	}
}
