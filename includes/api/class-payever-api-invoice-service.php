<?php

defined( 'ABSPATH' ) || exit;

use Payever\Sdk\Payments\PaymentsApiClient;
use Payever\Sdk\Payments\Action\ActionDecider;
use Payever\Sdk\Core\Http\ResponseEntity;

// @codeCoverageIgnoreStart
if ( class_exists( 'Payever_Api_Invoice_Service' ) ) {
	return;
}
// @codeCoverageIgnoreEnd

class Payever_Api_Invoice_Service {
	use Payever_Api_Wrapper_Trait;
	use Payever_Helper_Trait;
	use Payever_Order_Totals_Trait;
	use Payever_Payment_Action_Wrapper_Trait;

	/**
	 * @var PaymentsApiClient
	 */
	private $api;

	/**
	 * @var Payever_Payment_Action_Wrapper
	 */
	private $payment_action;

	/**
	 * @param bool $dry_run
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 */
	public function __construct( $dry_run = false ) {
		if ( $dry_run ) {
			return;
		}

		$this->api            = $this->get_api_wrapper()->get_payments_api_client();
		$this->payment_action = $this->get_payment_action_wrapper();
	}

	public function invoice( WC_Order $order, $amount ) {
		$payment_id = $this->get_helper()->get_payment_id( $order );
		if ( ! $payment_id ) {
			throw new \BadMethodCallException( 'Order does not have payment ID.' );
		}

		try {
			$this->api->invoicePaymentRequest(
				$payment_id,
				$amount,
				$this->payment_action->add_invoice_action( $order->get_id(), $amount )
			);
		} catch ( Exception $exception ) {
			// Reset tokens in case some of them caused this error.
			$this->api->getTokens()->clear()->save();

			throw $exception;
		}

		// Validate amount
		$this->validate_invoice_amount( $amount, $order );

		// Register requested amount per items
		$this->get_order_total_model()->partial_invoice( $amount, $order );

		$order->add_order_note(
			sprintf(
			/* translators: %s: Order note */
				'<p style="color: green;">%s</p>',
				__( 'The invoice was successfully processed.', 'payever-woocommerce-gateway' )
			)
		);
	}

	/**
	 * @param $amount
	 * @param WC_Order $order
	 *
	 * @return void
	 * @throws Exception
	 */
	private function validate_invoice_amount( &$amount, WC_Order $order ) {
		if ( $amount <= 0 ) {
			throw new \UnexpectedValueException(
				sprintf( 'Wrong amount %s value.', esc_html( $amount ) )
			);
		}

		$totals = $this->get_order_total_model()->get_totals( $order );
		if ( $amount > $totals['available_invoice'] ) {
			$amount = $totals['available_invoice'];
		}
	}
}
