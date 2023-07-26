<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Order_Changes' ) ) {
	return;
}

use Payever\Sdk\Payments\Http\RequestEntity\ShippingGoodsPaymentRequest;
use Payever\Sdk\Payments\Http\RequestEntity\PaymentItemEntity;
use Payever\Sdk\Payments\Http\RequestEntity\ShippingDetailsEntity;

class WC_Payever_Order_Changes {

	use WC_Payever_Helper_Wrapper_Trait;
	use WC_Payever_WP_Wrapper_Trait;
	use WC_Payever_Action_Decider_Wrapper_Trait;
	use WC_Payever_Api_Wrapper_Trait;

	/** @var WC_Payever_Order_Wrapper */
	private $order_wrapper;

	/**
	 * @param WC_Payever_WP_Wrapper|null $wp_wrapper
	 */
	public function __construct( $wp_wrapper = null ) {
		if ( null !== $wp_wrapper ) {
			$this->set_wp_wrapper( $wp_wrapper );
		}
		$this->get_wp_wrapper()->add_action(
			'woocommerce_order_status_changed',
			array(
				$this,
				'order_status_changed_transaction',
			),
			0,
			3
		);
		$this->get_wp_wrapper()->add_action(
			'woocommerce_email_after_order_table',
			array(
				$this,
				'add_panid_to_email',
			),
			20,
			4
		);
	}

	/**
	 * Order status handler
	 *
	 * @param int $order_id
	 * @param string $old_status
	 * @param string $new_status
	 *
	 * @return void
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	public function order_status_changed_transaction( $order_id, $old_status, $new_status ) {
		$type = isset( $_GET['type'] ) ? sanitize_text_field( $_GET['type'] ) : '';
		if ( 'notice' === $type ) {
			return;
		}

		try {
			$this->execute_payment_action( $new_status, $order_id );
		} catch ( Exception $exception ) {
			/**
			 * Reset tokens in case some of them caused this error
			 */
			WC_Payever_Api::getInstance()->getPaymentsApiClient()->getTokens()->clear()->save();

