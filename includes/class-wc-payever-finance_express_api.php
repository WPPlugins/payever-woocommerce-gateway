<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Finance_Express_Api' ) ) {
	return;
}

use Payever\Sdk\Payments\Enum\Status;
use Payever\Sdk\Payments\Http\MessageEntity\AddressEntity;

class WC_Payever_Finance_Express_Api {

	const CART_REFERENCE_PREFIX = 'cart_';
	const PROD_REFERENCE_PREFIX = 'prod_';

	/** @var WC_Payever_Order_Wrapper */
	private $order_wrapper;

	/**
	 * WC_Payever_Finance_Express_Api constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_api_finance_express_success', array( &$this, 'finance_express_success' ) );
		add_action( 'woocommerce_api_finance_express_cancel', array( &$this, 'finance_express_cancel' ) );
		add_action( 'woocommerce_api_finance_express_failure', array( &$this, 'finance_express_failure' ) );
		add_action( 'woocommerce_api_finance_express_notice', array( &$this, 'finance_express_notice' ) );
	}

	/**
	 * Success and pending callback function
	 * SUCCESS URL: domain/wc-api/finance_express_success?reference=--PAYMENT-ID--
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 */
	function finance_express_success() {
		$payment_id = ( isset( $_GET['reference'] ) ) ? sanitize_text_field( $_GET['reference'] ) : '';
		WC_Payever_Api::getInstance()->getLocker()->acquireLock( $payment_id, 30 );
		$payment = WC_Payever_Api::getInstance()
								->getPaymentsApiClient()
								->retrievePaymentRequest( $payment_id )
								->getResponseEntity()
								->getResult();

		try {
			$order = $this->processOrder( $payment );
			WC_Payever_Api::getInstance()->getLocker()->releaseLock( $payment_id );

			wp_redirect( $order->get_checkout_order_received_url() );
		} catch ( Exception $exception ) {
			$url     = $this->get_rejecting_url( $payment->getReference() );
			$message = sprintf( __( "Order hasn't been created: %s", 'payever-woocommerce-gateway' ), $exception->getMessage() );
			WC_Payever_Helper::instance()->add_session_notices( $message );
			WC_Payever_Api::getInstance()->getLocker()->releaseLock( $payment_id );

			wp_redirect( $url );
		}

		exit();
	}

	/**
	 * Cancel callback function
	 * CANCEL URL: domain/wc-api/finance_express_cancel
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 */
	function finance_express_cancel() {
		$message = __( 'Payment has been cancelled.', 'payever-woocommerce-gateway' );
		WC_Payever_Helper::instance()->add_session_notices( $message );

		wp_redirect( get_permalink( woocommerce_get_page_id( 'shop' ) ) );

		exit();
	}

	/**
	 * Failure callback function
	 * FAILURE URL: domain/wc-api/finance_express_failure?reference=--PAYMENT-ID--
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 */
	function finance_express_failure() {
		$payment_id = ( isset( $_GET['reference'] ) ) ? sanitize_text_field( $_GET['reference'] ) : '';
		$payment    = WC_Payever_Api::getInstance()
									->getPaymentsApiClient()
									->retrievePaymentRequest( $payment_id )
									->getResponseEntity()
									->getResult();

		$message = __( 'Payment has been refused.', 'payever-woocommerce-gateway' );
		WC_Payever_Helper::instance()->add_session_notices( $message );

		$url     = $this->get_rejecting_url( $payment->getReference() );
		wp_redirect( $url );

		exit();
	}

