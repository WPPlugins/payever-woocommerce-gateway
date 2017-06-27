<?php

if ( ! class_exists( 'WC_Payever_Order_Changes' ) ) :
	class WC_Payever_Order_Changes extends Payever_Payment_Gateway {
		public function __construct() {
			$this->global_settings = wc_payever_global_configurations();
			add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed_transaction' ), 0, 3 );
			//add_action( 'admin_notices', array( $this, 'payever_error_notice' ) );
		}

		public function order_status_changed_transaction( $order_id, $old_status, $new_status ) {
			$payeverApi = $this->getPayeverApi();
			$payment_method = get_post_meta( $order_id, '_payment_method', true );
			$payment_id     = get_post_meta( $order_id, 'payment_id', true );
			$shipped_status = get_option( 'payever_shipped_status' );
			$shipped_status = str_replace("wc-", "", $shipped_status);
			$order          = new WC_Order( $order_id );

			if ( $new_status == 'cancelled' && $old_status != 'pending' ) {
				if ( strpos($payment_method, 'santander') || strpos($payment_method, 'payex')) {
					$cancelResponse = $payeverApi->cancelPaymentRequest( $payment_id );
					if ( $cancelResponse->call->status != 'success' ) {
						$order->add_order_note( __( '<p style="color: red;">Error: "' . $cancelResponse->call->message . '" for payment ID:<br> ' . $payment_id . '</p>',
							'wc-payever' ) );
					} else {
						$order->add_order_note( __( '<p style="color: green;">Transaction cancelled successfully</p>',
							'wc-payever' ) );
					}
				}
			} elseif( $new_status == $shipped_status && $old_status != 'pending' ) {
				if ( strpos($payment_method, 'santander') || strpos($payment_method, 'payex')) {

					$shippedData = array(
						'shipping' => array(
							'customer_id' => $order->get_customer_id(),
							'invoice_id' => '',
							'invoice_date' => ''
						),
						'paymentId' => $payment_id
					);

					$payeverApi->shippingPaymentRequest($shippedData);
					$errors = $payeverApi->getErrors();
					if (!empty($errors)) {
						$order->add_order_note( __( '<p style="color: red;">Error: "' . $errors[0]. '" for payment ID:<br> ' . $payment_id . '</p>',
							'wc-payever' ) );
					} else {
						$order->add_order_note( __( '<p style="color: green;">Shipped successfully</p>',
							'wc-payever' ) );
					}
				}
			}
		}
	}
endif;