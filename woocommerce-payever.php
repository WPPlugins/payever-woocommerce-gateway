<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Payever_Payment_Gateway extends WC_Payment_Gateway
{
    var $payever_log;
    var $payever_debug_log;
    var $debug_log;
    var $log;
    var $amount;
    var $current_payment_id;
    var $payment_details = array();
    var $shippingRates = array();

    public function __construct()
    {
        if ( ! isset( $_SESSION ) )
            session_start();

        $this->current_payment_id = $this->id;
        $this->payment_details = wc_payever_payment_details();
        $this->global_settings = wc_payever_global_configurations();
        //$this->has_fields = true;
        $this->payever_admin_payment_settings();
        $this->init_settings();
        $this->assign_payment_configuration_data();

        $this->debug_log = ($this->global_settings['debug_log'] == 'yes') ? true : false;
        if ($this->debug_log) {
            $this->payever_debug_log = new WC_Logger();
        }

        $this->log = ($this->global_settings['log'] == 'yes') ? true : false;
        if ($this->log) {
            $this->payever_log = new WC_Logger();
        }

        //add_action('init', array($this, 'check_payever_callback'));
        add_action('woocommerce_api_payever_export_products', array(&$this, 'export_products'));
        add_action('woocommerce_api_' . strtolower(get_class($this)), array(&$this, 'check_payever_callback'));
        add_action('woocommerce_api_synchronization', array(&$this, 'synchronization'));
        if (version_compare(WOOCOMMERCE_VERSION, '2.0.0', '>=')) {
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        } else {
            add_action('woocommerce_update_options_payment_gateways', array($this, 'process_admin_options'));
        }


        add_action('woocommerce_thankyou_' . $this->current_payment_id, array(&$this, 'thankyou_page'));
        add_action('woocommerce_receipt_' . $this->current_payment_id, array(&$this, 'receipt_page'));

        add_action( 'admin_notices', array(&$this, 'synchronization_admin_notices') );

        wc_payever_clear_session_fragments();
    }

    function synchronization() {
        $validation = wc_payever_global_validation($this->global_settings);
        if ($validation) {
            $error_messages = '';
            for($i = 0; $i < count($validation); $i++) {
                if($i > 0) {
                    $error_messages .= ' and ';
                }
                $error_messages .= __($validation[$i], 'wc-payever');
            }
        }
        if(!empty($error_messages)) {
            $_SESSION['payever_error_msg'] = $error_messages;
        } else {
            $_SESSION['payever_msg'] = __( 'Your settings have been synchronized with your payever account.', 'wc-payever' );
        }
        $this->web_redirect(admin_url('admin.php?page=wc-settings&tab=payever_settings'));
        exit();
    }

    function synchronization_admin_notices() {
        if ( array_key_exists( 'payever_error_msg', $_SESSION )) {?>
            <div class="error">
                <p><?php echo $_SESSION['payever_error_msg']; ?></p>
            </div>
            <?php unset( $_SESSION['payever_error_msg'] );
        } elseif ( array_key_exists( 'payever_msg', $_SESSION )) { ?>
            <div class="notice notice-success is-dismissible">
                <p><?php echo $_SESSION['payever_msg']; ?></p>
            </div>
            <?php unset( $_SESSION['payever_msg'] ); ?>
        <?php }
        ?>
        <?php
    }

    function check_payever_callback()
    {
        global $woocommerce;
        $callback_url = esc_url(WC()->cart->get_cart_url());

        $this->addToLog('Callback data: ' . print_r($_REQUEST, true));
        $params = $_REQUEST;
        $type = (isset($_GET['type'])) ? sanitize_text_field($_GET['type']) : '';
        $orderId = (isset($_GET['orderId'])) ? intval($_GET['orderId']) : '';
        $paymentId = (isset($_GET['paymentId'])) ? sanitize_text_field($_GET['paymentId']) : '';
        $at = (isset($_GET['at'])) ? sanitize_text_field($_GET['at']) : '';
        switch ($type) {
            case 'cancel':
                wc_payever_display_info(__('Payment was canceled', 'wc-payever'));
                $this->web_redirect($callback_url);
                exit;
                break;
            case 'error':
            case 'success':
                $callback_url = $this->payeverRetrievePayment($orderId, $paymentId, $at);
                $this->web_redirect($callback_url);
                exit;
                break;
            case 'notice':
                if (empty($orderId)) {
                    $orderId = wc_get_order_id_by_meta_value('payment_id', $paymentId);
                }
                $this->addToLog('shop_order: ' . print_r($orderId, true));
                $callback_url = $this->payeverRetrievePayment($orderId, $paymentId, $at);
                echo $callback_url;
                exit;
                break;
            case 'express':
                $destination['country'] = sanitize_text_field($params['info']['billing']['country']);
                $destination['state'] = '';
                $destination['postcode'] = intval($params['info']['billing']['zipcode']);
                $destination['city'] = sanitize_text_field($params['info']['billing']['city']);
                $destination['address'] = sanitize_text_field($params['info']['billing']['street']);
                $destination['address_2'] = '';

                $this->shippingRates = $this->getShippingRates($destination);
                //$this->addToLog('Package rates for order: ' . print_r($destination, true));

                $orderId = $this->createOrder($params);
                $callback_url = $this->payeverRetrievePayment($orderId, sanitize_text_field($params['payment']['id']), $at);
                exit;
                break;
            default:

                $cartItems = json_decode(stripslashes_deep($params['cart']), true);

                $this->addToLog('Cart decoded: ' . print_r($cartItems, true));
                $old_cart = $woocommerce->cart->get_cart();
                $woocommerce->cart->empty_cart();
                foreach ($cartItems as $cartItem) {
                    $item = json_decode($cartItem['item'], true);

                    //$this->addToLog('Item: ' . print_r($item, true));
                    if ($item['product_type'] == 'variable') {
                        $woocommerce->cart->add_to_cart($item['id'], $item['quantity'], $item['variation_id'], $item['attributes']);
                    } else {
                        $woocommerce->cart->add_to_cart($item['id'], $item['quantity']);
                    }
                }

                $destination['country'] = sanitize_text_field($params['?country']);
                $destination['state'] = '';
                $destination['postcode'] = intval($params['zip']);
                $destination['city'] = sanitize_text_field($params['city']);
                $destination['address'] = sanitize_text_field($params['street']);
                $destination['address_2'] = sanitize_text_field($params['street_number']);

                $shippingRates = $this->getShippingRates($destination);
                //$this->addToLog('Package rates for calculate shipping: ' . print_r($shippingRates, true));
                $data = array();
                foreach ($shippingRates as $shipping) {
                    $cost = $shipping->cost;
                    foreach ($shipping->taxes as $tax) {
                        $cost += $tax;
                    }
                    $data['shipping'][] = array(
                        'id' => $shipping->id,
                        'name' => $shipping->label,
                        'description' => $shipping->label,
                        'price' => array(
                            'brutto' => $cost
                        )
                    );
                }

                $data['taxRate'] = '25';
                echo json_encode($data);
                exit();
                break;
        }
    }

    public function getShippingRates($destination)
    {
        global $woocommerce;
        $package['contents'] = $woocommerce->cart->get_cart();    // Items in the package
        $package['contents_cost'] = 0;                            // Cost of items in the package, set below
        $package['applied_coupons'] = $woocommerce->cart->applied_coupons;
        $package['user']['ID'] = get_current_user_id();
        $package['destination'] = $destination;

        foreach ($woocommerce->cart->get_cart() as $item) {
            if ($item['data']->needs_shipping()) {
                if (isset($item['line_total'])) {
                    $package['contents_cost'] += $item['line_total'] + $item['line_tax'];
                }
            }
        }

        $package = $woocommerce->shipping->calculate_shipping_for_package($package);
        return $package['rates'];
    }

    public function payeverRetrievePayment($orderId, $paymentId, $at)
    {
        $callback_url = esc_url(WC()->cart->get_cart_url());

        $payeverApi = $this->getPayeverApi();
        $auth = $payeverApi->authenticationRequest(payeverApi::API_PAYMENT_INFO);
        $at = $auth->access_token;

        $errors = $payeverApi->getErrors();
        $request = $payeverApi->getRequests();

        $this->addToLog('Authentication request: ' . print_r($request['authentication'], true));
        $this->addToLog('Authentication response: ' . print_r($auth, true));
        $order = new WC_Order($orderId);

        if (empty($errors)) {
            $retrievePayment = $payeverApi->retrievePayment($paymentId, $at);
            $request = $payeverApi->getRequests();
            $payment_type = 'payever_' . $retrievePayment->result->payment_type;

            $this->addToLog('The retrieve payment url: ' . $request['retrievePayment']);

            if ($retrievePayment) {

                $this->addToLog('The retrieve payment response: ' . print_r($retrievePayment, true));

                $isProgress = false;
                if (isset($retrievePayment->result->payment_details->specific_status)) {
                    $response_status = $retrievePayment->result->payment_details->specific_status;
                } else {
                    $response_status = $retrievePayment->result->status;
                }
                $response_status = $payeverApi->getPayeverStatus($response_status);
                if ($response_status == false) {
                    $response_status = $retrievePayment->result->status;
                }
                if ($response_status == 'STATUS_IN_PROCESS') {
                    $isProgress = true;
                }
                $status_mapping = wc_payever_status_mapping();

                if (version_compare(WOOCOMMERCE_VERSION, '2.2.0', '>=')) {
                    $order->update_status('wc-' . $status_mapping[$response_status]);
                } else {
                    $order->update_status($status_mapping[$response_status]);
                }

                $santanders = array('santander_installment', 'santander_installment_no', 'santander_installment_dk', 'santander_installment_se', 'santander_invoice_no');
                if (in_array(trim($retrievePayment->result->payment_type), $santanders)) {
                    update_post_meta($orderId, 'Santander application number', $retrievePayment->result->payment_details->application_number);
                }
                update_post_meta($orderId, 'payment_id', $paymentId);

                $isError = false;
                switch ($response_status) {
                    case 'STATUS_PAID':
                        $isError = false;
                        break;
                    case 'STATUS_ACCEPTED':
                        $isError = false;
                        break;
                    case 'STATUS_IN_PROCESS':
                        $isError = false;
                        break;
                    case 'STATUS_CANCELLED':
                        $isError = true;
                        break;
                    case 'STATUS_FAILED':
                        $isError = true;
                        break;
                    case 'STATUS_DECLINED':
                        $isError = true;
                        break;
                    case 'STATUS_REFUNDED':
                        $isError = true;
                        break;
                    case 'STATUS_NEW':
                        $isError = true;
                        break;
                }

                if ($isError) {

                    switch ($retrievePayment->result->payment_type) {
                        case 'santander_installment':
                        case 'santander_installment_no':
                        case 'santander_installment_dk':
                        case 'santander_installment_se':
                        case 'santander_invoice_no':
                            $errorCode = __('Unfortunately, the application was not successfull. Please choose another payment option to pay for your order.', 'wc-payever');
                            break;
                        case 'invoice':
                            $errorCode = __('Unfortunately you cannot pay via invoice. Please choose another payment option to pay for your order.', 'wc-payever');
                            break;
                        default:
                            $errorCode = __('The payment was not successful. Please try again or choose another payment option.', 'wc-payever');
                    }

                    wc_payever_clear_info();
                    wc_payever_display_info($errorCode);

                } else {

                    $callback_url = $this->get_return_url($order);
                    $isReduced = get_post_meta($orderId, 'payever_order_stock_reduced', true);
                    if (!$isReduced) {
                        $order->reduce_order_stock();
                        add_post_meta($orderId, 'payever_order_stock_reduced', '1', true);
                    }

                    if ($isProgress) {
                        wc_payever_clear_info();
                        wc_payever_display_info('Status is in process', 'message');
                    }
                }
            } else {
                $errors = $payeverApi->getErrors() ? $payeverApi->getErrors() : array();
                $this->setErrorsInLog($errors);
            }
        } else {
            $errors = $payeverApi->getErrors() ? $payeverApi->getErrors() : array();
            $this->setErrorsInLog($errors);
        }

        return $callback_url;
    }

    public function getActualShippingRate($shipping)
    {
        $methods = $this->shippingRates;
        return $methods[$shipping['id']];
    }

    public function createOrder($params)
    {
        if (isset($params['payment']['id'])) {
            $address = array(
                'first_name' => sanitize_text_field($params['info']['personal']['firstname']),
                'last_name' => sanitize_text_field($params['info']['personal']['lastname']),
                'company' => '',
                'email' => sanitize_email($params['info']['personal']['email']),
                'address_1' => sanitize_text_field($params['info']['billing']['street']),
                'address_2' => '',
                'city' => sanitize_text_field($params['info']['billing']['city']),
                'state' => '',
                'postcode' => intval($params['info']['billing']['zipcode']),
                'country' => sanitize_text_field($params['info']['billing']['country'])
            );

            $order = wc_create_order();
            foreach ($params['items'] as $item) {
                $code = json_decode(stripslashes_deep($item['code']), true);
                //$this->addToLog('Code: ' . print_r($code, true));
                $args = array();
                if ($code['product_type'] == 'variable') {
                    $args['variation'] = $code['attributes'];
                    $product = new WC_Product_Variation($code['variation_id']);
                } else {
                    $product = get_product($code['id']);
                }

                $order->add_product($product, $item['quantity'], $args); //(get_product with id and next is for quantity)
            }
            $order->set_address($address, 'billing');
            $order->set_address($address, 'shipping');
            $order->calculate_totals();

            $shipping_rate = $this->getActualShippingRate($params['shipping']);
            $this->addToLog('Shipping rate: ' . print_r($shipping_rate, true));

            if ($shipping_rate)
                $order->add_shipping($shipping_rate);

            $order->set_payment_method($this);

            //$this->addToLog('Express order: ' . print_r($order, true));
            return $order->id;
        }
    }

    public function web_redirect($url)
    {
        echo "<html><head><script language=\"javascript\">
                <!--
                parent.document.location.href=\"{$url}\";
                //-->
                </script>
                </head><body><noscript><meta http-equiv=\"refresh\" content=\"0;url={$url}\"></noscript></body></html>";

    }

    public function get_cancel_order_url($order)
    {
        $get_cancel_order_url = apply_filters('woocommerce_get_cancel_order_url', wp_nonce_url(add_query_arg(array('cancel_order' => 'true', 'order' => $order->order_key, 'order_id' => $order->id), trailingslashit(home_url())), 'woocommerce-cancel_order'));
        return esc_url($get_cancel_order_url);
    }

    /**
     * Gateway configurations in shop backend
     *
     * @access public
     * @param none
     * @return void
     */
    public function payever_admin_payment_settings()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title' => __('Enable / Disable', 'wc-payever'),
                'type' => 'checkbox',
                'label' => sprintf(__('Enable %s', 'wc-payever'), $this->payment_details[$this->current_payment_id]['payment_name']),
                'default' => ''
            ),
            'title' => array(
                'title' => __('Payment Title <sup>*</sup>', 'wc-payever'),
                'type' => 'text',
                'description' => '',
                'default' => '',
            ),
            'description' => array(
                'title' => __('Description <sup>*</sup>', 'wc-payever'),
                'type' => 'textarea',
                'description' => '',
                'default' => ''
            ),
            'accept_fee' => array(
                'title' => __('Enable / Disable Fee', 'wc-payever'),
                'type' => 'checkbox',
                'label' => __('Merchant covers fees', 'wc-payever'),
                'custom_attributes' => array(
                    'onclick' => "return false;",
                ),
                'default' => ''
            ),
            'fee' => array(
                'title' => __('Fixed Fee', 'wc-payever'),
                'type' => 'text',
                'desc_tip' => true,
                'custom_attributes' => array(
                    'readonly' => "readonly"
                ),
                'default' => ''
            ),
            'variable_fee' => array(
                'title' => __('Variable Fee', 'wc-payever'),
                'type' => 'text',
                'desc_tip' => true,
                'custom_attributes' => array(
                    'readonly' => "readonly"
                ),
                'default' => ''
            ),
            'min_order_total' => array(
                'title' => __('Minimum Order Total <sup>*</sup>', 'wc-payever'),
                'type' => 'text',
                'desc_tip' => true,
                'default' => ''
            ),
            'max_order_total' => array(
                'title' => __('Maximum Order Total <sup>*</sup>', 'wc-payever'),
                'type' => 'text',
                'desc_tip' => true,
                'default' => ''
            )
        );
    }

    /**
     * Assign the Configuration data's to its member functions
     *
     * @access public
     * @param none
     * @return void
     */
    public function assign_payment_configuration_data()
    {
        $this->settings = array_map("trim", $this->settings);

        $this->method_title = 'payever ' . $this->payment_details[$this->current_payment_id]['payment_name'];

        if($this->settings['enabled'] == 'yes') {
            $this->title = sanitize_text_field($this->settings['title']);
            $this->description = sanitize_text_field($this->settings['description']);

            $this->accept_fee = $this->settings['accept_fee'];
            $this->fee = floatval($this->settings['fee']);
            $this->variable_fee = floatval($this->settings['variable_fee']);

            $this->min_amount = intval($this->settings['min_order_total']);
            $this->max_amount = intval($this->settings['max_order_total']);
        }
    }

    /**
     * Check if the gateway is available for use
     *
     * @return bool
     */
    public function is_available()
    {
        global $woocommerce;

        $is_available = ('yes' === $this->enabled) ? true : false;

        if (wc_get_page_id('checkout') == get_the_ID() && $is_available) {

            $countries = $this->payment_details[$this->current_payment_id]['countries'];

            $billing_country = $woocommerce->customer->get_country();
            $shipping_country = $woocommerce->customer->get_shipping_country();


            if (WC()->cart && 0 < $this->get_order_total() && 0 < $this->max_amount && $this->max_amount < $this->get_order_total() || $this->min_amount >= 0 && $this->min_amount > $this->get_order_total()) {
                $is_available = false;
            }

            $allowed_currency = $this->payment_details[$this->current_payment_id]['currency'];
            if (!in_array(get_woocommerce_currency(), $allowed_currency) && !in_array('any', $allowed_currency)) {
                $is_available = false;
            }

            if (!in_array($billing_country, $countries) && !in_array('any', $countries)) {
                $is_available = false;
            }

            if (!in_array($shipping_country, $countries) && !in_array('any', $countries)) {
                $is_available = false;
            }
        }

        return $is_available;
    }

    /**
     * Get the order total in checkout and pay_for_order.
     *
     * @return float
     */
    protected function get_order_total()
    {
        $total = 0;
        $order_id = absint(get_query_var('order-pay'));

        // Gets order total from "pay for order" page.
        if (0 < $order_id) {
            $order = wc_get_order($order_id);
            $total = (float)$order->get_total();

            // Gets order total from cart/checkout.
        } elseif (0 < WC()->cart->total) {
            $total = (float)WC()->cart->total;
        }

        return $total;
    }

    /**
     * Returns the gateway icon.
     *
     * @access public
     * @param none
     * @return string
     */
    public function get_icon()
    {
        if ($this->global_settings['display_payment_icon'] == 'yes') {
            $option_name = 'woocommerce_' . $this->current_payment_id . '_icon';
            if (get_option($option_name)) {
                $icon = get_option($option_name);
                $icon_html = '<img src="' . $icon . '" alt="' . $this->title . '" class="payever_icon" title="' . $this->title . '" /> ';

                return apply_filters('woocommerce_gateway_icon', $icon_html, $this->id);
            }
        }
    }

    /**
     * Return the gateway's title
     *
     * @return string
     */
    public function get_title()
    {
        if ($this->global_settings['display_payment_name'] == 'yes') {

            if ($this->accept_fee == 'no') {
                $fixedFee = $this->fee;
                $variableFee = $this->variable_fee;

                if ($fixedFee > 0 && $variableFee > 0) {
                    $fixedFee = wp_strip_all_tags(wc_price($fixedFee));
                    $feeLabel = "({$variableFee}% + {$fixedFee})";
                } elseif ($fixedFee == 0 && $variableFee > 0) {
                    $feeLabel = "(+ {$variableFee}%)";
                } elseif ($fixedFee > 0 && $variableFee == 0) {
                    $fixedFee = wp_strip_all_tags(wc_price($fixedFee));
                    $feeLabel = "(+ {$fixedFee})";
                } else {
                    $feeLabel = "";
                }
            } else {
                $feeLabel = "";
            }

            $title = $this->title . ' ' . $feeLabel;
        } else {
            $title = $this->title;
        }

        return apply_filters('woocommerce_gateway_title', $title, $this->id);
    }

    /**
     * Return the gateway's description
     *
     * @return string
     */
    public function get_description()
    {
        $description = $this->description;
        if (!empty($description) && ($this->global_settings['display_payment_description'] == 'yes')) {
            return apply_filters('woocommerce_gateway_description', $description, $this->id);
        }
    }

    /**
     * Set this as the current gateway.
     *
     * @access public
     * @param none
     * @return void
     */
    public function set_current()
    {
        $this->chosen = true;
    }

    /**
     * Displays the payment form, payment description on checkout
     *
     * @access public
     * @param none
     * @return void
     */
    public function payment_fields()
    {
        $description = $this->description;
        if (!empty($description) && ($this->global_settings['display_payment_description'] == 'yes')) {
            echo $description;
        }
    }

    /**
     * Validate payment fields on the frontend.
     *
     * @access public
     * @param none
     * @return
     */
    public function validate_fields()
    {
    }

    /**
     * Process the payment and return the result
     *
     * @param int $order_id
     * @return array
     */
    public function process_payment($order_id)
    {
        global $woocommerce;

        $customer_order = new WC_Order($order_id);

        $this->addToLog('------------------------------------------------------------------------------------------------');
        $this->addToLog('Order generated for the payment : ' . $this->current_payment_id . '. Order no : ' . $order_id);

        return wc_payever_redirect($customer_order->get_checkout_payment_url(true));
    }

    /**
     * WooCommerce thankyou page
     * calls from hook "woocommerce_thankyou_{gateway_id}"
     *
     * @access public
     * @param none
     * @return void
     */
    public function thankyou_page($order_id)
    {
        $order = new WC_Order($order_id);

        if (!isset(WC()->session->payever_thankyou_page)) {
            WC()->session->set('payever_thankyou_page', true);
        }
    }

    public function getPayeverApi()
    {
        $client_id = $this->global_settings['client_id'];
        $client_secret = $this->global_settings['client_secrect'];
        $mode = $this->global_settings['environment'];
        switch ($mode) {
            case 0:
                $environment = payeverApi::LIVE_MODE;
                break;
            case 1:
                $environment = payeverApi::SANDBOX_MODE;
                break;
            case 2:
                $environment = payeverApi::STAGE_MODE;
                break;
        }

        return new payeverApi($client_id, $client_secret, $environment);
    }

    /**
     * WooCommerce receipt page
     * calls from hook "woocommerce_receipt_{gateway_id}"
     *
     * @access public
     * @param integer $order_id
     * @return void
     */
    public function receipt_page($order_id)
    {
        if (!isset(WC()->session->payever_receipt_page)) {
            //echo '<p>' . __('Thank you for choosing payever payment.', 'wc-payever') . '</p>';
            $order = new WC_Order($order_id);

            $payeverApi = $this->getPayeverApi();
            $auth = $payeverApi->authenticationRequest();
            $errors = $payeverApi->getErrors();
            $request = $payeverApi->getRequests();

            if (empty($errors)) {

                $this->addToLog('The authentication to the payever API is success');
                $this->addToLog('Authentication request: ' . print_r($request['authentication'], true));
                $this->addToLog('Authentication response: ' . print_r($auth, true));

                $this->generate_payment_parameters($order_id, $auth);
                $paymentRequest = $payeverApi->createPaymentRequest($this->payment_parameters);
                $errors = $payeverApi->getErrors();
                $request = $payeverApi->getRequests();

                if (empty($errors)) {

                    $this->addToLog('Create payment request: ' . print_r($request['createPayment'], true));
                    $this->addToLog('Create payment response: ' . print_r($paymentRequest, true));

                    $payever_args_array = array();
                    foreach ($this->payment_parameters as $key => $value) {
                        $payever_args_array[] = '<input type="hidden" name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" value="' . esc_attr($value) . '" />';
                    }

                    $redirect_mode = ($this->global_settings['redirect_to_payever'] == 'yes') ? true : false;

                    if ($redirect_mode) {
                        wc_enqueue_js('
                        $.blockUI( {
                            message: "' . esc_js(__('After the successful verification, you will be redirected to payever secure order page to proceed with the payment', 'wc-payever')) . '",
                            baseZ: 99999,
                            overlayCSS: { background: "#fff", opacity: 0.6 },
                            css: { 1padding: "20px", zindex: "9999999", textAlign: "center", color: "#555", border: "3px solid #aaa", backgroundColor:"#fff", cursor: "wait", lineHeight: "24px", width:"60%", height:"auto"}
                        } );
                        jQuery("#submit_payever_payment_form").click();
                    ');

                        echo '<form id="formpayever" action="' . $paymentRequest->redirect_url . '" method="post" target="_top">' . implode('', $payever_args_array) . ' <input type="submit" class="button-alt" id="submit_payever_payment_form" value="' . __('Pay', 'wc-payever') . '" /><a class="button cancel" href="' . esc_url($order->get_cancel_order_url()) . '">' . __('Cancel', 'wc-payever') . '</a> </form>';

                    } else {
                        echo '<iframe id="payeverIframDiv" width="100%" height="600" src="' . $paymentRequest->redirect_url . '" style="border:none;"></iframe>';
                    }

                    WC()->session->set('payever_receipt_page', true);
                } else {
                    $this->setErrorsInLog($errors);
                    return wc_payever_redirect();
                }
            } else {
                $this->setErrorsInLog($errors);
                return wc_payever_redirect();
            }
        }
    }

    private function setErrorsInLog($errors)
    {
        if ($this->debug_log) {
            foreach ($errors as $error) {
                $this->payever_debug_log->add('debugpayeverpayments', $error);
                if ($this->log) {
                    $this->payever_log->add('payeverpayments', $error);
                }
            }
            wc_payever_display_info($error);
        }
    }

    private function addToLog($message)
    {
        if ($this->debug_log) {
            $this->payever_debug_log->add('debugpayeverpayments', $message);
        }
    }

    /**
     * Formats amount
     *
     * @access public
     * @param double $amount
     * @return void
     */
    public function currency_format($amount)
    {
        $this->amount = str_replace(',', '', sprintf("%0.2f", $amount));
    }

    /**
     * Forms the payever payment parameters
     *
     * @access public
     * @param integer $order_id
     * @return void
     */
    public function generate_payment_parameters($order_id, $auth)
    {
        $customer_order = new WC_Order($order_id);

        $payment_method = $this->payment_details[$this->current_payment_id]['payment_key'];
        $cart = WC()->cart->cart_contents;

        $products = array();
        $items = $customer_order->get_items();
        foreach ($items as $item) {
            $priceEx = $item['item_meta']['_line_total'][0];
            $tax = $item['item_meta']['_line_tax'][0];

            $post = get_post($item['item_meta']['_product_id'][0]);
            $thumb = wp_get_attachment_image_src(get_post_thumbnail_id($post->ID), 'thumbnail');
            $thumbnail_url = $thumb['0'];

            $qty = $item['item_meta']['_qty'][0];

            $products[] = array(
                'name' => $item['name'],
                'price' => round((($priceEx + $tax) / $qty), 2),
                'priceNetto' => round($priceEx / $qty, 2),
                'VatRate' => round($tax / $priceEx * 100, 2),
                'quantity' => $qty,
                'description' => $post->post_excerpt,
                'thumbnail' => $thumbnail_url,
                'url' => get_permalink($item['item_meta']['_product_id'][0])
            );
        }
        /*} else {
           foreach ($cart as $item) {
              $post = get_post($item['product_id']);
              $thumb = wp_get_attachment_image_src(get_post_thumbnail_id($post->ID), 'thumbnail');
              $thumbnail_url = $thumb['0'];
              $products[] = array(
                  'name'        => $post->post_title,
                  'price'       => number_format($item['data']->price, 2),
                  //'priceNetto'  => number_format($item['data']->price * 0.9, 2),
                  //'VatRate'     => 10,
                  'quantity'    => $item['quantity'],
                  'description' => $post->post_excerpt,
                  'thumbnail'   => $thumbnail_url,
                  'url'         => get_permalink($item['product_id'])
              );
           }
        }*/

        $discount = WC()->cart->discount_cart;
        if (isset(WC()->cart->discount_cart_tax)) {
            $discount += WC()->cart->discount_cart_tax;
        }

        if ($discount) {
            $products[] = array(
                'name' => 'Discount',
                'price' => round($discount, 2) * (-1),
                //'priceNetto'  => round($discount * 0.9, 2)*(-1),
                //'VatRate'     => 10,
                'quantity' => 1,
                'description' => '',
                'thumbnail' => '',
                'url' => ''
            );
        }

        $sum = 0;
        foreach ($products as $product) {
            $sum += $product['price'] * $product['quantity'];
        }

        $redirect_url = WC()->api_request_url(strtolower(get_class($this)));
        $redirect_url .= strpos($redirect_url, "?") ? '&' : '?';

        $fee = WC()->cart->fee_total;
        /*if($fee > 0) {
            $products[] = array(
                'name'        => 'Fee',
                'price'       => round($fee, 2),
                //'priceNetto'  => round($fee * 0.9, 2),
                //'VatRate'     => 10,
                'quantity'    => 1
            );
        }*/

        /*if($customer_order->get_total_shipping() > 0) {
            $products[] = array(
                'name' => "Shipping",
                'price' => number_format($customer_order->get_total_shipping(),2),
                'quantity' => 1,
                'description' => "Shipping payment",
                'thumbnail' => home_url( '/' ),
                'url' => 'Not shipping URL'
            );
        }*/

        $this->currency_format($customer_order->order_total);
        $this->payment_parameters = array(
            "channel" => 'wooCommerce',
            "amount" => number_format(($this->amount - $fee), 2, '.', ''),
            "fee" => number_format($customer_order->get_total_shipping(), 2, '.', ''),
            "order_id" => $customer_order->id,
            "currency" => get_woocommerce_currency(),
            "cart" => $products,
            'payment_method' => $payment_method,
            "first_name" => $customer_order->billing_first_name,
            "last_name" => $customer_order->billing_last_name,
            "city" => $customer_order->billing_city,
            "zip" => $customer_order->billing_postcode,
            "street" => $customer_order->billing_address_1 . ' ' . $customer_order->billing_address_2,
            "country" => $customer_order->billing_country,
            "email" => $customer_order->billing_email,
            "phone" => $customer_order->billing_phone,
            "success_url" => $redirect_url . "type=success&paymentId=--PAYMENT-ID--&orderId=" . $order_id . '&at=' . $auth->access_token,
            "failure_url" => $redirect_url . "type=error&paymentId=--PAYMENT-ID--&orderId=" . $order_id . '&at=' . $auth->access_token,
            "cancel_url" => $redirect_url . "type=cancel",
            "notice_url" => $redirect_url . "type=notice&paymentId=--PAYMENT-ID--&orderId=" . $order_id . '&at=' . $auth->access_token,
            "plugin_version" => "1.4.2"
        );
    }

    function export_products()
    {

        /*$post = array(
            'post_author' => $user_id,
            'post_content' => '',
            'post_status' => "publish",
            'post_title' => $product->part_num,
            'post_parent' => '',
            'post_type' => "product",
        );

        //Create post
        $post_id = wp_insert_post( $post, $wp_error );
        if($post_id){
            $attach_id = get_post_meta($product->parent_id, "_thumbnail_id", true);
            add_post_meta($post_id, '_thumbnail_id', $attach_id);
        }

        wp_set_object_terms( $post_id, 'Races', 'product_cat' );
        wp_set_object_terms($post_id, 'simple', 'product_type');

        update_post_meta( $post_id, '_visibility', 'visible' );
        update_post_meta( $post_id, '_stock_status', 'instock');
        update_post_meta( $post_id, 'total_sales', '0');
        update_post_meta( $post_id, '_downloadable', 'yes');
        update_post_meta( $post_id, '_virtual', 'yes');
        update_post_meta( $post_id, '_regular_price', "1" );
        update_post_meta( $post_id, '_sale_price', "1" );
        update_post_meta( $post_id, '_purchase_note', "" );
        update_post_meta( $post_id, '_featured', "no" );
        update_post_meta( $post_id, '_weight', "" );
        update_post_meta( $post_id, '_length', "" );
        update_post_meta( $post_id, '_width', "" );
        update_post_meta( $post_id, '_height', "" );
        update_post_meta($post_id, '_sku', "");
        update_post_meta( $post_id, '_product_attributes', array());
        update_post_meta( $post_id, '_sale_price_dates_from', "" );
        update_post_meta( $post_id, '_sale_price_dates_to', "" );
        update_post_meta( $post_id, '_price', "1" );
        update_post_meta( $post_id, '_sold_individually', "" );
        update_post_meta( $post_id, '_manage_stock', "no" );
        update_post_meta( $post_id, '_backorders', "no" );
        update_post_meta( $post_id, '_stock', "" );

        // file paths will be stored in an array keyed off md5(file path)
        $downdloadArray =array('name'=>"Test", 'file' => $uploadDIR['baseurl']."/video/".$video);

        $file_path = md5($uploadDIR['baseurl']."/video/".$video);


        $_file_paths[  $file_path  ] = $downdloadArray;
        // grant permission to any newly added files on any existing orders for this product
        // do_action( 'woocommerce_process_product_file_download_paths', $post_id, 0, $downdloadArray );
        update_post_meta( $post_id, '_downloadable_files', $_file_paths);
        update_post_meta( $post_id, '_download_limit', '');
        update_post_meta( $post_id, '_download_expiry', '');
        update_post_meta( $post_id, '_download_type', '');
        update_post_meta( $post_id, '_product_image_gallery', '');

        echo "export_products";
        exit();*/
    }
} // End of class Payever_Payment_Gateway