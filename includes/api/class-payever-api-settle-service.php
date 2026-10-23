<?php

defined( 'ABSPATH' ) || exit;

use Payever\Sdk\Payments\PaymentsApiClient;

// @codeCoverageIgnoreStart
if ( class_exists( 'Payever_Api_Settle_Service' ) ) {
	return;
}
// @codeCoverageIgnoreEnd

class Payever_Api_Settle_Service {
	use Payever_Helper_Trait;
	use Payever_Api_Wrapper_Trait;
	use Payever_Action_Decider_Wrapper_Trait;

	/**
	 * @var PaymentsApiClient
	 */
	private $api;

	/**
	 * @param bool $dry_run
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 */
	public function __construct( $dry_run = false ) {
		if ( $dry_run ) {
			return;
		}

		$this->api = $this->get_api_wrapper()->get_payments_api_client();
	}

	/**
	 * Do Settle transaction.
	 *
	 * @param WC_Order $order
	 *
	 * @return void
	 * @throws Exception
	 */
	public function settle( WC_Order $order ) {
		$payment_id = $this->get_helper()->get_payment_id( $order );
		if ( ! $payment_id ) {
			throw new \BadMethodCallException( 'Order does not have payment ID.' );
		}

		try {
			$this->api->settlePaymentRequest( $payment_id );
		} catch ( Exception $exception ) {
			// Reset tokens in case some of them caused this error.
			$this->api->getTokens()->clear()->save();

			throw $exception;
		}

		$order->add_order_note(
			sprintf(
			/* translators: %s: Order note */
				'<p style="color: green;">%s</p>',
				__( 'The settle was successfully processed.', 'payever-woocommerce-gateway' )
			)
		);
	}
}
