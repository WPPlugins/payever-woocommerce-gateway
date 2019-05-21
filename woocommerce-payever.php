<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

class Payever_Payment_Gateway extends WC_Payment_Gateway {

	const REFRESH_TOKEN_ERROR = "Invalid refresh token";
	/**
	 * WooCemmrec logger.
	 *
	 * @var WC_Logger $payever_log
	 */
	var $payever_log;

	/**
	 * WooCemmrec logger.
	 *
	 * @var WC_Logger $payever_debug_log
	 */
	var $payever_debug_log;

	/**
	 * Setting for debug payever.
	 *
	 * @var bool $debug_log
	 */
	var $debug_log;

	/**
	 * Setting for log payever.
	 *
	 * @var bool $log
	 */
	var $log;

	/**
	 * Total amount of order.
	 *
	 * @var double $amount
	 */
	var $amount;

	/**
	 * Current payment identificator.
	 *
	 * @var integer $current_payment_id
	 */
	var $current_payment_id;

	/**
	 * Payment details.
	 *
	 * @var array $payment_details
	 */
	var $payment_details = array();

	/**
	 * Shipping rates.
	 *
	 * @var array $shipping_rates
	 */
	var $shipping_rates = array();

	const LOCKFILE_TIME_LOCK  = 60; //sec
	const LOCKFILE_TIME_SLEEP = 1; //sec
	const LOCKFILE_MAX_LIFETIME = 120; //sec

	/**
     * @TODO Remove from here once moved inside SDK
     *
	 * @var array
	 */
	protected static $santanders = array(
		'santander_installment',
		'santander_installment_no',
		'santander_installment_dk',
		'santander_installment_se',
		'santander_invoice_no',
		'santander_invoice_de',
		'santander_factoring_de'
	);

	/**
	 * @var array
	 */
	protected static $payever_status_info = array(
        'STATUS_PAID' => true,
		'STATUS_ACCEPTED' => true,
		'STATUS_IN_PROCESS' => true,
		'STATUS_CANCELLED' => false,
		'STATUS_FAILED' => false,
		'STATUS_DECLINED' => false,
		'STATUS_REFUNDED' => false,
		'STATUS_NEW' => false
	);

	/**
	 * Construct
	 */
	public function __construct() {
		global $_SESSION;
		if ( ! isset( $_SESSION ) ) {
			session_start();
		}

		$this->current_payment_id = $this->id;
		$this->payment_details    = wc_payever_payment_details();
		$this->global_settings    = wc_payever_global_configurations();
		// $this->has_fields = true;
		$this->payever_admin_payment_settings();
		$this->init_settings();
		$this->assign_payment_configuration_data();

		$this->debug_log = ( 'yes' == $this->global_settings['debug_log'] ) ? true : false;
		if ( $this->debug_log ) {
			$this->payever_debug_log = new WC_Logger();
		}

		$this->log = ( 'yes' == $this->global_settings['log'] ) ? true : false;
		if ( $this->log ) {
			$this->payever_log = new WC_Logger();
		}

		/* add_action('init', array($this, 'check_payever_callback')); */
		add_action( 'woocommerce_api_payever_export_products', array( &$this, 'export_products' ) );
		add_action( 'woocommerce_api_' . strtolower( get_class( $this ) ), array( &$this, 'check_payever_callback' ) );
		add_action( 'woocommerce_api_synchronization', array( &$this, 'synchronization' ) );
		add_action( 'woocommerce_api_set_sandbox_api_keys', array( &$this, 'set_sandbox_api_keys' ) );
		add_action( 'woocommerce_api_set_live_api_keys', array( &$this, 'set_live_api_keys' ) );
		if ( version_compare( WOOCOMMERCE_VERSION, '2.0.0', '>=' ) ) {
			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id,
				array( $this, 'process_admin_options' ) );
		} else {
			add_action( 'woocommerce_update_options_payment_gateways', array( $this, 'process_admin_options' ) );
		}

		add_action( 'woocommerce_thankyou_' . $this->current_payment_id, array( &$this, 'thankyou_page' ) );
		add_action( 'woocommerce_receipt_' . $this->current_payment_id, array( &$this, 'receipt_page' ) );

		add_action( 'admin_notices', array( &$this, 'synchronization_admin_notices' ) );

