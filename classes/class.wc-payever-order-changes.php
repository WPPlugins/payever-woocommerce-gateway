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
                $payment_id = get_post_meta($order_id, 'payment_id', true);
                $shipped_status = get_option('payever_shipped_status');
                $shipped_status = str_replace("wc-", "", $shipped_status);
                $payever_debug_log = new WC_Logger();

                if ($new_status == 'cancelled' && $old_status != 'pending'
                    && (strpos($payment_method, 'santander') || strpos($payment_method, 'payex'))
                ) {
                    try {
                        $cancel_response = WC_Payever_Api::getInstance()->cancelPaymentRequest($payment_id);
                    } catch (Exception $e) {
                        if ( trim ( $e->getMessage() ) == self::REFRESH_TOKEN_ERROR ) {
                            /**
                             * Reset tokens in case some of them caused this error
                             */
                            WC_Payever_Api::getInstance()->getTokens()->clear()->save();
                            $cancel_response = WC_Payever_Api::getInstance()->cancelPaymentRequest($payment_id);
                        }
                    }

                    $payever_debug_log->add('debugpayeverpayments', 'Cancel trigger:');
                    $payever_debug_log->add('debugpayeverpayments', print_r($cancel_response->getResponseEntity()->toArray(), true));
                    if ($cancel_response->getResponseEntity()->getCall()->getStatus() == 'success') {
                        $order->add_order_note(__('<p style="color: green;">Transaction was cancelled successfully</p>',
                            'payever-woocommerce-gateway'));
                    } elseif (!empty($cancel_response->getResponseEntity()->getCall()->getMessage())) {
                        $order->add_order_note(__('<p style="color: red;">Error: "' . $cancel_response->getResponseEntity()->getCall()->getMessage() . '" for payment ID:<br> ' . $payment_id . '</p>',
                            'payever-woocommerce-gateway'));
                    } else {
                        $order->add_order_note(__('<p style="color: red;">Error: Cancellation of transaction ' . $payment_id . ' is not allowed via API</p>',
                            'payever-woocommerce-gateway'));
                    }
                } elseif ($new_status == $shipped_status && $old_status != 'pending'
                    && (strpos($payment_method, 'santander') || strpos($payment_method, 'payex'))
                ) {
                    $shippedData = array(
                        'customer_id' => $order->get_customer_id(),
                        'invoice_id' => '',
                        'invoice_date' => ''
                    );

                    try {
                        $shipping_goods_response = WC_Payever_Api::getInstance()->shippingGoodsPaymentRequest( $payment_id, $shippedData);
                    } catch (Exception $e) {
                        if ( trim ( $e->getMessage() ) == self::REFRESH_TOKEN_ERROR ) {
                            /**
                             * Reset tokens in case some of them caused this error
                             */
                            WC_Payever_Api::getInstance()->getTokens()->clear()->save();
                            $shipping_goods_response = WC_Payever_Api::getInstance()->shippingGoodsPaymentRequest( $payment_id, $shippedData);
                        }
                    }

                    $payever_debug_log->add('debugpayeverpayments', 'Shipping trigger:');
                    $payever_debug_log->add('debugpayeverpayments', print_r($shipping_goods_response->getResponseEntity()->toArray(), true));
                    $error = $shipping_goods_response->getResponseEntity()->getErrorDescription();
                    if (!empty($error)) {
                        $order->add_order_note(__('<p style="color: red;">Error: "' . $error . '" for payment ID:<br> ' . $payment_id . '</p>',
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