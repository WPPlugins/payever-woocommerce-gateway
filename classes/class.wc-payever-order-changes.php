<?php

use \Payever\ExternalIntegration\Payments\Action\ActionDecider;
use \Payever\ExternalIntegration\Payments\Action\ActionDeciderInterface;

if (!class_exists('WC_Payever_Order_Changes')) :
    class WC_Payever_Order_Changes extends Payever_Payment_Gateway
    {
        public function __construct()
        {
            $this->global_settings = wc_payever_global_configurations();
            $this->payever_debug_log = new WC_Logger();
            $this->api = WC_Payever_Api::getInstance();
            $this->actionDecider = new ActionDecider($this->api);

            add_action('woocommerce_order_status_changed', array($this, 'order_status_changed_transaction'), 0, 3);
            add_action( 'woocommerce_order_refunded', array($this, 'order_refunded' ), 10, 2 );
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

                if (!empty($payment_id)) {
                    switch ($new_status) {
                        case 'cancelled':
                            $cancel_response = $this->payever_action_request("cancelPaymentRequest", ActionDeciderInterface::ACTION_CANCEL, array($payment_id, null));

                            if ($cancel_response) {
                                $this->payever_debug_log->add('debugpayeverpayments', 'Cancel trigger:');
                                $this->payever_debug_log->add('debugpayeverpayments', print_r($cancel_response->getResponseEntity()->toArray(), true));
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
                            }
                            break;
                        case $shipped_status:
                            $shippedData = array(
                                'customer_id' => $order->get_customer_id(),
                                'invoice_id' => '',
                                'invoice_date' => ''
                            );

                            $shipping_goods_response = $this->payever_action_request("shippingGoodsPaymentRequest", ActionDeciderInterface::ACTION_SHIPPING_GOODS, array($payment_id, $shippedData));

                            if ($shipping_goods_response) {
                                $this->payever_debug_log->add('debugpayeverpayments', 'Shipping trigger:');
                                $this->payever_debug_log->add('debugpayeverpayments', print_r($shipping_goods_response->getResponseEntity()->toArray(), true));
                                $error = $shipping_goods_response->getResponseEntity()->getErrorDescription();
                                if (!empty($error)) {
                                    $order->add_order_note(__('<p style="color: red;">Error: "' . $error . '" for payment ID:<br> ' . $payment_id . '</p>',
                                        'payever-woocommerce-gateway'));
                                } else {
                                    $order->add_order_note(__('<p style="color: green;">Shipped successfully</p>',
                                        'payever-woocommerce-gateway'));
                                }
                            }
                            break;
                    }
                }
            }
        }

        public function order_refunded($order_id, $refund_id )
        {
            $refund = new WC_Order_Refund( $refund_id );
            $amount = $refund->get_amount();
            $payment_id = get_post_meta($order_id, 'payment_id', true);

            $refund_response = $this->payever_action_request("refundPaymentRequest", ActionDeciderInterface::ACTION_RETURN, array($payment_id, $amount));

            if ($refund_response) {
                $this->payever_debug_log->add('debugpayeverpayments', 'Refund response:');
                $this->payever_debug_log->add('debugpayeverpayments', print_r($refund_response->getResponseEntity()->toArray(), true));

                $error = $refund_response->getResponseEntity()->getErrorDescription();
                $order = new WC_Order($order_id);
                if (!empty($error)) {
                    $order->add_order_note(__('<p style="color: red;">Error: "' . $error . '" for payment ID:<br> ' . $payment_id . '</p>',
                        'payever-woocommerce-gateway'));
                } else {
                    $order->add_order_note(__('<p style="color: green;">Refunded ' . wc_price( $amount ) . '. Transaction ID: ' . $refund_response->getResponseEntity()->getCall()->getId() . '</p>',
                        'payever-woocommerce-gateway'));
                }
            }
        }

        protected function payever_action_request($action, $action_decider, $params)
        {
            $response = false;
            list($payment_id, $param2) = $params;

            try {
                if ($this->actionDecider->isActionAllowed($payment_id, $action_decider, false)) {
                    $response = $this->api->{$action}($payment_id, $param2);
                }
            } catch (Exception $e) {
                if ( trim ( $e->getMessage() ) == self::REFRESH_TOKEN_ERROR ) {
                    /**
                     * Reset tokens in case some of them caused this error
                     */
                    $this->api->getTokens()->clear()->save();
                    return $this->payever_action_request($action, $action_decider, $params);
                }
            }

            return $response;
        }
    }
endif;