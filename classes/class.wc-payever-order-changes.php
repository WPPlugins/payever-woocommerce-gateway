<?php

if (!class_exists('WC_Payever_Order_Changes')) :
    class WC_Payever_Order_Changes extends Payever_Payment_Gateway
    {
        public function __construct()
        {
            $this->global_settings = wc_payever_global_configurations();
            add_action('woocommerce_order_status_changed', array($this, 'order_status_changed_transaction'), 0, 3);
            //add_action( 'admin_notices', array( $this, 'payever_error_notice' ) );
        }

        public function order_status_changed_transaction($order_id, $old_status, $new_status)
        {
            $order = new WC_Order($order_id);
            if (version_compare(WOOCOMMERCE_VERSION, '3.0.0', '>=')) {
                $payment_method = $order->get_payment_method();
            } else {
                $payment_method = get_post_meta($order->id, '_payment_method', true);
            }

            if (strpos($payment_method, 'payever') !== false) {
                $payeverApi = ApiClientRegistry::load();
                $payment_id = get_post_meta($order_id, 'payment_id', true);
                $shipped_status = get_option('payever_shipped_status');
                $shipped_status = str_replace("wc-", "", $shipped_status);
                $payever_debug_log = new WC_Logger();

                if ($new_status == 'cancelled' && $old_status != 'pending'
                    && (strpos($payment_method, 'santander') || strpos($payment_method, 'payex'))
                ) {
                    $cancelResponse = $payeverApi->cancelPaymentRequest($payment_id);
                    $payever_debug_log->add('debugpayeverpayments', 'Cancel trigger:');
                    $payever_debug_log->add('debugpayeverpayments', print_r($payeverApi->getApiLogs(), true));
                    if ($cancelResponse->call->status == 'success') {
                        $order->add_order_note(__('<p style="color: green;">Transaction was cancelled successfully</p>',
                            'payever-woocommerce-gateway'));
                    } elseif (!empty($cancelResponse->call->message)) {
                        $order->add_order_note(__('<p style="color: red;">Error: "' . $cancelResponse->call->message . '" for payment ID:<br> ' . $payment_id . '</p>',
                            'payever-woocommerce-gateway'));
                    } else {
                        $order->add_order_note(__('<p style="color: red;">Error: Cancellation of transaction ' . $payment_id . ' is not allowed via API</p>',
                            'payever-woocommerce-gateway'));
                    }
                } elseif ($new_status == $shipped_status && $old_status != 'pending'
                    && (strpos($payment_method, 'santander') || strpos($payment_method, 'payex'))
                ) {

                    $shippedData = array(
                        'shipping' => array(
                            'customer_id' => $order->get_customer_id(),
                            'invoice_id' => '',
                            'invoice_date' => ''
                        ),
                        'paymentId' => $payment_id
                    );

                    $payeverApi->shippingPaymentRequest($shippedData);
                    $payever_debug_log->add('debugpayeverpayments', 'Shipping trigger:');
                    $payever_debug_log->add('debugpayeverpayments', print_r($payeverApi->getApiLogs(), true));
                    $errors = $payeverApi->getErrors();
                    if (!empty($errors)) {
                        $order->add_order_note(__('<p style="color: red;">Error: "' . $errors[0] . '" for payment ID:<br> ' . $payment_id . '</p>',
                            'payever-woocommerce-gateway'));
                    } else {
                        $order->add_order_note(__('<p style="color: green;">Shipped successfully</p>',
                            'payever-woocommerce-gateway'));
                    }
                }
            }
        }
    }
endif;