			WC_Admin_Meta_Boxes::add_error(
				sprintf(
					/* translators: 1: error message */                    esc_html__(
						'Unable to initiate the payment action. Error: %1$s.',
						'payever-woocommerce-gateway'
					),
					$exception->getMessage()
				)
			);
		}
	}

	/**
	 * Executing payment action
	 *
	 * @param string $status_action
	 * @param int $order_id
	 *
	 * @return bool
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	protected function execute_payment_action( $status_action, $order_id ) {
		$payment_id = $this->get_order_wrapper()->get_payment_id( $order_id );
		$order      = $this->get_order_wrapper()->get_wc_order( $order_id );

		if ( ! $this->get_helper_wrapper()->validate_order_payment_method( $order ) || empty( $payment_id ) ) {
			return false;
		}

		$shipped_status = $this->get_wp_wrapper()->get_option( WC_Payever_Helper::PAYEVER_SHIPPED_STATUS ) ?: WC_Payever_Helper::DEFAULT_SHIPPED_STATUS;
		$shipped_status = str_replace( 'wc-', '', $shipped_status );
		$api            = $this->get_api_wrapper()->get_payments_api_client();
		$actionDecider  = $this->get_action_decider_wrapper()->get_action_decider( $api );

		switch ( $status_action ) {
			case 'cancelled':
				if ( $actionDecider->isCancelAllowed( $payment_id ) ) {
					$api->cancelPaymentRequest( $payment_id );
					$this->get_order_wrapper()->add_order_note(
						$order,
						__(
							'<p style="color: green;">Transaction has been cancelled successfully</p>',
							'payever-woocommerce-gateway'
						)
					);

					return true;
				}

				break;
			case $shipped_status:
				if ( $actionDecider->isShippingAllowed( $payment_id ) ) {
					$payment_method = WC_Payever_Helper::instance()->get_payment_method( $order );
					if ( WC_Payever_Helper::instance()->is_ivy( $payment_method ) ) {
						$shipping_goods_entity = new ShippingGoodsPaymentRequest();
						$shipping_goods_entity
							->setAmount( (float) $order->get_total() );

						$api->shippingGoodsPaymentRequest( $payment_id, $shipping_goods_entity );
						$this->get_order_wrapper()->add_order_note(
							$order,
							__(
								'<p style="color: green;">Transaction has been captured successfully</p>',
								'payever-woocommerce-gateway'
							)
						);

						return true;
					}

					$shipped_items = array();
					$shipping_amount = 0.0;

					foreach ( $order->get_items( array( 'line_item', 'fee', 'shipping' ) ) as $item ) {
						if ( is_a( $item, 'WC_Order_Item_Shipping' ) ) {
							// Shipping
							/** @var WC_Order_Item_Shipping $item */
							if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
								$shipping_amount = $item->get_total() + $item->get_total_tax();
							} else {
								$shipping_amount = $item['total'] + $item['total_tax'];
							}
						} elseif ( is_a( $item, 'WC_Order_Item_Fee' ) ) {
							// Fee
							/** @var WC_Order_Item_Fee $item */
							$payment_item_entity = new PaymentItemEntity();
							if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
								$total   = abs( $item->get_total() + $item->get_total_tax() );
								$name    = $item->get_name();
								$item_id = $item->get_id();
							} else {
								$total   = abs( $item['item_meta']['_line_total'][0] + $item['item_meta']['_line_total_tax'][0] );
								$name    = $item['name'];
								$item_id = $item['id'];
							}

							$payment_item_entity
								->setName( $name )
								->setIdentifier( 'fee-' . $item_id )
								->setPrice( round( $total, 2 ) )
								->setQuantity( 1 );

							$shipped_items[] = $payment_item_entity;
						} else {
							// Product
							/** @var WC_Order_Item_Product $item */
							$payment_item_entity = new PaymentItemEntity();
							if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
								$total           = abs( $item->get_subtotal() + $item->get_subtotal_tax() );
								$quantity        = abs( $item->get_quantity() );
								$name            = $item->get_name();
								$product_id      = $item->get_product_id();
							} else {
								$total           = abs( $item['item_meta']['_line_subtotal'][0] + $item['item_meta']['_line_subtotal_tax'][0] );
								$quantity        = abs( $item['item_meta']['_qty'][0] );
								$name            = $item['name'];
								$product_id      = $item['product_id'];
							}

							$payment_item_entity
								->setName( $name )
								->setIdentifier( strval( $product_id ) )
								->setPrice( round( $total / $quantity, 2 ) )
								->setQuantity( intval( $quantity ) );

							$shipped_items[] = $payment_item_entity;
						}
					}

					$shipping_goods_entity = new ShippingGoodsPaymentRequest();
					$shipping_goods_entity
						->setDeliveryFee( (float) $shipping_amount )
						->setPaymentItems( $shipped_items );

					// Germanized Shipments for WooCommerce
					$has_shipments = false;
					if ( function_exists( 'wc_gzd_get_shipments_by_order' ) ) {
						$shipments = wc_gzd_get_shipments_by_order( $order );
						foreach ( $shipments as $shipment ) {
							if ( ! $shipment->is_shipped() ) {
								continue;
							}

							$has_shipments = true;

							break;
						}
					}

					if ( $has_shipments ) {
						// Use shipping details provided by `Germanized Shipments for WooCommerce`
						$shipments = wc_gzd_get_shipments_by_order( $order );

						foreach ( $shipments as $shipment ) {
							/** @var \Vendidero\Germanized\Shipments\Shipment $shipment */
							if ( ! $shipment->is_shipped() ) {
								continue;
							}

							$shipping_details = new ShippingDetailsEntity();
							$shipping_details
								->setShippingCarrier( $shipment->get_shipping_provider_title() )
								->setShippingDate( $shipment->get_date_sent()->date_i18n() )
								->setReturnCarrier( $shipment->get_shipping_provider_title() )
								->setShippingMethod( $shipment->get_shipping_provider_title() );

							if ( $shipment->has_tracking() ) {
								$shipping_details
									->setTrackingNumber( $shipment->get_tracking_id() )
									->setTrackingUrl( $shipment->get_tracking_url() )
									->setReturnTrackingNumber( $shipment->get_tracking_id() )
									->setReturnTrackingUrl( $shipment->get_tracking_url() );
							}

							$shipping_goods_entity->setShippingDetails( $shipping_details );

							break;
						}
					} elseif ( $order->get_shipping_method() ) {
						$shipping_details = new ShippingDetailsEntity();
						$shipping_details->setShippingMethod( $order->get_shipping_method() );
						$shipping_goods_entity->setShippingDetails( $shipping_details );
					}

					$api->shippingGoodsPaymentRequest( $payment_id, $shipping_goods_entity );
					$this->get_order_wrapper()->add_order_note(
						$order,
						__(
							'<p style="color: green;">Shipped ' . $this->get_wp_wrapper()->wc_price( $order->get_remaining_refund_amount() ) . ' successfully</p>',
							'payever-woocommerce-gateway'
						)
					);

					// @todo Save items in `_payever_partial_capture`

					return true;
				}

				break;
			case 'refunded':
				if ( $actionDecider->isRefundAllowed( $payment_id ) ) {
					$refunds         = $order->get_refunds();
					$refund          = array_shift( $refunds );

					if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
						$amount = $refund->get_amount();
					} else {
						$amount = $refund->get_refund_amount();
					}

					$refund_response = $this->get_api_wrapper()->refund_payment_request( $api, $payment_id, $amount );
					$transaction_id  = $refund_response->getResponseEntity()->getCall()->getId();

					$this->get_order_wrapper()->add_order_note(
						$order,
						__(
							'<p style="color: green;">Refunded ' . $this->get_wp_wrapper()->wc_price( $amount ) . '. Transaction ID: ' . $transaction_id . '</p>',
							'payever-woocommerce-gateway'
						)
					);

					return true;
				}

				break;
		}

		return false;
	}

	/**
	 * @param WC_Order $order
	 * @param bool $sent_to_admin
	 * @param string $plain_text
	 * @param object|bool $email
	 *
	 * @return bool
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 */
	public function add_panid_to_email( $order, $sent_to_admin, $plain_text, $email = false ) {
		$payment_method = $this->get_helper_wrapper()->get_payment_method( $order );
		if ( is_object( $email ) && $this->get_helper_wrapper()->is_payever_method( $payment_method ) ) {
			if ( 'customer_processing_order' === $email->id ||
				 'customer_on_hold_order' === $email->id || //phpcs:ignore
				 'customer_invoice' === $email->id //phpcs:ignore
			) {
				include WC_PAYEVER_PLUGIN_PATH . '/views/email-panid-details.php';
			}

			return true;
		}

		return false;
	}

	/**
	 * @param WC_Payever_Order_Wrapper $order_wrapper
	 *
	 * @return $this
	 * @codeCoverageIgnore
	 */
	public function set_order_wrapper( WC_Payever_Order_Wrapper $order_wrapper ) {
		$this->order_wrapper = $order_wrapper;

		return $this;
	}

	/**
	 * @return WC_Payever_Order_Wrapper
	 * @codeCoverageIgnore
	 */
	protected function get_order_wrapper() {
		return null === $this->order_wrapper
			? $this->order_wrapper = new WC_Payever_Order_Wrapper()
			: $this->order_wrapper;
	}
}