	/**
	 * Notice callback function
	 * NOTICE URL: domain/wc-api/finance_express_notice?reference=--PAYMENT-ID--
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	function finance_express_notice() {
		$payment_id = ( isset( $_GET['reference'] ) ) ? sanitize_text_field( $_GET['reference'] ) : '';
		WC_Payever_Api::getInstance()->getLocker()->acquireLock( $payment_id, 30 );

		try {
			$raw_data               = json_decode( file_get_contents( 'php://input' ), true );
			$notification_timestamp = strtotime( $raw_data['created_at'] );

			if ( $this->shouldUpdateNotification( $payment_id, $notification_timestamp ) ) {
				$payment = WC_Payever_Api::getInstance()
										->getPaymentsApiClient()
										->retrievePaymentRequest( $payment_id )
										->getResponseEntity()
										->getResult();

				$order = $this->processOrder( $payment, false );

				// Handle capture/refund/cancel notification
				$raw_payment = $raw_data['data']['payment'];
				if (
					( isset( $raw_payment['captured_items'] ) && count( $raw_payment['captured_items'] ) > 0 ) ||
					isset( $raw_payment['refunded_items'] ) && count( $raw_payment['refunded_items'] ) > 0 ||
					isset( $raw_payment['capture_amount'] ) && $raw_payment['capture_amount'] > 0 ||
					isset( $raw_payment['refund_amount'] ) && $raw_payment['refund_amount'] > 0 ||
					isset( $raw_payment['cancel_amount'] ) && $raw_payment['cancel_amount'] > 0
				) {
					$payment = array_merge( $raw_payment, $payment->toArray() );
					$handler = new WC_Payever_Notification_Handler();
					$handler->handle_notification( $order, $payment );
				} else {
					$this->updateOrder( $order, $payment );
				}

				update_post_meta( $this->getOrderId( $order ), 'notification_timestamp', $notification_timestamp );
				WC_Payever_Api::getInstance()->getLogger()->debug( sprintf( __( 'The order no.: %s has been successfully processed.', 'payever-woocommerce-gateway' ), $this->getOrderId( $order ) ) );

				echo json_encode(
					array(
						'result'  => 'success',
						'message' => sprintf( __( 'The order has been processed successfully.', 'payever-woocommerce-gateway' ), $this->getOrderId( $order ) ),
						'orderId' => $this->getOrderId( $order ),
					)
				);
			}
		} catch ( BadMethodCallException $badException ) {
			WC_Payever_Api::getInstance()->getLogger()->debug( sprintf( __( 'The order processing has been skipped: %s', 'payever-woocommerce-gateway' ), $badException->getMessage() ) );
			echo json_encode(
				array(
					'failed'  => 'error',
					'message' => $badException->getMessage(),
				)
			);
		} catch ( Exception $exception ) {
			header( 'HTTP/1.1 400 BAD REQUEST' );
			WC_Payever_Api::getInstance()->getLogger()->warning( sprintf( __( "The order hasn't been processed: %s", 'payever-woocommerce-gateway' ), $exception->getMessage() ) );
			echo json_encode(
				array(
					'result'  => 'error',
					'message' => $exception->getMessage(),
				)
			);
		}

		WC_Payever_Api::getInstance()->getLocker()->releaseLock( $payment_id );

		exit();
	}

	/**
	 * @param $payment_id
	 * @param $notification_timestamp
	 *
	 * @return bool
	 */
	private function shouldUpdateNotification( $payment_id, $notification_timestamp ) {
		$order = $this->getOrderIfExists( $payment_id );
		if ( $order ) {
			$last_timestamp = get_post_meta( $this->getOrderId( $order ), 'notification_timestamp', true );
			if ( $last_timestamp > $notification_timestamp ) {
				throw new \BadMethodCallException( 'Notification rejected: newer notification already processed' );
			}

			$order_status = $order->get_status();
			if ( version_compare( WOOCOMMERCE_VERSION, '2.2.0', '>=' ) ) {
				$order_status = 'wc-' . $order_status;
			}

			if ( get_option( WC_Payever_Helper::PAYEVER_SHIPPED_STATUS ) == $order_status ) {
				throw new \BadMethodCallException( 'Order has been shipped so status can not be updated' );
			}
		}

		return true;
	}

