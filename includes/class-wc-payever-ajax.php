<?php

use Payever\ExternalIntegration\Payments\PaymentsApiClient;
use Payever\ExternalIntegration\Payments\Http\RequestEntity\PaymentItemEntity;
use Payever\ExternalIntegration\Payments\Http\RequestEntity\ShippingGoodsPaymentRequest;
use Payever\ExternalIntegration\Payments\Http\RequestEntity\ShippingDetailsEntity;

defined( 'ABSPATH' ) || exit;

/**
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class WC_Payever_Ajax {
	use WC_Payever_WP_Wrapper_Trait;

	/**
	 * @var PaymentsApiClient
	 */
	private $payments_api_client;

	/**
	 * @var WC_Payever_Order_Wrapper
	 */
	private $order_wrapper;

	/**
	 * @var WC_Payever_Order_Total
	 */
	private $order_total_model;

	/**
	 * Add actions
	 */
	public function __construct() {
		add_action( 'wp_ajax_payever_capture_item', array( $this, 'capture_item' ) );
		add_action( 'wp_ajax_payever_cancel_item', array( $this, 'cancel_item' ) );
	}

	/**
	 * Payment capture action
	 * @return void
	 */
	public function capture_item() {
		if ( empty( $_POST['items'] ) && ! empty( $_POST['amount'] ) ) {
			/**
			 * Capture by amount
			 */
			$this->capture_by_amount();
			return;
		}
		/**
		 * Capture by qty
		 */
		$this->capture_by_items();
		return;
	}

	/**
	 * Capture by amount.
	 *
	 * @return void
	 */
	protected function capture_by_amount() {
		$amount = $_POST['amount'] ? $_POST['amount'] : false;
		$orderId = $_POST['order_id'] ? $_POST['order_id'] : false;
		$comment = isset( $_POST['comment'] ) ? wc_clean( $_POST['comment'] ) : null;

		try {
			if ( ! WC_Payever_Helper::instance()->is_allow_order_capture_by_amount( $orderId ) ) {
				throw new \Exception( 'This capture method not allowed.' );
			}
			/**
			 * Validate amount
			 */
			$this->validate_captured_amount( $amount, $orderId );

			/**
			 * Register requested amount per items
			 */
			$this->partical_capture( $amount, $orderId );

			/**
			 * Configure shipping request
			 */
			$shippingGoodsEntity = new ShippingGoodsPaymentRequest();
			$this->set_shipping_information_from_post( $shippingGoodsEntity );
			$shippingGoodsEntity
				->setAmount( $amount )
				->setReason( $comment );
		} catch ( \Exception $e ) {
			wp_send_json_error(
				array(
					'error' => $e->getMessage(),
				)
			);
			return;
		}

		$payment_id = get_post_meta( $orderId, WC_Payever_Gateway::PAYEVER_PAYMENT_ID, true );
		try {
			/**
			 * get order
			 */
			$order = $this->get_order_wrapper()->get_wc_order( $orderId );

			/**
			 * Make shipping goods request by amount
			 */
			$response = $this->get_payments_api_client()->shippingGoodsPaymentRequest(
				$payment_id,
				$shippingGoodsEntity
			);

			if ( ! $response ) {
				throw new \Exception( 'Something wrong. Please try bit later.' );
			}

			if ( $shippingGoodsEntity->getShippingDetails() ) {
				$this->add_order_tracking( $order, $shippingGoodsEntity->getShippingDetails() );
			}

			/**
			 * Add success note
			 */
			$this->get_order_wrapper()->add_order_note(
				$order,
				__(
					'<p style="color: green;">Shipped ' . $this->get_wp_wrapper()->wc_price( $amount ) . ' successfully</p>',
					'payever-woocommerce-gateway'
				)
			);

			wp_send_json_success();
		} catch ( \Exception $e ) {
			wp_send_json_error(
				array(
					'error' => $e->getMessage(),
				)
			);
		}
	}

	/**
	 * @param $amount
	 * @param $orderId
	 * @return bool
	 * @throws Exception
	 */
	protected function validate_captured_amount( &$amount, $orderId ) {
		if ( $amount <= 0 ) {
			throw new Exception(
				sprintf( 'Wrong amount %s value.', $amount )
			);
		}
		$totals = $this->get_order_total_model()->get_totals( $orderId );
		if ( $amount > $totals['available_capture'] ) {
			$amount = $totals['available_capture'];
		}
		return true;
	}

	/**
	 * @param ShippingGoodsPaymentRequest $shippingRequest
	 * @return $this
	 */
	protected function set_shipping_information_from_post( $shippingRequest ) {
		$tracking_number = apply_filters(
			'pe_tracking_number',
			isset( $_POST['tracking_number'] ) ? wc_clean( $_POST['tracking_number'] ) : ''
		);

		$tracking_url = apply_filters(
			'pe_tracking_url',
			isset( $_POST['tracking_url'] ) ? wc_clean( $_POST['tracking_url'] ) : ''
		);

		$shipping_provider = apply_filters(
			'pe_shipping_provider',
			isset( $_POST['shipping_provider'] ) ? wc_clean( $_POST['shipping_provider'] ) : ''
		);

		$shipping_date = apply_filters(
			'pe_shipping_date',
			isset( $_POST['shipping_date'] ) ? wc_clean( $_POST['shipping_date'] ) : ''
		);
		if ( ! empty( $tracking_number ) || ! empty( $tracking_url ) || ! empty( $shipping_provider ) ) {
			$shipping_details = new ShippingDetailsEntity();
			$shipping_details
				->setTrackingNumber( $tracking_number )
				->setTrackingUrl( $tracking_url )
				->setShippingCarrier( $shipping_provider )
				->setShippingDate( $shipping_date )
				->setReturnCarrier( $shipping_provider )
				->setReturnTrackingNumber( $tracking_number )
				->setShippingMethod( $shipping_provider )
				->setReturnTrackingUrl( $tracking_url );

			$shippingRequest->setShippingDetails( $shipping_details );
		}
		return $this;
	}

	/**
	 * @param $items
	 * @param WC_Order $order
	 * @return array
	 * @throws Exception
	 */
	protected function get_prepared_payment_items_data( $items, $order ) {
		if ( count( $items ) === 0 ) {
			throw new Exception(
				'Amount doesn\'t match, for capture please use qty inputs inside each item.'
			);
		}
		$result = array(
			'items'        => array(),
			'captured'     => 0.0,
			'delivery_fee' => 0.0,
			'payment_fee'  => 0.0,
		);
		foreach ( $items as $item ) {
			$item_id  = $item['item_id'];
			$quantity = $item['qty'];

			/** @var WC_Order_Item $item */
			$item        = $order->get_item( $item_id );
			$order_item  = $this->get_order_total_model()->get_order_items( $order->get_id(), $item_id );

			if ( is_a( $item, 'WC_Order_Item_Shipping' ) ) {
				$result['delivery_fee'] = $order_item['unit_price'];
				continue;
			}
			if ( is_a( $item, 'WC_Order_Item_Fee' ) ) {
				$result['payment_fee'] = $order_item['unit_price'];
				continue;
			}

			// Validate qty
			if ( $quantity > $item->get_quantity() ||
				( $quantity + $order_item['captured_qty'] ) > $item->get_quantity()
			) {
				throw new Exception( 'Qty is more than left qty.' );
			}

			$product_id = $item['product_id'];
			if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$product_id = $item->get_product_id();
			}

			$result['captured'] += $order_item['unit_price'] * $quantity;
			$payment_entity = new PaymentItemEntity();
			$payment_entity->setIdentifier( (string) $product_id )
				->setName( $this->get_order_item_name( $item ) )
				->setPrice( round( $order_item['unit_price'], 2 ) )
				->setQuantity( $quantity );
			$result['items'][] = $payment_entity;
		}
		return $result;
	}

	/**
	 * Register requested amount per items
	 *
	 * @param $amount
	 * @param $order_id
	 * @return $this
	 * @throws Exception
	 */
	protected function partical_capture( &$amount, $order_id ) {
		$order_items = $this->get_order_total_model()->get_order_items( $order_id );
		$remainedForCapture = $amount;
		/**
		 * capture Payment fee first
		 */
		foreach ( $order_items as &$item ) {
			if ( array_key_exists( 'is_payment_fee', $item ) && $item['is_payment_fee'] ) {
				$this->partical_capture_per_item( $item, $remainedForCapture );
				break;
			}
		}
		/**
		 * capture other items
		 */
		foreach ( $order_items as &$item ) {
			if ( array_key_exists( 'is_payment_fee', $item ) && $item['is_payment_fee'] ) {
				continue;
			}
			$this->partical_capture_per_item( $item, $remainedForCapture );
		}
		if ( $remainedForCapture && $remainedForCapture <= 0.01 ) {
			$amount -= $remainedForCapture;
		}
		update_post_meta( $order_id, '_payever_order_items', $order_items );
		return $this;
	}

	/**
	 * @param $item
	 * @param $remainedForCapture
	 * @return $this
	 */
	protected function partical_capture_per_item( &$item, &$remainedForCapture ) {
		if ( ! $remainedForCapture ) {
			return $this;
		}
		$itemCaptured = 0;
		if ( array_key_exists( 'captured_amount', $item ) ) {
			$itemCaptured = $item['captured_amount'];
		}
		$itemQty = $item['qty'] - $item['cancelled_qty'] - $item['refunded_qty'];
		if ( ! $itemQty ) {
			return $this;
		}
		$rowTotal = $item['unit_price'] * $itemQty;
		$remainTotal = round( $rowTotal - $itemCaptured, 2 );
		if ( 0 == $remainTotal ) {
			return $this;
		}
		if ( $remainTotal >= $remainedForCapture ) {
			$item['captured_amount'] += $remainedForCapture;
			$item['captured_qty'] = floor( $item['captured_amount'] / $item['unit_price'] );
			$remainedForCapture = 0;
			return $this;
		}
		$item['captured_amount'] += $remainTotal;
		$item['captured_qty'] = $itemQty;
		$remainedForCapture -= $remainTotal;
		return $this;
	}

	/**
	 * Capture by items.
	 *
	 * @return void
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 */
	protected function capture_by_items() {
		$order_id   = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$items      = isset( $_POST['items'] ) ? (array) $_POST['items'] : array();
		$comment    = isset( $_POST['comment'] ) ? wc_clean( $_POST['comment'] ) : null;

		$payment_id = $this->get_order_wrapper()->get_payment_id( $order_id );
		$order      = $this->get_order_wrapper()->get_wc_order( $order_id );
		try {
			if ( ! WC_Payever_Helper::instance()->is_allow_order_capture_by_qty( $order_id ) ) {
				throw new \Exception( 'This capture method not allowed.' );
			}
			// Calculate amount of selected items
			$amount = $this->get_amount( $order_id, $items );

			$this->validate_captured_amount( $amount, $order_id );
			$itemsData = $this->get_prepared_payment_items_data( $items, $order );

			// Shipping goods payment request
			$shipping_goods_entity = new ShippingGoodsPaymentRequest();
			$shipping_goods_entity
				->setDeliveryFee( $itemsData['delivery_fee'] )
				->setPaymentItems( $itemsData['items'] )
				->setPaymentFee( $itemsData['payment_fee'] )
				->setReason( $comment );

			$this->set_shipping_information_from_post( $shipping_goods_entity );

			$response = $this->get_payments_api_client()->shippingGoodsPaymentRequest(
				$payment_id,
				$shipping_goods_entity
			);

			if ( ! $response ) {
				throw new \Exception( 'Something wrong. Please try bit later.' );
			}
			// Update item qty
			$order_items = $this->get_order_total_model()->get_order_items( $order_id );
			foreach ( $items as $item ) {
				$item_id  = $item['item_id'];
				$quantity = $item['qty'];

				foreach ( $order_items as $key => $order_item ) {
					if ( $item_id == $order_item['item_id'] ) {
						$order_items[ $key ]['captured_qty'] += $quantity;
					}
				}
			}
			update_post_meta( $order_id, '_payever_order_items', $order_items );

			// Save shipping information
			if ( $shipping_goods_entity->getShippingDetails() ) {
				$deliveryDetails = $shipping_goods_entity->getShippingDetails();
				$this->add_order_tracking( $order, $deliveryDetails );
			}

			$this->get_order_wrapper()->add_order_note(
				$order,
				__(
					'<p style="color: green;">Shipped ' . $this->get_wp_wrapper()->wc_price( $itemsData['captured'] + $itemsData['delivery_fee'] + $itemsData['payment_fee'] ) . ' successfully</p>', //phpcs:ignore
					'payever-woocommerce-gateway'
				)
			);

			wp_send_json_success();
		} catch ( Exception $exception ) {
			wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
	}

	/**
	 * @param WC_Order $order
	 * @param ShippingDetailsEntity $deliveryDetails
	 * @return $this
	 */
	protected function add_order_tracking( $order, $deliveryDetails ) {
		update_post_meta( $order->get_id(), '_payever_tracking_number', $deliveryDetails->getTrackingNumber() );
		update_post_meta( $order->get_id(), '_payever_tracking_url', $deliveryDetails->getTrackingUrl() );
		update_post_meta( $order->get_id(), '_payever_shipping_provider', $deliveryDetails->getShippingCarrier() );
		update_post_meta( $order->get_id(), '_payever_shipping_date', $deliveryDetails->getShippingDate() );

		// Call WooCommerce Shipment Tracking if it's installed
		if ( function_exists( 'wc_st_add_tracking_number' ) ) {
			wc_st_add_tracking_number(
				$order->get_id(),
				$deliveryDetails->getTrackingNumber(),
				$deliveryDetails->getShippingCarrier(),
				$deliveryDetails->getShippingDate(),
				$deliveryDetails->getTrackingUrl()
			);
		}

		// Call `pe_add_tracking` action
		do_action(
			'pe_add_tracking_data',
			$order,
			$deliveryDetails->getTrackingNumber(),
			$deliveryDetails->getShippingCarrier(),
			$deliveryDetails->getShippingDate(),
			$deliveryDetails->getTrackingUrl()
		);
		return $this;
	}

	/**
	 * @param $items
	 * @param $order_id
	 * @return bool
	 * @throws Exception
	 */
	protected function validate_items_before_cancel( $items, $order_id ) {
		if ( 0 === count( $items ) ) {
			throw new Exception(
				'Amount doesn\'t match, for cancel please use qty inputs inside each item.'
			);
		}

		$totals     = $this->get_order_total_model()->get_totals( $order_id );
		$amount = $this->get_amount( $order_id, $items );
		if ( $amount > $totals['available_cancel']
			|| round( $totals['cancelled'] + $amount, 2 ) > $totals['available_cancel']
		) {
			throw new Exception( 'Cancel amount is higher than order remaining amount.' );
		}
		return true;
	}

	/**
	 * Cancel action.
	 *
	 * @return void
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 */
	public function cancel_item() {
		$order_id  = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$items     = isset( $_POST['items'] ) ? (array) $_POST['items'] : array();
		$payment_id = $this->get_order_wrapper()->get_payment_id( $order_id );
		$order      = $this->get_order_wrapper()->get_wc_order( $order_id );

		try {
			$this->validate_items_before_cancel( $items, $order_id );
			$payment_items = array();
			$cancelled     = 0.0;
			$delivery_fee  = 0.0;
			foreach ( $items as $item ) {
				$item_id  = $item['item_id'];
				$quantity = $item['qty'];

				/** @var WC_Order_Item $item */
				$item        = $order->get_item( $item_id );
				$order_item  = $this->get_order_total_model()->get_order_items( $order_id, $item_id );

				if ( is_a( $item, 'WC_Order_Item_Shipping' ) ) {
					$delivery_fee = $order_item['unit_price'];
					continue;
				}

				if ( $quantity > $item->get_quantity() ||
					( $quantity + $order_item['cancelled_qty'] ) > $item->get_quantity()
				) {
					throw new Exception( 'Qty is more than left qty.' );
				}
				$product_id = $item['product_id'];
				if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
					$product_id = $item->get_product_id();
				}

				$cancelled += $order_item['unit_price'] * $quantity;
				$payment_entity = new PaymentItemEntity();
				$payment_entity->setIdentifier( (string) $product_id )
							->setName( $this->get_order_item_name( $item ) )
							->setPrice( round( $order_item['unit_price'], 2 ) )
							->setQuantity( $quantity );

				$payment_items[] = $payment_entity;
			}

			// Cancel payment request
			$response = $this->get_payments_api_client()->cancelItemsPaymentRequest(
				$payment_id,
				$payment_items,
				$delivery_fee
			);
			if ( ! $response ) {
				return;
			}
			// Update item qty
			$order_items = $this->get_order_total_model()->get_order_items( $order_id );
			foreach ( $items as $item ) {
				$item_id  = $item['item_id'];
				$quantity = $item['qty'];

				foreach ( $order_items as $key => $order_item ) {
					if ( $item_id == $order_item['item_id'] ) {
						$order_items[ $key ]['cancelled_qty'] += $quantity;
					}
				}

				update_post_meta( $order_id, '_payever_order_items', $order_items );
			}

			$this->get_order_wrapper()->add_order_note(
				$order,
				__(
					'<p style="color: green;">Cancelled ' . $this->get_wp_wrapper()->wc_price( $cancelled + $delivery_fee ) . ' successfully</p>', //phpcs:ignore
					'payever-woocommerce-gateway'
				)
			);
			wp_send_json_success();
		} catch ( Exception $exception ) {
			wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
	}

	/**
	 * Calculate amount of selected items including taxes.
	 *
	 * @param mixed $order_id
	 * @param array $items
	 *
	 * @return float|int
	 * @throws Exception
	 */
	private function get_amount( $order_id, $items ) {
		$amount = 0.0;

		foreach ( $items as $item ) {
			$item_id  = $item['item_id'];
			$quantity = $item['qty'];

			$item = $this->get_order_total_model()->get_order_items( $order_id, $item_id );
			if ( ! $item ) {
				throw new Exception( 'Unable to get order item ' . $item_id );
			}

			$amount += $item['unit_price'] * $quantity;
		}

		return $amount;
	}

	/**
	 * @param WC_Order_Item $order_item
	 *
	 * @return string
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function get_order_item_name( $order_item ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$item_name = $order_item->get_name();
		} else {
			$item_name = $order_item['name'];
		}
		return $item_name;
	}

	/**
	 * @return PaymentsApiClient
	 * @throws Exception
	 * @codeCoverageIgnore
	 */
	private function get_payments_api_client() {
		$api = new WC_Payever_API_Wrapper();

		return null === $this->payments_api_client
			? $this->payments_api_client = $api->get_payments_api_client()
			: $this->payments_api_client;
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
	 * @return WC_Payever_Order_Total
	 * @codeCoverageIgnore
	 */
	private function get_order_total_model() {
		return null === $this->order_total_model
			? $this->order_total_model = new WC_Payever_Order_Total()
			: $this->order_total_model;
	}
}
