<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Finance_Express_Api' ) ) {
	return;
}

use Payever\ExternalIntegration\Payments\Enum\Status;
use Payever\ExternalIntegration\Payments\Http\MessageEntity\AddressEntity;

class WC_Payever_Finance_Express_Api {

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
	 * SUCCESS URL: domain/wc-api/finance_express_success?paymentId=--PAYMENT-ID--
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 */
	function finance_express_success() {
		$payment_id = ( isset( $_GET['paymentId'] ) ) ? sanitize_text_field( $_GET['paymentId'] ) : '';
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
			$url     = get_permalink( $payment->getReference() );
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
	 * FAILURE URL: domain/wc-api/finance_express_failure?paymentId=--PAYMENT-ID--
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 */
	function finance_express_failure() {
		$payment_id = ( isset( $_GET['paymentId'] ) ) ? sanitize_text_field( $_GET['paymentId'] ) : '';
		$payment    = WC_Payever_Api::getInstance()
									->getPaymentsApiClient()
									->retrievePaymentRequest( $payment_id )
									->getResponseEntity()
									->getResult();

		$message = __( 'Payment has been refused.', 'payever-woocommerce-gateway' );
		WC_Payever_Helper::instance()->add_session_notices( $message );

		wp_redirect( get_permalink( $payment->getReference() ) );

		exit();
	}

	/**
	 * Notice callback function
	 * NOTICE URL: domain/wc-api/finance_express_notice?paymentId=--PAYMENT-ID--
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.ExitExpression)
	 */
	function finance_express_notice() {
		$payment_id = ( isset( $_GET['paymentId'] ) ) ? sanitize_text_field( $_GET['paymentId'] ) : '';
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

				$order = $this->processOrder( $payment );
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
	 *
	 * @return WC_Order|WP_Error|null
	 * @throws WC_Data_Exception
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function processOrder( $payment ) {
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

		if ( ! $this->is_successful_payment_status( $payment->getStatus() ) ) {
			throw new \BadMethodCallException( __( 'The payment hasn\'t been successful.', 'payever-woocommerce-gateway' ) );
		}

		$product = get_product( $payment->getReference() );
		if ( floatval( $product->get_price() ) !== floatval( $payment->getTotal() ) ) {
			$message = sprintf( __( 'The amount really paid (%s) is not equal to the product amount (%s).', 'payever-woocommerce-gateway' ), $payment->getTotal(), $product->get_price() );
			throw new \UnexpectedValueException( $message );
		}

		$order = $this->getOrderIfExists( $payment->getId() );

		if ( ! $order ) {
			$user = get_user_by( 'login', $paymentAddress->getEmail() );
			if ( ! $user ) {
				$default_password = wp_generate_password();
				$user_id          = wp_create_user( $paymentAddress->getEmail(), $default_password, $paymentAddress->getEmail() );
				$user             = new WP_User( $user_id );
			}

			$order = wc_create_order( array( 'customer_id' => $user->id ) );
			$order->add_product( $product, 1 );
			$order->set_address( $address, 'billing' );
			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$order->set_currency( $payment->getCurrency() );
			} else {
				$order->order_currency = $payment->getCurrency();
			}
			$order->set_payment_method( WC_Payever_Helper::instance()->add_payever_prefix( $payment->getPaymentType() ) );

			$order->calculate_totals();
		}

		$this->updateOrder( $order, $payment );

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
	 * @return WC_Payever_Order_Wrapper
	 * @codeCoverageIgnore
	 */
	private function get_order_wrapper() {
		return null === $this->order_wrapper
			? $this->order_wrapper = new WC_Payever_Order_Wrapper()
			: $this->order_wrapper;
	}
}