	/**
	 * @param $payment
	 * @param $update_order
	 *
	 * @return WC_Order|WP_Error|null
	 * @throws WC_Data_Exception
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function processOrder( $payment, $update_order = true ) {
		/** $paymentAddress AddressEntity */
		$paymentAddress = $payment->getAddress();
		$address        = array(
			'first_name' => $paymentAddress->getFirstName(),
			'last_name'  => $paymentAddress->getLastName(),
			'email'      => $paymentAddress->getEmail(),
			'phone'      => $paymentAddress->getPhone(),
			'address_1'  => $paymentAddress->getStreet(),
			'address_2'  => $paymentAddress->getStreetNumber(),
			'city'       => $paymentAddress->getCity(),
			'postcode'   => $paymentAddress->getZipCode(),
			'country'    => $paymentAddress->getCountry(),
		);

		/** $paymentShippingAddress AddressEntity */
		$paymentShippingAddress = $payment->getShippingAddress();
		$shippingAddress        = array(
			'first_name' => $paymentShippingAddress->getFirstName(),
			'last_name'  => $paymentShippingAddress->getLastName(),
			'email'      => $paymentShippingAddress->getEmail(),
			'phone'      => $paymentShippingAddress->getPhone(),
			'address_1'  => $paymentShippingAddress->getStreet(),
			'address_2'  => $paymentShippingAddress->getStreetNumber(),
			'city'       => $paymentShippingAddress->getCity(),
			'postcode'   => $paymentShippingAddress->getZipCode(),
			'country'    => $paymentShippingAddress->getCountry(),
		);

		if ( ! $this->is_successful_payment_status( $payment->getStatus() ) ) {
			throw new \BadMethodCallException( __( 'The payment hasn\'t been successful.', 'payever-woocommerce-gateway' ) );
		}

		$order = $this->getOrderIfExists( $payment->getId() );
		if ( ! $order ) {
			$widget_cart = array();
			$clear_cart = false;

			// create shipping object
			$shipping = new WC_Order_Item_Shipping();
			$shipping->set_method_title( $payment->getShippingOption()->getName() );
			$shipping->set_method_id( $payment->getShippingOption()->getCarrier() );
			$shipping->set_total( $payment->getShippingOption()->getPrice() );

			if ( strpos( $payment->getReference(), self::CART_REFERENCE_PREFIX ) !== false ) {
				$widget_cart = $this->build_widget_cart( $payment );
				$clear_cart = true;
			} else {
				$reference = str_replace( self::PROD_REFERENCE_PREFIX, '', $payment->getReference() );
				$product = wc_get_product( $reference );

				$product_price = ( is_a( $product, WC_Product::class ) ) ? wc_get_price_including_tax( $product ) : 0;
				$order_amount  = floatval( $product_price ) + floatval( $shipping->get_total() );

				if ( floatval( $order_amount ) !== floatval( $payment->getTotal() ) ) {
					$message = sprintf( __( 'The amount really paid (%s) is not equal to the product amount (%s).', 'payever-woocommerce-gateway' ), $payment->getTotal(), $order_amount );
					throw new \UnexpectedValueException( $message );
				}

				$widget_cart[] = array(
					'product'  => $product,
					'quantity' => 1,
				);
			}

			$user = get_user_by( 'login', $paymentAddress->getEmail() );
			if ( ! $user ) {
				$default_password = wp_generate_password();
				$user_id          = wp_create_user( $paymentAddress->getEmail(), $default_password, $paymentAddress->getEmail() );
				$user             = new WP_User( $user_id );
			}

			$order = wc_create_order( array( 'customer_id' => $user->id ) );
			foreach ( $widget_cart as $widget_cart_item ) {
				$order->add_product( $widget_cart_item['product'], $widget_cart_item['quantity'] );
			}

			$order->set_address( $address, 'billing' );
			$order->set_address( $shippingAddress, 'shipping' );
			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$order->set_currency( $payment->getCurrency() );
			} else {
				$order->order_currency = $payment->getCurrency();
			}
			$order->set_payment_method( WC_Payever_Helper::instance()->add_payever_prefix( $payment->getPaymentType() ) );

			$order->add_item( $shipping );

			$order->calculate_totals();

