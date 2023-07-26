<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Gateway' ) ) {
	return;
}

use Payever\Sdk\Core\Http\RequestEntity;
use Payever\Sdk\Core\Enum\ChannelSet;
use Payever\Sdk\Payments\Http\RequestEntity\CreatePaymentRequest;
use Payever\Sdk\Payments\Http\RequestEntity\CreatePaymentV2Request;
use Payever\Sdk\Payments\Http\RequestEntity\PaymentItemEntity;
use Payever\Sdk\Payments\Http\RequestEntity\SubmitPaymentRequest;
use Payever\Sdk\Payments\Http\MessageEntity\CustomerAddressEntity;
use Payever\Sdk\Payments\Http\MessageEntity\ChannelEntity;
use Payever\Sdk\Payments\Http\MessageEntity\PaymentDataEntity;
use Payever\Sdk\Payments\Action\ActionDecider;
use Payever\Sdk\Payments\Enum\Status;

/**
 * @SuppressWarnings(PHPMD.ElseExpression)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class WC_Payever_Gateway extends WC_Payment_Gateway {

	const CURRENT_PAYEVER_PAYMENT_ID = 'current_payever_payment_id';
	const PAYEVER_PAYMENT_ID = 'payment_id';
	const LOCK_WAIT_SECONDS = 30;

	/**
	 * Total amount of order.
	 *
	 * @var double $amount
	 */
	var $amount;

	/**
	 * @var float
	 */
	var $min_amount = 0;

	/**
	 * @var float
	 */
	var $max_amount = 0;

	/**
	 * Plugin settings.
	 *
	 * @var array $plugin_settings
	 */
	var $plugin_settings = array();

	/**
	 * Supported features
	 *
	 * @var array
	 */
	public $supports = array( 'products', 'refunds' );

	/**
	 * @var bool
	 */
	protected $is_redirect_method = false;

	/**
	 * @var array
	 */
	protected static $payever_status_info = array(
		'STATUS_PAID'       => true,
		'STATUS_ACCEPTED'   => true,
		'STATUS_IN_PROCESS' => true,
		'STATUS_CANCELLED'  => false,
		'STATUS_FAILED'     => false,
		'STATUS_DECLINED'   => false,
		'STATUS_REFUNDED'   => false,
		'STATUS_NEW'        => false,
	);

	/** @var WC_Payever_Order_Total */
	private $order_total_model;

	/**
	 * Construct
	 */
	public function __construct( $current_payment_id ) {
		global $_SESSION;
		if ( ! isset( $_SESSION ) ) {
			session_start();
		}

		$this->id              = $current_payment_id;
		$this->plugin_settings = WC_Payever_Helper::instance()->get_payever_plugin_settings();
		// $this->has_fields = true;
		$this->init_settings();
		$this->payever_admin_payment_settings();
		$this->assign_payment_configuration_data();

		$this->countries = $this->settings['countries'];

		if ( ! array_key_exists( 'method_code', $this->settings ) ) {
			$this->settings['method_code'] = WC_Payever_Helper::instance()->remove_payever_prefix( $current_payment_id );
		}

		add_filter(
			'woocommerce_thankyou_order_received_text',
			array(
				&$this,
				'payever_thankyou_order_received_text',
			),
			10,
			2
		);

		add_action( 'woocommerce_api_' . strtolower( get_class( $this ) ), array( &$this, 'check_payever_callback' ) );

		WC_Payever_Helper::assert_wc_version_exists();

		if ( version_compare( WOOCOMMERCE_VERSION, '2.0.0', '>=' ) ) {
			add_action(
				'woocommerce_update_options_payment_gateways_' . $this->id,
				array( $this, 'process_admin_options' )
			);
		} else {
			add_action( 'woocommerce_update_options_payment_gateways', array( $this, 'process_admin_options' ) );
		}

		add_action( 'woocommerce_api_execute_commands', array( &$this, 'execute_commands' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( &$this, 'thankyou_page' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( &$this, 'receipt_page' ) );

		if ( version_compare( WOOCOMMERCE_VERSION, '2.3.0', '<' ) ) {
			add_action( 'woocommerce_order_details_after_order_table', array( &$this, 'display_transaction_info' ) );
		} elseif ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '<' ) ) {
			add_action( 'woocommerce_order_items_table', array( &$this, 'align_transaction_info' ) );
		} else {
			add_action(
				'woocommerce_order_details_after_order_table_items',
				array(
					&$this,
					'align_transaction_info',
				)
			);
		}

		WC_Payever_Helper::instance()->clear_session_fragments();
	}

	/**
	 * /wc-api/execute_commands/?token=:token
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 */
	function execute_commands() {
		$result = 'error';

		try {
			$token   = isset( $_GET['token'] ) ? sanitize_text_field( $_GET['token'] ) : '';
			$businessUuid = $this->plugin_settings[ WC_Payever_Helper::PAYEVER_BUSINESS_ID ];
			$isValidToken = WC_Payever_Api::getInstance()
								->getThirdPartyPluginsApiClient()
								->validateToken( $businessUuid, $token );

			if ( $isValidToken ) {
				WC_Payever_Plugin_Command_Cron::executePluginCommands();
				$result = 'success';
				$message = 'The commands have been executed successfully';
			} else {
				throw new \Exception( 'Invalid token' );
			}
		} catch ( Exception $e ) {
			$this->logException( $e );
			header( 'HTTP/1.1 400 BAD REQUEST' );
			$message = $e->getMessage();
		}

		wp_send_json(
			array(
				'message' => $message,
				'result'  => $result,
			)
		);
	}

	/**
	 * @param Exception $exception
	 * @return void
	 */
	public function logException( \Exception $exception ) {
		$message = sprintf(
			'Exception with message "%s" occurred in %s on line %s',
			$exception->getMessage(),
			$exception->getFile(),
			$exception->getLine()
		);

		WC_Payever_Api::getInstance()->getLogger()->error( $message );
	}


	/**
	 * @param $text
	 * @param WC_Order|null $order
	 *
	 * @return string
	 */
	public function payever_thankyou_order_received_text( $text, $order ) {
		if ( WC_Payever_Helper::instance()->validate_order_payment_method( $order ) && strpos( $order->get_status(), 'on-hold' ) !== false ) {
			return __( 'Thank you, your order has been received. You will receive an update once your request has been processed.', 'payever-woocommerce-gateway' );
		} else {
			return $text;
		}
	}

	/**
	 * Callback function
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.DevelopmentCodeFragment)
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	* @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 */
	function check_payever_callback() {
		$callback_url = esc_url( version_compare( WOOCOMMERCE_VERSION, '2.5.0', '>=' ) ? wc_get_cart_url() : WC()->cart->get_cart_url() );
		$type         = isset( $_GET['type'] ) ? sanitize_text_field( $_GET['type'] ) : '';
		$payment_id   = isset( $_GET['paymentId'] ) ? sanitize_text_field( $_GET['paymentId'] ) : '';
		$locker       = WC_Payever_Api::getInstance()->getLocker();
		$logger       = WC_Payever_Api::getInstance()->getLogger();
		$logger->info( sprintf( 'Handling callback type: %s', $type ) );
		switch ( $type ) {
			case 'finish':
				$order_id = isset( $_GET['reference'] ) ? sanitize_text_field( $_GET['reference'] ) : 0;
				$token    = isset( $_GET['token'] ) ? sanitize_text_field( $_GET['token'] ) : '';
				$message  = 'Token is invalid';
				if ( WC_Payever_Helper::instance()->getHash( $order_id ) === $token ) {
					$message    = 'Tokens are matched';
					$payment_id = get_post_meta( $order_id, self::CURRENT_PAYEVER_PAYMENT_ID, true );
				}
				$logger->debug( $message );

				if ( empty( $payment_id ) ) {
					$logger->critical( 'payment_id is missing', array( $_GET ) );

					$this->web_redirect( $callback_url );

					break;
				}

				self::$payever_status_info['STATUS_NEW'] = true;
				$callback_url                            = $this->payever_retrieve_payment( $payment_id, $order_id );
				$this->web_redirect( $callback_url );

				break;
			case 'cancel':
				// Mark order cancelled
				$order_id = absint( WC()->session->get( 'order_awaiting_payment' ) );
				if ( $order_id > 0 ) {
					$order = wc_get_order( $order_id );
					$message = __( 'Order has been cancelled by customer.', 'payever-woocommerce-gateway' );

					if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
						$order->update_status( 'cancelled', $message );
					} else {
						$order->cancel_order( $message );
					}

					$logger->info( sprintf( 'Order %s was cancelled by customer', $order_id ) );
				}

				WC_Payever_Helper::instance()->add_session_notices( __( 'Payment was canceled', 'payever-woocommerce-gateway' ) );
				$this->web_redirect( $callback_url );

				break;
			case 'error':
			case 'success':
			case 'processing':
				$callback_url = $this->payever_retrieve_payment( $payment_id );
				$this->web_redirect( $callback_url );
				break;
			case 'notice':
				try {
					$notificationProcessor = new WC_Payever_Notification_Processor(
						new WC_Payever_Notification_Handler(),
						$locker,
						$logger
					);

					$headers = WC_Payever_Helper::instance()->get_request_headers();

					if ( isset( $headers['X-Payever-Signature'] ) ) {
						$notificationResult = $notificationProcessor
							->validateSignature( $payment_id, $headers['X-Payever-Signature'] )
							->processNotification();
					} else {
						$retrieve_payment   = WC_Payever_Api::getInstance()->getPaymentsApiClient()->retrievePaymentRequest( $payment_id );
						$raw_data           = json_decode( file_get_contents( 'php://input' ), true );
						$payload            = array(
							'data'       => array(
								'payment' => $retrieve_payment->getResponseEntity()->getResult()->toArray(),
							),
							'created_at' => $raw_data['created_at'],
						);
						$notificationResult = $notificationProcessor
							->skipSignatureValidation()
							->processNotification( json_encode( $payload ) );
					}

					echo $notificationResult->__toString();
				} catch ( Exception $e ) {
					header( 'HTTP/1.1 400 BAD REQUEST' );
					echo json_encode(
						array(
							'result'  => 'error',
							'message' => $e->getMessage(),
						)
					);
					$locker->releaseLock( $payment_id );
				}

				break;
		} // End switch().

		exit();
	}

	/**
	 * Preparing payever payment data
	 *
	 * @param $payment_id
	 *
	 * @return array
	 * @throws Exception
	 */
	protected function prepare_payever_payment_data( $payment_id ) {
		$payment_data     = array();
		$retrieve_payment = WC_Payever_Api::getInstance()->getPaymentsApiClient()->retrievePaymentRequest( $payment_id );

		if ( $retrieve_payment->isSuccessful() ) {
			$payment_result                     = $retrieve_payment->getResponseEntity()->getResult();
			$payment_data['status']             = true;
			$payment_data['payment_id']         = $payment_id;
			$payment_data['order_id']           = $payment_result->getReference();
			$payment_data['payever_status']     = $payment_result->getStatus();
			$payment_data['payever_method']     = $payment_result->getPaymentType();
			$payment_data['application_number'] = $payment_result->getPaymentDetails()->getApplicationNumber();
			$payment_data['pan_id']             = $payment_result->getPaymentDetails()->getUsageText();

			$status_mapping = WC_Payever_Helper::instance()->get_payever_status_mapping();
			if ( version_compare( WOOCOMMERCE_VERSION, '2.2.0', '>=' ) ) {
				$payment_data['payever_wc_status'] = 'wc-' . $status_mapping[ $payment_data['payever_status'] ];
			} else {
				$payment_data['payever_wc_status'] = $status_mapping[ $payment_data['payever_status'] ];
			}
		} else {
			$payment_data['status'] = false;
		} // End if().

		return $payment_data;
	}

	/**
	 * Updating order information
	 *
	 * @param $order_id
	 * @param $payment_data
	 */
	protected function update_order( $payment_data ) {
		$order = new WC_Order( $payment_data['order_id'] );
		$order->update_status( $payment_data['payever_wc_status'] );

		/**
		 * Woocommerce restocks products only on 'cancelled' status
		 */
		if ( 'wc-failed' == $payment_data['payever_wc_status'] && version_compare( WOOCOMMERCE_VERSION, '3.5.0', '>=' ) ) {
			wc_maybe_increase_stock_levels( $order->get_id() );
		}

		if ( WC_Payever_Helper::instance()->is_santander( $payment_data['payever_method'] ) ) {
			update_post_meta( $payment_data['order_id'], 'Santander application number', $payment_data['application_number'] );
		}
		update_post_meta( $payment_data['order_id'], self::PAYEVER_PAYMENT_ID, $payment_data['payment_id'] );

		if ( ! empty( $payment_data['pan_id'] ) ) {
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
	public function payever_retrieve_payment( $payment_id, $order_id = 0 ) {
		$callback_url = esc_url( version_compare( WOOCOMMERCE_VERSION, '2.5.0', '>=' ) ? wc_get_cart_url() : WC()->cart->get_cart_url() );
		$locker       = WC_Payever_Api::getInstance()->getLocker();
		$locker->acquireLock( $payment_id, self::LOCK_WAIT_SECONDS );
		try {
			$payment_data = $this->prepare_payever_payment_data( $payment_id );
		} catch ( Exception $e ) {
			WC_Payever_Helper::instance()->add_session_notices( $e->getMessage() );
			$locker->releaseLock( $payment_id );

			return $callback_url;
		}

		if ( ! $order_id ) {
			$order_id = $payment_data['order_id'];
		}

		if ( $payment_data['status'] ) {
			$order = new WC_Order( $order_id );
			$this->update_order( $payment_data );

			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$order->set_transaction_id( $payment_data['payment_id'] );
				$order->save();
			}

			$is_reduced = get_post_meta( $order_id, 'payever_order_stock_reduced', true );

			if ( ! self::$payever_status_info[ $payment_data['payever_status'] ] ) {
				WC_Payever_Helper::instance()->add_payever_hidden_method( $payment_data['payever_method'] );

				$error      = WC_Payever_Helper::instance()->is_santander( $payment_data['payever_method'] )
					? 'Unfortunately, the application was not successful. Please choose another payment option to pay for your order.'
					: 'The payment was not successful. Please try again or choose another payment option.';
				$error_code = __( $error, 'payever-woocommerce-gateway' );

				$this->increase_order_stock( $is_reduced, $order_id );

				WC_Payever_Helper::instance()->clear_session_notices();
				WC_Payever_Helper::instance()->add_session_notices( $error_code );
			} else {
				$callback_url = $this->get_return_url( $order );
				$this->reduce_order_stock( $is_reduced, $order );
			} // End if().
		}
		$locker->releaseLock( $payment_id );

		return $callback_url;
	}

	/**
	 * @param $is_reduced
	 * @param $order_id
	 */
	private function increase_order_stock( $is_reduced, $order_id ) {
		if ( $is_reduced && version_compare( WOOCOMMERCE_VERSION, '3.5.0', '>=' ) ) {
			wc_maybe_increase_stock_levels( $order_id );
		}
	}

	/**
	 * @param bool $is_reduced_before
	 * @param WC_Order $order
	 */
	private function reduce_order_stock( $is_reduced_before, $order ) {
		if ( $is_reduced_before ) {
			return;
		}

		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$order_id = $order->get_id();
			wc_reduce_stock_levels( $order_id );
		} else {
			$order_id = $order->id;
			$order->reduce_order_stock();
		}

		add_post_meta( $order_id, 'payever_order_stock_reduced', '1', true );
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
	 * @param WC_Order $order Order id.
	 *
	 * @return mixed
	 */
	public function get_cancel_order_url( $order ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$order_id  = $order->get_id();
			$order_key = $order->get_order_key();
		} else {
			$order_id  = $order->id;
			$order_key = $order->order_key;
		}
		$get_cancel_order_url = apply_filters(
			'woocommerce_get_cancel_order_url',
			wp_nonce_url(
				add_query_arg(
					array(
						'cancel_order' => 'true',
						'order'        => $order_key,
						'order_id'     => $order_id,
					),
					trailingslashit( home_url() )
				),
				'woocommerce-cancel_order'
			)
		);

		return esc_url( $get_cancel_order_url );
	}

	/**
	 * Gateway configurations in shop backend
	 *
	 * @return void
	 */
	public function payever_admin_payment_settings() {
		$currencyMinMax = WC_Payever_Helper::instance()->is_santander( $this->id )
			? $this->settings['currencies'][0]
			: get_woocommerce_currency();

		$this->form_fields = array(
			'enabled'         => array(
				'title'   => __( 'Enable / Disable', 'payever-woocommerce-gateway' ),
				'type'    => 'checkbox',
				'label'   => sprintf( __( 'Enable %s', 'payever-woocommerce-gateway' ), $this->settings['title'] ),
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
				'title'       => __( 'Minimum Order Total', 'payever-woocommerce-gateway' ) . ' (' . $currencyMinMax . ') <sup>*</sup>',
				'type'        => 'text',
				'desc_tip'    => true,
				'description' => $currencyMinMax,
				'default'     => '',
			),
			'max_order_total' => array(
				'title'       => __( 'Maximum Order Total', 'payever-woocommerce-gateway' ) . ' (' . $currencyMinMax . ') <sup>*</sup>',
				'type'        => 'text',
				'desc_tip'    => true,
				'description' => $currencyMinMax,
				'default'     => '',
			),
		);

		if ( array_key_exists( 'is_redirect_method', $this->settings ) ) {
			$this->form_fields['is_redirect_method'] = array(
				'title'   => __( 'Is redirect method', 'payever-woocommerce-gateway' ),
				'type'    => 'checkbox',
				'label'   => sprintf( __( 'Apply submit payment for %s', 'payever-woocommerce-gateway' ), $this->settings['title'] ),
				'default' => '',
			);
		}
	}

	/**
	 * Assign the Configuration data's to its member functions
	 *
	 * @return void
	 */
	public function assign_payment_configuration_data() {
		$this->method_title       = $this->settings['title'];
		$this->method_description = $this->settings['description'];

		if ( 'yes' == $this->settings['enabled'] ) {
			$this->title       = sanitize_text_field( $this->settings['title'] );
			$this->description = sanitize_text_field( $this->settings['description'] );

			$this->accept_fee   = $this->settings['accept_fee'];
			$this->fee          = floatval( $this->settings['fee'] );
			$this->variable_fee = floatval( $this->settings['variable_fee'] );

			$this->is_redirect_method = array_key_exists( 'is_redirect_method', $this->settings )
				? 'yes' == $this->settings['is_redirect_method'] ? true : false
				: false;

			$this->min_amount = intval( $this->settings['min_order_total'] );
			$this->max_amount = intval( $this->settings['max_order_total'] );
		}
	}

	/**
	 * Check if the gateway is available for use
	 *
	 * @return bool
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	public function is_available() {
		/** @var WooCommerce $woocommerce */
		global $woocommerce;
		$is_available = ( 'yes' === $this->enabled && $this->plugin_settings[ WC_Payever_Helper::PAYEVER_ENABLED ] ) ? true : false;

		if ( is_checkout() ) {

			if ( ! isset( $this->settings['countries'] ) || ! isset( $this->settings['currencies'] ) ) {
				return false;
			}

			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$billing_country = $woocommerce->customer->get_billing_country();
			} else {
				$billing_country = $woocommerce->customer->get_country();
			}
			$shipping_country = $woocommerce->customer->get_shipping_country();

			if ( WC()->cart && 0 < $this->get_order_total() && 0 < $this->max_amount && $this->max_amount < $this->get_order_total() || $this->min_amount >= 0 && $this->min_amount > $this->get_order_total() ) {
				return false;
			}

			if ( ! in_array( get_woocommerce_currency(), $this->settings['currencies'] ) && ! in_array( 'any', $this->settings['currencies'] ) ) {
				return false;
			}

			if ( ! in_array( $billing_country, $this->settings['countries'] ) && ! in_array( 'any', $this->settings['countries'] ) ) {
				return false;
			}

			if ( ! in_array( $shipping_country, $this->settings['countries'] ) && ! in_array( 'any', $this->settings['countries'] ) ) {
				return false;
			}

			if ( ! WC_Payever_Helper::instance()->validate_hidden_methods( $this->settings['method_code'] ) ) {
				return false;
			}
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
		} elseif ( 0 < WC()->cart->get_total( false ) ) {
			$total = (float) WC()->cart->get_total( false );
		}

		if ( 0 === $total && version_compare( WOOCOMMERCE_VERSION, '3.5', '<' ) ) {
			$total = WC()->cart->total;
		}

		return sprintf( '%.2f', $total );
	}

	/**
	 * Returns the gateway icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		if ( 'yes' === $this->plugin_settings[ WC_Payever_Helper::PAYEVER_DISPLAY_ICON ] ) {
			if ( $this->settings['icon'] ) {
				$icon_html = '<img src="' . $this->settings['icon'] . '" alt="' . $this->title . '" class="payever_icon" title="' . $this->title . '" /> ';

				return apply_filters( 'woocommerce_gateway_icon', $icon_html, $this->id );
			}
		}
	}

	/**
	 * Returns the gateway's title
	 *
	 * @return string
	 */
	public function get_title() {
		$title = $this->title;

		if ( 'yes' == $this->plugin_settings[ WC_Payever_Helper::PAYEVER_DISPLAY_TITLE ] ) {
			$fee_label = $this->get_fee_label();
			$title     .= $fee_label;
		}

		if ( 0 != $this->plugin_settings[ WC_Payever_Helper::PAYEVER_ENVIRONMENT ] ) {
			$modes = WC_Payever_Helper::instance()->get_payever_modes();
			$title .= ' ' . strtoupper( $modes[ $this->plugin_settings[ WC_Payever_Helper::PAYEVER_ENVIRONMENT ] ] ) . ' ' . __( 'Mode', 'payever-woocommerce-gateway' ); //@phpmd:ignore
		}

		return apply_filters( 'woocommerce_gateway_title', $title, $this->id );
	}

	/**
	 * Returns fee label
	 *
	 * @return string
	 */
	private function get_fee_label() {
		$fee_label = '';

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
			}
		}

		return $fee_label;
	}

	/**
	 * Return the gateway's description
	 *
	 * @return string
	 */
	public function get_description() {
		$description = $this->description;
		if ( ( 'yes' == $this->plugin_settings[ WC_Payever_Helper::PAYEVER_DISPLAY_DESCRIPTION ] ) && ! empty( $description ) ) {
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
		if ( ( 'yes' == $this->plugin_settings[ WC_Payever_Helper::PAYEVER_DISPLAY_DESCRIPTION ] ) && ! empty( $description ) ) {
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

		WC_Payever_Api::getInstance()->getLogger()->debug( 'Order generated for the payment : ' . $this->id . '. Order no : ' . $order_id );

		$redirect_mode = ( $this->is_redirect_method ?: ( 'yes' == $this->plugin_settings[ WC_Payever_Helper::PAYEVER_REDIRECT_MODE ] ) ) ? true : false;
		$redirect_url  = $redirect_mode ? $this->getPaymentUrl( $order_id ) : $customer_order->get_checkout_payment_url( true );

		if ( $redirect_url ) {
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
	 * Process refund.
	 *
	 * If the gateway declares 'refunds' support, this will allow it to refund.
	 * a passed in amount.
	 *
	 * @param int $order_id Order ID.
	 * @param float|null $amount Refund amount.
	 * @param string $reason Refund reason.
	 *
	 * @return bool|WP_Error True or false based on success, or a WP_Error object.
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );

		try {
			$payment_id    = get_post_meta( $order_id, self::CURRENT_PAYEVER_PAYMENT_ID, true ) ?: get_post_meta( $order_id, self::PAYEVER_PAYMENT_ID, true );
			$api           = WC_Payever_Api::getInstance()->getPaymentsApiClient();
			$actionDecider = new ActionDecider( $api );

			$refund = $order->get_refunds();
			$refund = reset( $refund );

			if ( version_compare( WOOCOMMERCE_VERSION, '3.3.0', '>=' ) &&
				( $refund->get_refunded_payment() || $refund->get_amount() !== $amount )
			) {
				throw new \RuntimeException(
					__(
						'Unable to determine refund entity or refund has already been processed.',
						'payever-woocommerce-gateway'
					)
				);
			}

			if ( WC_Payever_Helper::instance()->is_openbank( $order->payment_method ) ) { // @todo Fix it: payment_method. Get rid of `is_openbank`
				$transaction = $api->retrievePaymentRequest( $payment_id )->getResponseEntity()->getResult();

				if ( $transaction->getStatus() === Status::STATUS_ACCEPTED &&
					$actionDecider->isCancelAllowed( $payment_id, false )
				) {
					$cancel_response = $api->cancelPaymentRequest( $payment_id, $amount );
					$transaction_id  = $cancel_response->getResponseEntity()->getCall()->getId();
					$order->add_order_note(
						__(
							'<p style="color: green;">Cancelled ' . wc_price( $amount ) . '. Transaction ID: ' . $transaction_id . '</p>',
							'payever-woocommerce-gateway'
						)
					);

					if ( version_compare( WOOCOMMERCE_VERSION, '3.3.0', '>=' ) ) {
						$refund->set_refunded_payment( true );
					}

					set_transient(
						'pe_lock_cancel_' . $order_id,
						$amount,
						MINUTE_IN_SECONDS
					);

					return true;
				}
			}

			if ( $actionDecider->isRefundAllowed( $payment_id ) ) {
				WC_Payever_Api::getInstance()->getLogger()->info( 'Refund is allowed' );

				$items = $refund->get_items();

				if ( $items ) {
					$refund_items       = array();
					$total_items_amount = 0;
					$refunded_items     = '';
					foreach ( $items as $item ) {
						$refundItemEntity = new PaymentItemEntity();
						if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
							$total      = abs( $item->get_subtotal() + $item->get_subtotal_tax() );
							$quantity   = abs( $item->get_quantity() );
							$name       = $item->get_name();
							$product_id = $item->get_product_id();
						} else {
							$total      = abs( $item['item_meta']['_line_subtotal'][0] + $item['item_meta']['_line_subtotal_tax'][0] );
							$quantity   = abs( $item['item_meta']['_qty'][0] );
							$name       = $item['name'];
							$product_id = $item['product_id'];
						}

						$refundItemEntity
							->setName( $name )
							->setIdentifier( strval( $product_id ) )
							->setPrice( round( $total / $quantity, 2 ) )
							->setQuantity( intval( $quantity ) );

						$refund_items[]     = $refundItemEntity;
						$total_items_amount += $total;
						$refunded_items     .= $quantity . ' x ' . $name . '<br />';
					}

					if ( round( $amount, 2 ) === round( $total_items_amount, 2 ) ) {
						$refund_response = $api->refundItemsPaymentRequest( $payment_id, $refund_items );
						$transaction_id  = $refund_response->getResponseEntity()->getCall()->getId();

						$order->add_order_note(
							__(
								'<p style="color: green;">Refunded: <br />' . $refunded_items . 'Refunded amount: ' . wc_price( $total_items_amount ) . '. Transaction ID: ' . $transaction_id . '</p>',
								'payever-woocommerce-gateway'
							)
						);

						if ( version_compare( WOOCOMMERCE_VERSION, '3.3.0', '>=' ) ) {
							$refund->set_refunded_payment( true );
						}

						set_transient(
							'pe_lock_refund_' . $order_id,
							$total_items_amount,
							MINUTE_IN_SECONDS
						);

						return true;
					}
				}

				$refund_response = $api->refundPaymentRequest( $payment_id, $amount );
				$transaction_id  = $refund_response->getResponseEntity()->getCall()->getId();

				$order->add_order_note(
					__(
						'<p style="color: green;">Refunded ' . wc_price( $amount ) . '. Transaction ID: ' . $transaction_id . '</p>',
						'payever-woocommerce-gateway'
					)
				);

				if ( version_compare( WOOCOMMERCE_VERSION, '3.3.0', '>=' ) ) {
					$refund->set_refunded_payment( true );
				}

				return true;
			}

			return new WP_Error(
				'refund_failed',
				__( 'Sorry, but refund is not available now', 'payever-woocommerce-gateway' )
			);
		} catch ( Exception $e ) {
			/**
			 * Reset tokens in case some of them caused this error
			 */
			WC_Payever_Api::getInstance()->getPaymentsApiClient()->getTokens()->clear()->save();
			$order->add_order_note(
				__(
					'<p style="color: red;">' . $e->getMessage() . '</p>',
					'payever-woocommerce-gateway'
				)
			);

			return new WP_Error( 'refund_failed', $e->getMessage() );
		}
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

		try {
			$payment_id    = get_post_meta( $order_id, self::CURRENT_PAYEVER_PAYMENT_ID, true ) ?: get_post_meta( $order_id, self::PAYEVER_PAYMENT_ID, true ); //phpcs:ignore
			$api           = WC_Payever_Api::getInstance()->getPaymentsApiClient();
			$transaction = $api->retrievePaymentRequest( $payment_id )->getResponseEntity()->getResult();

			if ( $transaction->getStatus() === Status::STATUS_PAID ) {
				// Update captured items qty
				$order = wc_get_order( $order_id );
				$order_items = $this->get_order_total_model()->get_order_items( $order_id );
				$items = $order->get_items( array( 'line_item', 'shipping', 'fee' ) );
				foreach ( $items as $item_id => $item ) {
					if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
						/** @var WC_Order_Item $item */
						$item_id  = $item->get_id();
						$quantity = $item->get_quantity();
					} else {
						/** @var array $item */
						$quantity = $item['item_meta']['_qty'][0];
					}

					foreach ( $order_items as $key => $order_item ) {
						if ( $item_id == $order_item['item_id'] ) {
							$order_items[ $key ]['captured_qty'] += $quantity;
						}
					}

					update_post_meta( $order_id, '_payever_order_items', $order_items );
				}

				$this->get_order_total_model()->get_order_items( $order_id );
			}
		} catch ( Exception $exception ) {
			$this->logException( $exception );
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
			if ( $payment_url ) {
				echo '<iframe sandbox="allow-same-origin allow-forms allow-top-navigation allow-scripts allow-modals allow-popups allow-popups-to-escape-sandbox" 
					  id="payever_iframe" width="100%" src="' . esc_url( $payment_url ) . '" style="border:none; 
					  min-height: 600px;"></iframe>';

				WC()->session->set( 'payever_receipt_page', true );
			}
		} // End if().
	}

	/**
	 * @param $order_id
	 *
	 * @return bool|string
	 */
	private function getPaymentUrl( $order_id ) {
		try {
			if ( WC_Payever_Helper::instance()->is_v2_api_version() ) {
				return $this->create_payment_v2( $order_id );
			} else {
				return $this->is_redirect_method ? $this->submit_payment( $order_id ) : $this->create_payment( $order_id );
			}
		} catch ( Exception $e ) {
			WC_Payever_Helper::instance()->add_session_notices( $e->getMessage() );
		}

		return false;
	}

	/**
	 * Gets order products
	 *
	 * @param WC_Order $customer_order Customer order.
	 *
	 * @return array Products array
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	protected function get_order_products( $customer_order ) {
		$products = array();
		$items    = $customer_order->get_items( array( 'line_item' ) );

		foreach ( $items as $item ) {
			/** @var WC_Order_Item_Product $item */
			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$quantity   = $item->get_quantity();
				$price_ex   = $customer_order->get_line_subtotal( $item, false, false ) / $quantity;
				$price_incl = $customer_order->get_line_subtotal( $item, true, false ) / $quantity;

				$thumb = wp_get_attachment_image_src( $item->get_product()->get_image_id(), 'thumbnail' );
				if ( $thumb ) {
					$thumbnail_url = array_shift( $thumb );
				} else {
					$thumbnail_url = wc_placeholder_img_src( 'thumbnail' );
				}

				$post = get_post( $item->get_product_id() );
				$url  = $item->get_product()->get_permalink();

				$product_id   = $item->get_product_id();
				$variation_id = $item->get_variation_id();
			} else {
				$price_ex = $item['item_meta']['_line_subtotal'][0];
				$tax      = $item['item_meta']['_line_subtotal_tax'][0];
				$quantity = $item['item_meta']['_qty'][0];

				$post          = get_post( $item['item_meta']['_product_id'][0] );
				$thumb         = wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), 'thumbnail' );
				$thumbnail_url = $thumb['0'];
				$url           = get_permalink( $item['item_meta']['_product_id'][0] );

				$price_incl = ( $price_ex + $tax ) / $quantity;
				$price_ex   /= $quantity;

				$product_id   = $item['product_id'];
				$variation_id = $item['variation_id'];
			}

			$products[] = array(
				'name'        => $item['name'],
				'sku'         => sanitize_title( wc_get_product( $product_id )->get_sku() ),
				'price'       => apply_filters( 'pe_round', $price_incl ),
				'priceNetto'  => apply_filters( 'pe_round', floatval( $price_ex ) ),
				'identifier'  => strval( $variation_id ? $variation_id : $product_id ),
				'vatRate'     => $price_ex > 0 ? apply_filters( 'pe_round', ( $price_incl / $price_ex - 1 ) ) * 100 : 0,
				'quantity'    => intval( $quantity ),
				'description' => $post->post_excerpt,
				'thumbnail'   => $thumbnail_url,
				'url'         => $url,
			);
		}

		// Add discount line
		if ( $customer_order->get_total_discount( false ) > 0 ) {
			$discount_incl = $customer_order->get_total_discount( false );

			$products[] = array(
				'name'        => __( 'Discount', 'payever-woocommerce-gateway' ),
				'price'       => apply_filters( 'pe_round', - 1 * $discount_incl ),
				'identifier'  => 'discount',
				'quantity'    => 1,
				'description' => '',
				'thumbnail'   => '',
				'url'         => '',
			);
		}

		// Add fee lines
		$payever_fee = 0;
		foreach ( $customer_order->get_fees() as $fee ) {
			if ( version_compare( WOOCOMMERCE_VERSION, '3.0', '<' ) ) {
				$fee_name = $fee['name'];
				$fee_ex   = floatval( $fee['line_total'] );
				$fee_tax  = floatval( $fee['line_tax'] );
			} else {
				/** @var WC_Order_Item_Fee $fee */
				$fee_name = $fee->get_name();
				$fee_ex   = $fee->get_total();
				$fee_tax  = $fee->get_total_tax();
			}

			// Skip payever fees
			if ( __( 'payever Fee', 'payever-woocommerce-gateway' ) === $fee_name ) {
				$payever_fee += ( $fee_ex + $fee_tax );
				continue;
			}

			if ( version_compare( WOOCOMMERCE_VERSION, '3.5', '<' ) ) {
				$item_id = $fee['id'];
			} else {
				$item_id = $fee->get_id();
			}

			$fee_rate = ( abs( $fee_tax ) > 0 ) ? round( 100 / ( $fee_ex / $fee_tax ) ) : 0;

			$products[] = array(
				'name'        => $fee_name,
				'price'       => apply_filters( 'pe_round', $fee_ex + $fee_tax ),
				'identifier'  => 'fee-' . $item_id,
				'vatRate'     => $fee_rate,
				'quantity'    => 1,
				'description' => '',
				'thumbnail'   => '',
				'url'         => '',
			);
		}

		// Order shipping
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0', '<' ) ) {
			$shipping_amount = $customer_order->get_total_shipping() + $customer_order->get_shipping_tax();
		} else {
			$shipping_amount = $customer_order->get_shipping_total() + $customer_order->get_shipping_tax();
		}

		// Verify totals
		$total = 0;
		foreach ( $products as $product ) {
			$total += ( $product['price'] * $product['quantity'] );
		}

		$diff = apply_filters( 'pe_round', $customer_order->get_total() - ( $total + $payever_fee + $shipping_amount ) );
		if ( abs( $diff ) >= 0.01 ) {
			$products[] = array(
				'name'        => __( 'Fee', 'payever-woocommerce-gateway' ),
				'price'       => apply_filters( 'pe_round', $diff ),
				'identifier'  => 'fee',
				'quantity'    => 1,
				'description' => '',
				'thumbnail'   => '',
				'url'         => '',
			);
		}

		return $products;
	}

	/**
	 * Create payment request
	 *
	 * @param $order_id
	 *
	 * @return string
	 * @throws Exception
	 */
	private function create_payment( $order_id ) {
		$payment_parameters = $this->build_payment_parameters( $order_id, new CreatePaymentRequest() );

		$payment_response = WC_Payever_Api::getInstance()
								->getPaymentsApiClient()
								->createPaymentRequest( $payment_parameters );

		$language = empty( $this->plugin_settings[ WC_Payever_Helper::PAYEVER_LANGUAGES ] )
			? substr( $_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2 )
			: $this->plugin_settings[ WC_Payever_Helper::PAYEVER_LANGUAGES ];

		return $payment_response->getResponseEntity()->getRedirectUrl() . '?_locale=' . $language;
	}

	/**
	 * Submit payment request
	 *
	 * @param $order_id
	 *
	 * @return string
	 * @throws Exception
	 */
	private function submit_payment( $order_id ) {
		$payment_parameters = $this->build_payment_parameters( $order_id, new SubmitPaymentRequest() );

		$params  = array(
			'reference' => $order_id,
			'token'     => WC_Payever_Helper::instance()->getHash( $order_id ),
		);
		$payment = array(
			'frontendFinishUrl' => $this->generateCallbackUrl( 'finish', null, $params ),
			'frontendCancelUrl' => $this->generateCallbackUrl( 'cancel' ),
		);
		$payment_parameters->setPaymentData( $payment );
		$payment_response = WC_Payever_Api::getInstance()->getPaymentsApiClient()->submitPaymentRequest( $payment_parameters );
		update_post_meta( $order_id, self::CURRENT_PAYEVER_PAYMENT_ID, $payment_response->getResponseEntity()->getResult()->getId() );

		return $payment_response->getResponseEntity()->getResult()->getPaymentDetails()->getRedirectUrl();
	}

	/**
	 * Create payment request
	 *
	 * @param $order_id
	 *
	 * @return string
	 * @throws Exception
	 */
	private function create_payment_v2( $order_id ) {
		$payment_parameters = $this->build_payment_parameters( $order_id, new CreatePaymentV2Request() );

		$payment_data = $payment_parameters->getPaymentData();
		if ( ! $payment_data ) {
			$payment_data = new PaymentDataEntity();
		}

		$payment_data->setForceRedirect( (bool) $this->is_redirect_method );
		$payment_parameters->setPaymentData( $payment_data );

		$payment_response = WC_Payever_Api::getInstance()
								->getPaymentsApiClient()
								->createPaymentV2Request( $payment_parameters );

		$redirect_url = $payment_response->getResponseEntity()->getRedirectUrl();
		if ( ! $this->is_redirect_method ) {
			$language = empty( $this->plugin_settings[ WC_Payever_Helper::PAYEVER_LANGUAGES ] )
				? substr( $_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2 )
				: $this->plugin_settings[ WC_Payever_Helper::PAYEVER_LANGUAGES ];

			$redirect_url .= '?_locale=' . $language;
		}

		return $redirect_url;
	}

	/**
	 * Forms the payever payment parameters
	 *
	 * @param SubmitPaymentRequest|CreatePaymentRequest|CreatePaymentV2Request $request
	 * @param $order_id
	 *
	 * @return SubmitPaymentRequest|CreatePaymentRequest|CreatePaymentV2Request
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
	 */
	public function build_payment_parameters( $order_id, RequestEntity $request ) {
		$customer_order = new WC_Order( $order_id );
		$products       = $this->get_order_products( $customer_order );

		$order_total = $customer_order->get_total();

		if ( version_compare( WOOCOMMERCE_VERSION, '3.0', '<' ) ) {
			$currency        = $customer_order->get_order_currency();
			$shipping_amount = $customer_order->get_total_shipping() + $customer_order->get_shipping_tax();
		} else {
			$currency        = $customer_order->get_currency();
			$shipping_amount = $customer_order->get_shipping_total() + $customer_order->get_shipping_tax();
		}

		// Calculate fees
		$payever_fee = 0;
		$fee         = 0;
		$fee_name    = __( 'payever Fee', 'payever-woocommerce-gateway' );
		foreach ( $customer_order->get_fees() as $order_item_fee ) {
			if ( version_compare( WOOCOMMERCE_VERSION, '3.0', '<' ) ) {
				$order_item_fee_name      = $order_item_fee['name'];
				$order_item_fee_total     = floatval( $order_item_fee['line_total'] );
				$order_item_fee_total_tax = floatval( $order_item_fee['line_total_tax'] );
			} else {
				/** @var WC_Order_Item_Fee $order_item_fee */
				$order_item_fee_name      = $order_item_fee->get_name();
				$order_item_fee_total     = floatval( $order_item_fee->get_total() );
				$order_item_fee_total_tax = $order_item_fee->get_total_tax();
			}

			if ( $fee_name === $order_item_fee_name ) {
				$payever_fee += ( $order_item_fee_total + $order_item_fee_total_tax );
			} else {
				$fee += ( $order_item_fee_total + $order_item_fee_total_tax );
			}
		}

		if ( version_compare( WOOCOMMERCE_VERSION, '3.0', '<' ) ) {
			$billing_country = $customer_order->billing_country;
		} else {
			$billing_country = $customer_order->get_billing_country();
		}

		if ( ! empty( $billing_country ) ) {
			$country = $billing_country;
		} else {
			$base_location = wc_get_base_location();
			$country       = $base_location['country'];
		}

		$order_id = strval( $order_id );
		if ( strlen( $order_id ) < 4 ) {
			$order_id = str_repeat( '0', 4 - strlen( $order_id ) ) . $order_id;
		}

		$payment_parameters = $request;

		// set order data
		$payment_parameters
			->setAmount( apply_filters( 'pe_format', $order_total - $payever_fee ) )
			->setFee( apply_filters( 'pe_format', $shipping_amount ) )
			->setOrderId( $order_id )
			->setCurrency( $currency )
			->setPaymentMethod( $this->settings['method_code'] )
			->setCart( json_encode( $products ) );

		if ( array_key_exists( 'variant_id', $this->settings ) ) {
			$payment_parameters->setVariantId( $this->settings['variant_id'] );
		}

		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.4', '>' ) ) {
			if ( $customer_order->has_shipping_address() ) {
				$country = $customer_order->get_shipping_country();
				$state   = $customer_order->get_shipping_state();

				$shippingAddress = new CustomerAddressEntity();
				$shippingStreet  = trim( $customer_order->get_shipping_address_1() . ' ' . $customer_order->get_shipping_address_2() );
				$shippingAddress
					->setFirstName( $customer_order->get_shipping_first_name() )
					->setLastName( $customer_order->get_shipping_last_name() )
					->setCity( $customer_order->get_shipping_city() )
					->setZip( $customer_order->get_shipping_postcode() )
					->setStreet( $shippingStreet )
					->setCountry( $country );

				if ( ! empty( $state ) ) {
					$states = WC()->countries->get_states( $country );
					$shippingAddress->setRegion( isset( $states[ $state ] ) ? $states[ $state ] : $state );
				}

				$payment_parameters->setShippingAddress( $shippingAddress );
			}
		} else {
			if ( $customer_order->shipping_address_1 || $customer_order->shipping_address_2 ) {
				$country = $customer_order->shipping_country;
				$state   = $customer_order->shipping_state;

				$shippingAddress = new CustomerAddressEntity();
				$shippingStreet  = trim( $customer_order->shipping_address_1 . ' ' . $customer_order->shipping_address_2 );
				$shippingAddress
					->setFirstName( $customer_order->shipping_first_name )
					->setLastName( $customer_order->shipping_last_name )
					->setCity( $customer_order->shipping_city )
					->setZip( $customer_order->shipping_postcode )
					->setStreet( $shippingStreet )
					->setCountry( $country );

				if ( ! empty( $state ) ) {
					$states = WC()->countries->get_states( $country );
					$shippingAddress->setRegion( isset( $states[ $state ] ) ? $states[ $state ] : $state );
				}

				$payment_parameters->setShippingAddress( $shippingAddress );
			}
		}

		if ( version_compare( WOOCOMMERCE_VERSION, '3.5', '<' ) ) {
			$billingAddress1 = $customer_order->billing_address_1;
			$billingAddress2 = $customer_order->billing_address_2;
			$firstName       = $customer_order->billing_first_name;
			$lastName        = $customer_order->billing_last_name;
			$city            = $customer_order->billing_city;
			$zip             = $customer_order->billing_postcode;
			$state           = $customer_order->billing_state;
			$email           = $customer_order->billing_email;
			$phone           = $customer_order->billing_phone;
			$company         = $customer_order->billing_company;
		} else {
			$billingAddress1 = $customer_order->get_billing_address_1();
			$billingAddress2 = $customer_order->get_billing_address_2();
			$firstName       = $customer_order->get_billing_first_name();
			$lastName        = $customer_order->get_billing_last_name();
			$city            = $customer_order->get_billing_city();
			$zip             = $customer_order->get_billing_postcode();
			$state           = $customer_order->get_billing_state();
			$email           = $customer_order->get_billing_email();
			$phone           = $customer_order->get_billing_phone();
			$company         = $customer_order->get_billing_company();
		}

		// set billing data
		$street = trim( $billingAddress1 . ' ' . $billingAddress2 );
		if ( $payment_parameters instanceof CreatePaymentV2Request ) {
			$billingAddress = new CustomerAddressEntity();
			$billingAddress
				->setFirstName( $firstName )
				->setLastName( $lastName )
				->setCity( $city )
				->setZip( $zip )
				->setStreet( $street )
				->setCountry( $country );

			if ( ! empty( $state ) ) {
				$states = WC()->countries->get_states( $country );
				$billingAddress->setRegion( isset( $states[ $state ] ) ? $states[ $state ] : $state );
			}

			$payment_parameters->setBillingAddress( $billingAddress );

			// set channel
			$channelEntity = new ChannelEntity();
			$channelEntity
				->setName( ChannelSet::CHANNEL_WOOCOMMERCE )
				->setSource( get_bloginfo( 'version' ) )
				->setType( 'ecommerce' );
			$payment_parameters->setChannel( $channelEntity );

			$payment_data = new PaymentDataEntity();

			if ( ! empty( $company ) ) {
				$payment_data->setOrganizationName( $company );
			}

			$payment_parameters->setPaymentData( $payment_data );
		} else {
			$payment_parameters
				->setFirstName( $firstName )
				->setLastName( $lastName )
				->setCity( $city )
				->setZip( $zip )
				->setStreet( $street )
				->setCountry( $country );
		}

		$payment_parameters
			->setPluginVersion( WC_PAYEVER_PLUGIN_VERSION )
			->setEmail( $email )
			->setPhone( $phone );

		$payment_parameters
			->setSuccessUrl( $this->generateCallbackUrl( 'success' ) )
			->setFailureUrl( $this->generateCallbackUrl( 'error' ) )
			->setCancelUrl( $this->generateCallbackUrl( 'cancel' ) )
			->setNoticeUrl( $this->generateCallbackUrl( 'notice' ) )
			->setPendingUrl( $this->generateCallbackUrl( 'processing' ) );

		return $payment_parameters;
	}

	/**
	 * @param string $type
	 * @param string|null $paymentId
	 * @param array $params
	 *
	 * @return string
	 */
	private function generateCallbackUrl( $type, $paymentId = null, $params = array() ) {
		$params['type'] = $type;
		if ( 'cancel' !== $type && 'finish' !== $type ) {
			$params['paymentId'] = $paymentId ?: '--PAYMENT-ID--';
		}

		$redirect_url = WC()->api_request_url( strtolower( get_class( $this ) ) );
		$redirect_url .= strpos( $redirect_url, '?' ) ? '&' : '?';

		return $redirect_url . http_build_query( $params );
	}

	/**
	 * Calls from the hook "woocommerce_order_details_after_order_table"
	 * To display the customer notes for the order in the success page
	 *
	 * @param object $order
	 *
	 * @return void
	 */
	public static function display_transaction_info( $order ) {
		$payever_payments = array_keys( get_option( WC_Payever_Helper::PAYEVER_ACTIVE_PAYMENTS ) );
		$payment_method   = WC_Payever_Helper::instance()->get_payment_method( $order );
		$customer_note    = WC_Payever_Helper::instance()->get_customer_note( $order );
		if ( in_array( $payment_method, $payever_payments ) && $customer_note ) {
			echo esc_html( wpautop( '<h2>' . __( 'payever transaction details', 'payever-woocommerce-gateway' ) . '</h2>' ) );
			echo esc_html( wpautop( wptexturize( $customer_note ) ) );
		}
	}

	/**
	 * Calls from the hook "woocommerce_order_items_table"
	 * To align the customer notes in the order success page
	 *
	 * @param object $order
	 *
	 * @return void
	 */
	public static function align_transaction_info( $order ) {
		$payever_payments = array_keys( get_option( WC_Payever_Helper::PAYEVER_ACTIVE_PAYMENTS ) );
		$payment_method   = WC_Payever_Helper::instance()->get_payment_method( $order );
		$customer_note    = WC_Payever_Helper::instance()->get_customer_note( $order );
		if ( in_array( $payment_method, $payever_payments ) && $customer_note ) {
			$order->set_customer_note( wpautop( $customer_note ) );
		}
	}

	/**
	 * @return WC_Payever_Order_Total
	 * @codeCoverageIgnore
	 */
	private function get_order_total_model() {
		return null === $this->order_total_model
			? $this->order_total_model = new WC_Payever_Order_Total()
			: $this->order_total_model;
	}
}
