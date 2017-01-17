<?php

if( !class_exists( 'WC_Payever_Order_Changes' ) ) :
    class WC_Payever_Order_Changes extends Payever_Payment_Gateway {
        public function __construct() {
            $this->global_settings = wc_payever_global_configurations();
            add_action( 'woocommerce_order_status_changed', array( $this, 'cancel_transaction' ), 0, 3 );
            //add_action( 'admin_notices', array( $this, 'payever_error_notice' ) );
        }

        public function cancel_transaction($order_id, $old_status, $new_status) {
            if($new_status == 'cancelled' && $old_status != 'pending') {
                $payeverApi = $this->getPayeverApi();
                $auth = $payeverApi->authenticationRequest($payeverApi::API_PAYMENT_ACTIONS);

                $errors = $payeverApi->getErrors();
                $request = $payeverApi->getRequests();

                $payment_method = get_post_meta( $order_id, '_payment_method', true );
                if($payment_method == 'payever_santander_installment_no' || $payment_method == 'payever_santander_invoice_no') {

                    $payment_id = get_post_meta( $order_id, 'payment_id', true );
                    $cancelResponse = $payeverApi->cancelPaymentRequest($payment_id);
                    $order = new WC_Order($order_id);
                    if($cancelResponse->call->status != 'success') {
                        $order->add_order_note(__('<p style="color: red;">Error: "'. $cancelResponse->call->message .'" for payment ID:<br> '.$payment_id.'</p>', 'wc-payever' ));
                        /*
                        $old_status = 'wc-' === substr( $old_status, 0, 3 ) ? substr( $old_status, 3 ) : $old_status;
                        if (version_compare(WOOCOMMERCE_VERSION, '2.2.0', '>=')) {
                            $order->update_status('wc-'. $old_status, '<p style="color: red;">'. $cancelResponse->call->message. '</p>');
                        } else {
                            $order->update_status($old_status, '<p style="color: red;">'. $cancelResponse->call->message. '</p>');
                        }*/
                    } else {
                        $order->add_order_note(__('<p style="color: green;">Transaction cancelled successfully</p>', 'wc-payever' ) );
                    }
                }
            }
        }
    }
endif;