			if ( $clear_cart ) {
				WC()->cart->empty_cart();
			}
		}

		if ( $update_order ) {
			$this->updateOrder( $order, $payment );
		}

		return $order;
	}

	/**
	 * @param $payment_id
	 *
	 * @return WC_Order|null
	 */
	private function getOrderIfExists( $payment_id ) {
		global $wpdb;

		$results = $wpdb->get_results( $wpdb->prepare( "select post_id from $wpdb->postmeta where meta_key = 'payment_id' and meta_value = %s LIMIT 1", $payment_id ) );
		if ( count( $results ) ) {
			return $this->get_order_wrapper()->get_wc_order( $results[0]->post_id );
		}

		return null;
	}

	/**
	 * @param $order
	 * @param $payment
	 */
	private function updateOrder( $order, $payment ) {
		$status_mapping = WC_Payever_Helper::instance()->get_payever_status_mapping();
		$wcStatus       = $status_mapping[ $payment->getStatus() ];
		if ( version_compare( WOOCOMMERCE_VERSION, '2.2.0', '>=' ) ) {
			$wcStatus = 'wc-' . $wcStatus;
		}

		$order->update_status( $wcStatus, 'Finance express order', true );

		if ( WC_Payever_Helper::instance()->is_santander( $payment->getPaymentType() ) ) {
			update_post_meta( $this->getOrderId( $order ), 'Santander application number', $payment->getPaymentDetails()->getApplicationNumber() );
		}

		$this->get_order_wrapper()->set_payment_id( $this->getOrderId( $order ), $payment->getId() );

		$pan_id = $payment->getPaymentDetails()->getUsageText();
		if ( ! empty( $pan_id ) ) {
			update_post_meta( $this->getOrderId( $order ), 'pan_id', $pan_id );
		}
	}

	/**
	 * @param string $status
	 *
	 * @return bool
	 */
	private static function is_successful_payment_status( $status ) {
		return in_array(
			$status,
			array(
				Status::STATUS_IN_PROCESS,
				Status::STATUS_ACCEPTED,
				Status::STATUS_PAID,
			)
		);
	}

	/**
	 * @param $order
	 *
	 * @return mixed
	 */
	private function getOrderId( $order ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			return $order->get_id();
		}

		return $order->id;
	}

	/**
	 * @param $payment
	 *
	 * @return array
	 */
	private function build_widget_cart( $payment ) {
		$widget_cart = array();
		$payment_items = $payment->getItems();
		if ( ! empty( $payment_items && count( $payment_items ) ) ) {
			foreach ( $payment_items as $item ) {
				$product = wc_get_product( $item->getIdentifier() );
				$widget_cart[] = array(
					'product'  => $product,
					'quantity' => intval( $item->getQuantity() ),
				);
			}

			return $widget_cart;
		}

		$cart_hash = WC()->cart->get_cart_hash();
		$reference = str_replace( self::CART_REFERENCE_PREFIX, '', $payment->getReference() );
		if ( $cart_hash !== $reference ) {
			throw new \UnexpectedValueException( __( 'Invalid cart hash validation', 'payever-woocommerce-gateway' ) );
		}

		$items = WC()->cart->get_cart();
		foreach ( $items as $item ) {
			$product_id = $item['variation_id'] ? : $item['product_id'];
			$product = wc_get_product( $product_id );
			$widget_cart[] = array(
				'product'  => $product,
				'quantity' => intval( $item['quantity'] ),
			);
		}

		return $widget_cart;
	}

	/**
	 * @return WC_Payever_Order_Wrapper
	 * @codeCoverageIgnore
	 */
	private function get_order_wrapper() {
		return null === $this->order_wrapper
			? $this->order_wrapper = new WC_Payever_Order_Wrapper()
			: $this->order_wrapper;
	}

	/**
	 * Returns rejecting url
	 *
	 * @param $reference
	 *
	 * @return string|void|null
	 */
	private function get_rejecting_url( $reference ) {
		if ( strpos( $reference, self::CART_REFERENCE_PREFIX ) !== false ) {
			return esc_url( version_compare( WOOCOMMERCE_VERSION, '2.5.0', '>=' ) ? wc_get_cart_url() : WC()->cart->get_cart_url() );
		}

		$product_reference = str_replace( self::PROD_REFERENCE_PREFIX, '', $reference );
		return get_permalink( $product_reference );
	}

}