		wc_payever_clear_session_fragments();
	}

	/**
	 * Sets live api keys
	 */
	function set_live_api_keys() {
        update_option('payever_enabled', 'yes');
        update_option('payever_environment', 0);
        update_option('payever_client_secrect', get_option('payever_live_client_secrect'));
        update_option('payever_client_id', get_option('payever_live_client_id'));
        update_option('payever_slug', get_option('payever_live_slug'));

        delete_option('payever_isset_live');
        delete_option('payever_live_client_secrect');
        delete_option('payever_live_client_id');
        delete_option('payever_live_slug');

		$message = __( 'You reseted live API keys and your settings have been synchronized with your payever account.',
			'payever-woocommerce-gateway' );
		$this->synchronize( $message );
	}

	/**
	 * Sets sandbox api keys
	 */
	function set_sandbox_api_keys() {
		$environment = get_option( 'payever_environment' );
		if ( 0 == $environment ) {
			update_option( 'payever_enabled', 'no' );
			update_option( 'payever_isset_live', 1 );
			update_option( 'payever_live_client_secrect', $this->global_settings['client_secrect'] );
			update_option( 'payever_live_client_id', $this->global_settings['client_id'] );
			update_option( 'payever_live_slug', $this->global_settings['slug'] );
		}

		$this->global_settings['environment'] = 1;
		wc_payever_set_sandbox_api_keys();

		$message = __( 'You set up sandbox API Keys and your settings have been synchronized with your payever account.',
			'payever-woocommerce-gateway' );
		$this->synchronize( $message );
	}

	/**
	 * Synchronization function
	 */
	function synchronization() {
		$message = __( 'Your settings have been synchronized with your payever account.', 'payever-woocommerce-gateway' );
		$this->synchronize( $message );
	}

	/**
	 * Synchronize function
	 *
	 * @param string $message Result message.
	 */
	public function synchronize( $message ) {
		global $_SESSION;
		$validation = wc_payever_global_validation();
		$error_messages = '';

		if ( $validation ) {

			$error_messages = __( $validation, 'payever-woocommerce-gateway' );
		}
		if ( ! empty( $error_messages ) ) {
			$_SESSION['payever_error_msg'] = $error_messages;
		} else {
			$_SESSION['payever_msg'] = $message;
		}

		wp_redirect( admin_url( 'admin.php?page=wc-settings&tab=payever_settings' ) );
		exit;
	}

	/**
	 * Synchronization admin notices
	 */
	function synchronization_admin_notices() {
		global $_SESSION;
		if ( array_key_exists( 'payever_error_msg', $_SESSION ) ) { ?>
			<div class="error">
				<p><?php echo $_SESSION['payever_error_msg']; ?></p>
			</div>
			<?php unset( $_SESSION['payever_error_msg'] );
		} elseif ( array_key_exists( 'payever_msg', $_SESSION ) ) { ?>
			<div class="notice notice-success is-dismissible">
				<p><?php echo $_SESSION['payever_msg']; ?></p>
			</div>
			<?php unset( $_SESSION['payever_msg'] ); ?>
		<?php }
	}

	/**
	 * Callback function
	 */
	function check_payever_callback()
	{
		$callback_url = esc_url( version_compare( WOOCOMMERCE_VERSION, '2.5.0', '>=' ) ? wc_get_cart_url() : WC()->cart->get_cart_url() );
		$this->addToLog('Callback data: ' . print_r($_REQUEST, true));

		$type = (isset($_GET['type'])) ? sanitize_text_field($_GET['type']) : '';
		$payment_id = (isset($_GET['paymentId'])) ? sanitize_text_field($_GET['paymentId']) : '';
		switch ($type) {
			case 'cancel':
				wc_payever_display_info(__('Payment was canceled', 'payever-woocommerce-gateway'));
				$this->web_redirect($callback_url);
				exit;
			case 'error':
			case 'success':
			case 'processing':
				$callback_url = $this->payeverRetrievePayment($payment_id);
				$this->web_redirect($callback_url);
				exit;
			case 'notice':
				try {
					$this->waitForUnlock($payment_id);
					$this->lockAndBlock($payment_id);
					$payment_data = $this->preparePayeverPaymentData($payment_id);

					if ( $payment_data['status'] ) {
						$shipped_status = get_option('payever_shipped_status');
						$order = new WC_Order($payment_data['order_id']);

						if ($this->shouldRejectNotification($payment_data['order_id'], $payment_data['payever_notice_created_at'])) {
							throw new \BadMethodCallException('Notification rejected: newer notification already processed');
						}

						$order_status = $order->get_status();
						if (version_compare(WOOCOMMERCE_VERSION, '2.2.0', '>=')) {
							$order_status = 'wc-' . $order_status;
						}

						if ($order_status == $shipped_status) {
							echo json_encode(array('result' => 'failed', 'message' => __('Order has been shipped so status can not be updated', 'payever-woocommerce-gateway'), 'orderId' => $payment_data['order_id']));
						} else {
							$this->updateOrder($payment_data);
							echo json_encode(array('result' => 'success', 'message' => __('Order status is updated', 'payever-woocommerce-gateway'), 'orderId' => $payment_data['order_id']));
						}

						update_post_meta( $payment_data['order_id'], 'notification_timestamp', $payment_data['payever_notice_created_at'] );
					} else {
						echo json_encode(array('result' => 'failed', 'message' => $payment_data['error_message'], 'orderId' => $payment_data['order_id']));
					}
					$this->unlock($payment_id);
				} catch (BadMethodCallException $badException) {
                    echo json_encode(array('failed' => 'error', 'message' => $badException->getMessage()));
                    $this->unlock($payment_id);
                } catch (Exception $e) {
					header('HTTP/1.1 400 BAD REQUEST');
					echo json_encode(array('result' => 'error', 'message' => $e->getMessage()));
					$this->unlock($payment_id);
				}

				exit;
		} // End switch().
	}

	public function shouldRejectNotification($order_id, $notification_timestamp)
	{
		$last_timestamp = get_post_meta( $order_id, 'notification_timestamp', true );

		return ($last_timestamp > $notification_timestamp) ? true : false;
	}

	/**
	 * Checks santanders
	 *
	 * @param $payment_type
	 * @return bool
	 */
	protected function is_santander( $payment_type ) {
		if ( in_array( trim( $payment_type ), self::$santanders ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Preparing payever payment data
	 *
	 * @param $payment_id
	 * @return array
	 */
	protected function preparePayeverPaymentData( $payment_id ) {
		$payment_data = array();
		$retrieve_payment = WC_Payever_Api::getInstance()->retrievePaymentRequest($payment_id);
		$this->addToLog( 'Retrieve payment response: ' . print_r($retrieve_payment->getResponseEntity()->toArray(), true) );

		if ( $retrieve_payment->isSuccessful() ) {
			$raw_data = json_decode(file_get_contents('php://input'), true);
			$payment_result = $retrieve_payment->getResponseEntity()->getResult();
			$payment_data['status'] = true;
			$payment_data['payment_id'] = $payment_id;
			$payment_data['order_id'] = $payment_result->getReference();
			$payment_data['payever_status'] = $payment_result->getStatus();
			$payment_data['payever_method'] = $payment_result->getPaymentType();
			$payment_data['payever_notice_created_at'] = strtotime($raw_data["created_at"]);
			$payment_data['application_number'] = !empty($payment_result->getPaymentDetails()->getApplicationNumber()) ?
				$payment_result->getPaymentDetails()->getApplicationNumber() : '';
            $payment_data['pan_id'] = $payment_result->getPaymentDetails()->getUsageText();

            $status_mapping = wc_payever_status_mapping();
			if ( version_compare( WOOCOMMERCE_VERSION, '2.2.0', '>=' ) ) {
				$payment_data['payever_wc_status'] = 'wc-' . $status_mapping[ $payment_data['payever_status'] ];
			} else {
				$payment_data['payever_wc_status'] = $status_mapping[ $payment_data['payever_status'] ];
			}
		} else {
			$payment_data['status'] = false;
			$payment_data['error_message'] = $retrieve_payment->getResponseEntity()->getErrorDescription();
			$this->setErrorsToLog( $payment_data['error_message'] );
		} // End if().

		return $payment_data;
	}

	/**
	 * Updating order information
	 *
	 * @param $order_id
	 * @param $payment_data
	 */
	protected function updateOrder( $payment_data ) {
		$order = new WC_Order( $payment_data['order_id'] );
		$order->update_status( $payment_data['payever_wc_status'] );

        /**
         * Woocommerce restocks products only on 'cancelled' status
         */
        if ($payment_data['payever_wc_status'] == 'wc-failed' && version_compare( WOOCOMMERCE_VERSION, '3.5.0', '>=' ) ) {
            wc_maybe_increase_stock_levels( $order->get_id() );
        }

        if ( $this->is_santander( $payment_data['payever_method'] ) ) {
			update_post_meta( $payment_data['order_id'], 'Santander application number', $payment_data['application_number'] );
		}
		update_post_meta( $payment_data['order_id'], 'payment_id', $payment_data['payment_id'] );

		if ( !empty( $payment_data['pan_id'] ) ) {
			update_post_meta( $payment_data['order_id'], 'pan_id', $payment_data['pan_id'] );
		}
	}

	/**
	 * Retrieve payment
	 *
	 * @param integer $payment_id Transaction id.
	 * @param integer $order_id Order id.
	 *
	 * @return mixed
	 */
	public function payeverRetrievePayment( $payment_id, $order_id = 0 ) {
		$callback_url = esc_url( version_compare( WOOCOMMERCE_VERSION, '2.5.0', '>=' ) ? wc_get_cart_url() : WC()->cart->get_cart_url() );
		try {
			$payment_data = $this->preparePayeverPaymentData( $payment_id );
		} catch (Exception $e) {
			if ( trim ( $e->getMessage() ) == self::REFRESH_TOKEN_ERROR ) {
				return $this->payeverRetrievePayment( $payment_id, $order_id );
			} else {
				$this->setErrorsToLog( $e->getMessage() );
				return $callback_url;
			}
		}

		if ( ! $order_id ) {
			$order_id = $payment_data['order_id'];
		}

		if ( $payment_data['status'] ) {
			$order = new WC_Order( $order_id );
			$this->updateOrder( $payment_data );
            $is_reduced = get_post_meta( $order_id, 'payever_order_stock_reduced', true );

			if ( !self::$payever_status_info[$payment_data['payever_status']] ) {
                addPayeverHiddenMethod( 'payever_' . $payment_data['payever_method'] );

                $error = strpos($payment_data['payever_method'], 'santander') !== false
                    ? 'Unfortunately, the application was not successful. Please choose another payment option to pay for your order.'
                    : 'The payment was not successful. Please try again or choose another payment option.';
                $error_code = __($error, 'payever-woocommerce-gateway');

                if ( $is_reduced && version_compare( WOOCOMMERCE_VERSION, '3.5.0', '>=' ) ) {
                    wc_maybe_increase_stock_levels($order_id);
                }

				wc_payever_clear_info();
				wc_payever_display_info( $error_code );

			} else {
				$callback_url = $this->get_return_url( $order );
				if ( ! $is_reduced ) {
                    if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
                        wc_reduce_stock_levels( $order_id );
                    } else {
                        $order->reduce_order_stock();
                    }

					add_post_meta( $order_id, 'payever_order_stock_reduced', '1', true );
				}
			} // End if().
		}

		return $callback_url;
	}

	/**
	 * Html redirect
	 *
	 * @param string $url Url for redirect.
	 */
	public function web_redirect( $url ) {
		echo "<html><head><script language=\"javascript\">
                <!--
                parent.document.location.href=\"{$url}\";
                //-->
                </script>
                </head><body><noscript><meta http-equiv=\"refresh\" content=\"0;url={$url}\"></noscript></body></html>";
	}

	/**
	 * Gets cancel order url
	 *
	 * @param integer $order Order id.
	 *
	 * @return mixed
	 */
	public function get_cancel_order_url( $order ) {
		$get_cancel_order_url = apply_filters( 'woocommerce_get_cancel_order_url', wp_nonce_url( add_query_arg( array(
			'cancel_order' => 'true',
			'order'        => $order->order_key,
			'order_id'     => $order->id,
		), trailingslashit( home_url() ) ), 'woocommerce-cancel_order' ) );

		return esc_url( $get_cancel_order_url );
	}

	/**
	 * Gateway configurations in shop backend
	 *
	 * @return void
	 */
	public function payever_admin_payment_settings() {
		$current_payment   = $this->payment_details[ $this->current_payment_id ];
		$currencyMinMax = strpos($current_payment['payment_key'], 'santander') !== false ? $current_payment['currency'][0] : get_woocommerce_currency();
		$this->form_fields = array(
			'enabled'         => array(
				'title'   => __( 'Enable / Disable', 'payever-woocommerce-gateway' ),
				'type'    => 'checkbox',
				'label'   => sprintf( __( 'Enable %s', 'payever-woocommerce-gateway' ), $current_payment['payment_name'] ),
				'default' => '',
			),
			'title'           => array(
				'title'       => __( 'Payment Title <sup>*</sup>', 'payever-woocommerce-gateway' ),
				'type'        => 'text',
				'description' => '',
				'default'     => '',
			),
			'description'     => array(
				'title'       => __( 'Description <sup>*</sup>', 'payever-woocommerce-gateway' ),
				'type'        => 'textarea',
				'description' => '',
				'default'     => '',
			),
			'accept_fee'      => array(
				'title'             => __( 'Enable / Disable Fee', 'payever-woocommerce-gateway' ),
				'type'              => 'checkbox',
				'label'             => __( 'Merchant covers fees', 'payever-woocommerce-gateway' ),
				'custom_attributes' => array(
					'onclick' => 'return false;',
				),
				'default'           => '',
			),
			'fee'             => array(
				'title'             => __( 'Fixed Fee', 'payever-woocommerce-gateway' ),
				'type'              => 'text',
				'desc_tip'          => true,
				'custom_attributes' => array(
					'readonly' => 'readonly',
				),
				'default'           => '',
			),
			'variable_fee'    => array(
				'title'             => __( 'Variable Fee', 'payever-woocommerce-gateway' ),
				'type'              => 'text',
				'desc_tip'          => true,
				'custom_attributes' => array(
					'readonly' => 'readonly',
				),
				'default'           => '',
			),
			'min_order_total' => array(
				'title'    => __( 'Minimum Order Total', 'payever-woocommerce-gateway' ) . ' (' . $currencyMinMax . ') <sup>*</sup>',
				'type'     => 'text',
				'desc_tip' => true,
				'description' => $currencyMinMax,
				'default'  => '',
			),
			'max_order_total' => array(
				'title'    => __( 'Maximum Order Total', 'payever-woocommerce-gateway' ) . ' (' . $currencyMinMax . ') <sup>*</sup>',
				'type'     => 'text',
				'desc_tip' => true,
				'description' => $currencyMinMax,
				'default'  => '',
			),
		);
	}

	/**
	 * Assign the Configuration data's to its member functions
	 *
	 * @return void
	 */
	public function assign_payment_configuration_data() {
		$this->settings     = array_map( 'trim', $this->settings );
		$this->method_title = 'payever ' . $this->payment_details[ $this->current_payment_id ]['payment_name'];

		if ( 'yes' == $this->settings['enabled'] ) {
			$this->title       = sanitize_text_field( $this->settings['title'] );
			$this->description = sanitize_text_field( $this->settings['description'] );

			$this->accept_fee   = $this->settings['accept_fee'];
			$this->fee          = floatval( $this->settings['fee'] );
			$this->variable_fee = floatval( $this->settings['variable_fee'] );

			$this->min_amount = intval( $this->settings['min_order_total'] );
			$this->max_amount = intval( $this->settings['max_order_total'] );
		}
	}

	/**
	 * Check if the gateway is available for use
	 *
	 * @return bool
	 */
	public function is_available() {
	    /** @var WooCommerce $woocommerce */
		global $woocommerce;
		$is_available = ( 'yes' === $this->enabled && $this->global_settings['enabled'] ) ? true : false;

		if ( is_checkout() ) {
			$countries = $this->payment_details[ $this->current_payment_id ]['countries'];

			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$billing_country = $woocommerce->customer->get_billing_country();
			} else {
				$billing_country = $woocommerce->customer->get_country();
			}
			$shipping_country = $woocommerce->customer->get_shipping_country();

			if ( WC()->cart && 0 < $this->get_order_total() && 0 < $this->max_amount && $this->max_amount < $this->get_order_total() || $this->min_amount >= 0 && $this->min_amount > $this->get_order_total() ) {
				return false;
			}

			$allowed_currency = $this->payment_details[ $this->current_payment_id ]['currency'];
			if ( ! in_array( get_woocommerce_currency(), $allowed_currency ) && ! in_array( 'any', $allowed_currency ) )
				return false;

			if ( ! in_array( $billing_country, $countries ) && ! in_array( 'any', $countries ) )
				return false;

			if ( ! in_array( $shipping_country, $countries ) && ! in_array( 'any', $countries ) )
				return false;

			if ( !validateHiddenMethods($this->current_payment_id) )
				return false;
		}

		return $is_available;
	}

	/**
	 * Get the order total in checkout and pay_for_order.
	 *
	 * @return float
	 */
	protected function get_order_total() {
		$total    = 0;
		$order_id = absint( get_query_var( 'order-pay' ) );

		// Gets order total from "pay for order" page.
		if ( 0 < $order_id ) {
			$order = wc_get_order( $order_id );
			$total = (float) $order->get_total();

			// Gets order total from cart/checkout.
		} elseif ( 0 < WC()->cart->total ) {
			$total = (float) WC()->cart->total;
		}

		return $total;
	}

	/**
	 * Returns the gateway icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		if ( 'yes' == $this->global_settings['display_payment_icon'] ) {
			$option_name = 'woocommerce_' . $this->current_payment_id . '_icon';
			if ( get_option( $option_name ) ) {
				$icon      = get_option( $option_name );
				$icon_html = '<img src="' . $icon . '" alt="' . $this->title . '" class="payever_icon" title="' . $this->title . '" /> ';

				return apply_filters( 'woocommerce_gateway_icon', $icon_html, $this->id );
			}
		}
	}

	/**
	 * Return the gateway's title
	 *
	 * @return string
	 */
	public function get_title() {
		if ( 'yes' == $this->global_settings['display_payment_name'] ) {
			if ( 'no' == $this->accept_fee ) {
				$fixed_fee    = $this->fee;
				$variable_fee = $this->variable_fee;

				if ( 0 < $fixed_fee && 0 < $variable_fee ) {
					$fixed_fee = wp_strip_all_tags( wc_price( $fixed_fee ) );
					$fee_label = "({$variable_fee}% + {$fixed_fee})";
				} elseif ( 0 == $fixed_fee && 0 < $variable_fee ) {
					$fee_label = "(+ {$variable_fee}%)";
				} elseif ( 0 < $fixed_fee && 0 == $variable_fee ) {
					$fixed_fee = wp_strip_all_tags( wc_price( $fixed_fee ) );
					$fee_label = "(+ {$fixed_fee})";
				} else {
					$fee_label = '';
				}
			} else {
				$fee_label = '';
			}

			$title = $this->title . ' ' . $fee_label;
		} else {
			$title = $this->title;
		}

		if ( 0 != $this->global_settings['environment'] ) {
			$modes = wc_payever_get_modes();
			$title .= ' ' . strtoupper( $modes[ $this->global_settings['environment'] ] ) . ' ' . __( 'Mode',
					'payever-woocommerce-gateway' );
		}

		return apply_filters( 'woocommerce_gateway_title', $title, $this->id );
	}

	/**
	 * Return the gateway's description
	 *
	 * @return string
	 */
	public function get_description() {
		$description = $this->description;
		if ( ( 'yes' == $this->global_settings['display_payment_description'] ) && ! empty( $description ) ) {
			return apply_filters( 'woocommerce_gateway_description', $description, $this->id );
		}
	}

	/**
	 * Set this as the current gateway.
	 *
	 * @return void
	 */
	public function set_current() {
		$this->chosen = true;
	}

	/**
	 * Displays the payment form, payment description on checkout
	 *
	 * @return void
	 */
	public function payment_fields() {
		$description = $this->description;
		if ( ( 'yes' == $this->global_settings['display_payment_description'] ) && ! empty( $description ) ) {
			echo esc_html( $description );
		}
	}

	/**
	 * Process the payment and return the result
	 *
	 * @param integer $order_id Order id.
	 *
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$customer_order = new WC_Order( $order_id );

		$this->addToLog( '------------------------------------------------------------------------------------------------' );
		$this->addToLog( 'Order generated for the payment : ' . $this->current_payment_id . '. Order no : ' . $order_id );

		$redirect_mode = ( 'yes' == $this->global_settings['redirect_to_payever'] ) ? true : false;
		$redirect_url = $redirect_mode ? $this->getPaymentUrl( $order_id ) : $customer_order->get_checkout_payment_url( true );

		if ($redirect_url) {
			return array(
				'result'   => 'success',
				'redirect' => $redirect_url,
			);
		}

		return array(
			'result'   => 'failure',
			'redirect' => wc_get_endpoint_url( 'checkout' ),
		);
	}

	/**
	 * WooCommerce thankyou page
	 * calls from hook "woocommerce_thankyou_{gateway_id}"
	 *
	 * @param integer $order_id Order id.
	 */
	public function thankyou_page( $order_id ) {
		if ( ! isset( WC()->session->payever_thankyou_page ) ) {
			WC()->session->set( 'payever_thankyou_page', true );
		}
	}

	/**
	 * WooCommerce receipt page
	 * calls from hook "woocommerce_receipt_{gateway_id}"
	 *
	 * @param integer $order_id Order identificator.
	 */
	public function receipt_page( $order_id ) {
		if ( ! isset( WC()->session->payever_receipt_page ) ) {
			$payment_url = $this->getPaymentUrl( $order_id );
			if ($payment_url) {
				echo '<iframe sandbox="allow-same-origin allow-forms allow-top-navigation allow-scripts" 
				      id="payever_iframe" width="100%" src="' . esc_url( $payment_url ) . '" style="border:none; 
				      min-height: 600px;"></iframe>';

				WC()->session->set( 'payever_receipt_page', true );
			}
		} // End if().
	}

	/**
	 * @param $order_id
	 * @return bool|string
	 */
	private function getPaymentUrl( $order_id )
	{
		$this->generate_payment_parameters( $order_id );

		try {
			$payment_response = WC_Payever_Api::getInstance()->createPaymentRequest( $this->payment_parameters );
			$this->addToLog( 'Create payment response: ' . print_r($payment_response->getResponseEntity()->toArray(), true) );
			if ( $payment_response->isSuccessful() ) {
				$language = empty($this->global_settings['languages']) ? substr($_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2) : $this->global_settings['languages'];
				return $payment_response->getResponseEntity()->getRedirectUrl() . '?_locale=' . $language;
			} else {
				$this->setErrorsToLog( $payment_response->getResponseEntity()->getErrorDescription() );
			} // End if().
		} catch (Exception $e) {
			if ( trim ( $e->getMessage() ) == self::REFRESH_TOKEN_ERROR ) {
				return $this->getPaymentUrl( $order_id );
			} else {
				$this->setErrorsToLog( $e->getMessage() );
			}
		}

		return false;
	}

	/**
	 * Sets errors to log
	 *
	 * @param string $error Debug message.
	 */
	private function setErrorsToLog( $error ) {
		if ( $this->debug_log ) {
			$this->payever_debug_log->add( 'debugpayeverpayments', $error );
			if ( $this->log ) {
				$this->payever_log->add( 'payeverpayments', $error );
			}
		}

		wc_payever_display_info( $error );
	}

	/**
	 * Prints api logs
	 *
	 * @param $apiLogs
	 */
	private function printApiLogs ( $apiLogs )
	{
		foreach ($apiLogs as $apiLog) {
			$this->addToLog( $apiLog );
		}
	}

	/**
	 * Sets to log the message
	 *
	 * @param string $message Debug message.
	 */
	private function addToLog( $message ) {
		if ( $this->debug_log ) {
			$this->payever_debug_log->add( 'debugpayeverpayments', $message );
		}
	}

	/**
	 * Sets customer order
	 *
	 * @param double $amount Price ammount.
	 */
	public function currency_format( $amount ) {
		$this->amount = str_replace( ',', '', sprintf( '%0.2f', $amount ) );
	}

	/**
	 * Gets order products
	 *
	 * @param object $customer_order Customer order.
	 *
	 * @return array Products array
	 */
	protected function get_order_products( $customer_order ) {
		$products = array();
		$items    = $customer_order->get_items();
		foreach ( $items as $item ) {
			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$price_ex = $item->get_subtotal();
				$tax      = $item->get_subtotal_tax();

				$post          = get_post( $item->get_product_id() );
				$thumb         = wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), 'thumbnail' );
				$thumbnail_url = $thumb['0'];
				$url = get_permalink( $item->get_product_id() );
			} else {
				$price_ex = $item['item_meta']['_line_total'][0];
				$tax      = $item['item_meta']['_line_tax'][0];

				$post          = get_post( $item['item_meta']['_product_id'][0] );
				$thumb         = wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), 'thumbnail' );
				$thumbnail_url = $thumb['0'];
				$url = get_permalink( $item['item_meta']['_product_id'][0] );
			}

			$price_incl = $price_ex + $tax;
			$products[] = array(
				'name'        => $item['name'],
				'sku'         => wc_get_product($item->get_product_id())->get_sku(),
				'price'       => round( $price_incl, 2 ),
				'priceNetto'  => $price_ex,
				'vatRate'     => $price_ex > 0 ? round(($price_incl / $price_ex - 1), 2) * 100 : 0,
				'quantity'    => 1,
				'description' => $post->post_excerpt,
				'thumbnail'   => $thumbnail_url,
				'url'         => $url,
			);
		}

		return $products;
	}

	/**
	 * Adding discount as product
	 *
	 * @param array $products.
	 *
	 * @return array Products array
	 */
	protected function add_discount_to_products( $products ) {
		$discount = WC()->cart->discount_cart;
		if ( isset( WC()->cart->discount_cart_tax ) ) {
			$discount += WC()->cart->discount_cart_tax;
		}

		if ( $discount ) {
			$products[] = array(
				'name' => 'Discount',
				'price' => round($discount, 2) * (-1),
				'quantity' => 1,
				'description' => '',
				'thumbnail' => '',
				'url' => '',
			);
		}

		return $products;
	}

	protected function set_product_balance( $products, $shipping_amount, $total ) {
		$total_products = $shipping_amount;
		foreach ( $products as $product ) {
			$total_products += $product['price'];
		}

		$balance = $total - $total_products;
		if (abs($balance)) {
			$products[0]['price'] += $balance;
			$products[0]['price'] = round( $products[0]['price'], 2 );
		}

		return $products;
	}

	/**
	 * Forms the payever payment parameters
	 *
	 * @param integer $order_id The order id.
	 */
	public function generate_payment_parameters( $order_id ) {
		$customer_order = new WC_Order( $order_id );
		$payment_method = $this->payment_details[ $this->current_payment_id ]['payment_key'];
		$products       = $this->get_order_products( $customer_order );

		$redirect_url = WC()->api_request_url( strtolower( get_class( $this ) ) );
		$redirect_url .= strpos( $redirect_url, '?' ) ? '&' : '?';

		$fee = WC()->cart->fee_total;
		$order_total = ( 0 < WC()->cart->total ) ? (float) WC()->cart->total : $customer_order->order_total;
		$shippingAmount = $customer_order->get_total_shipping() + $customer_order->get_shipping_tax();
		$this->currency_format( $order_total );

		$total =  $this->amount - $fee;
		$products = $this->add_discount_to_products( $products );
		$products = $this->set_product_balance( $products, $shippingAmount, $total );

		if ( ! empty( $customer_order->get_billing_country() ) ) {
			$country = $customer_order->get_billing_country();
		} else {
			$base_location = wc_get_base_location();
			$country       = $base_location['country'];
		}
		$this->payment_parameters = array(
			'channel'        => 'wooCommerce',
			'amount'         => number_format( ( $total ), 2, '.', '' ),
			'fee'            => number_format( $shippingAmount, 2, '.', '' ),
			'order_id'       => $order_id,
			'currency'       => get_woocommerce_currency(),
			'cart'           => $products,
			'payment_method' => $payment_method,
			'first_name'     => $customer_order->get_billing_first_name(),
			'last_name'      => $customer_order->get_billing_last_name(),
			'city'           => $customer_order->get_billing_city(),
			'zip'            => $customer_order->get_billing_postcode(),
			'street'         => $customer_order->get_billing_address_1() . ' ' . $customer_order->get_billing_address_2(),
			'country'        => $country,
			'email'          => $customer_order->get_billing_email(),
			'phone'          => $customer_order->get_billing_phone(),
			'success_url'    => $redirect_url . 'type=success&paymentId=--PAYMENT-ID--',
			'pending_url'    => $redirect_url . 'type=processing&paymentId=--PAYMENT-ID--',
			'failure_url'    => $redirect_url . 'type=error&paymentId=--PAYMENT-ID--',
			'cancel_url'     => $redirect_url . 'type=cancel',
			'notice_url'     => $redirect_url . 'type=notice&paymentId=--PAYMENT-ID--',
			'plugin_version' => '1.10.3',
		);
	}

	/**
	 * @param $payment_id
	 * @return string
	 */
	protected function getLockFileName($payment_id)
	{
		$upload_dir      = wp_upload_dir();
		return $upload_dir['basedir'] . '/payever/' . $payment_id . '.lock';
	}

	/**
	 * @param $payment_id
	 */
	public function waitForUnlock($payment_id)
	{
		$filename = $this->getLockFileName($payment_id);
		if (file_exists($filename)) {
			if ((time() - filectime($filename)) > self::LOCKFILE_MAX_LIFETIME) {
				$this->unlock($payment_id);
			} else {
				$waitingTime = 0;
				while ($waitingTime <= self::LOCKFILE_TIME_LOCK && file_exists($filename)) {
					$waitingTime += self::LOCKFILE_TIME_SLEEP;
					sleep(self::LOCKFILE_TIME_SLEEP);
				}
			}
		}
	}

	/**
	 * @param $payment_id
	 */
	public function lockAndBlock($payment_id)
	{
		$lockFile = fopen($this->getLockFileName($payment_id), "w");
		fclose($lockFile);
	}

	/**
	 * @param $payment_id
	 */
	public function unlock($payment_id)
	{
		$fileName = $this->getLockFileName($payment_id);
		if (file_exists($fileName)) {
			unlink($fileName);
		}
	}
}
