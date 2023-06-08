<?php

if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Order_Total' ) ) {
	return;
}

class WC_Payever_Order_Total {

	use WC_Payever_Helper_Wrapper_Trait;
	use WC_Payever_WP_Wrapper_Trait;

	/** @var WC_Payever_Order_Wrapper */
	private $order_wrapper;

	/**
	 * Get Totals.
	 *
	 * @param int $order_id
	 *
	 * @return array{cancelled: float, captured: float, refunded: float, available_capture: float, available_cancel: float, available_refund: float}
	 */
	public function get_totals( $order_id ) {
		$items = $this->get_order_items( $order_id );

		$paid      = 0.0;
		$cancelled = 0.0;
		$captured  = 0.0;
		$refunded  = 0.0;
		foreach ( $items as $item ) {
			$captured_by_amount_flag = false;
			$refunded_by_amount_flag = false;
			if ( array_key_exists( 'captured_amount', $item ) && $item['captured_amount'] > 0 ) {
				$captured += $item['captured_amount'];
				$captured_by_amount_flag = true;
			}
			if ( array_key_exists( 'refunded_amount', $item ) && $item['refunded_amount'] > 0 ) {
				$refunded += $item['refunded_amount'];
				$refunded_by_amount_flag = true;
			}

			$unit_price = $item['unit_price'];
			$paid      += $unit_price * $item['qty'];
			$cancelled += $unit_price * $item['cancelled_qty'];
			if ( false === $captured_by_amount_flag ) {
				$captured  += $unit_price * $item['captured_qty'];
			}
			if ( false === $refunded_by_amount_flag ) {
				$refunded  += $unit_price * $item['refunded_qty'];
			}
		}

		return array(
			'cancelled'         => $cancelled,
			'captured'          => $captured,
			'refunded'          => $refunded,
			'available_capture' => $paid - ( $captured + $cancelled ),
			'available_cancel'  => $paid - ( $captured + $cancelled ),
			'available_refund'  => $captured - $refunded,
		);
	}

	/**
	 * Get Order Items.
	 *
	 * @param $order_id
	 * @param int $item_id
	 *
	 * @return array
	 * @throws \Exception
	 */
	public function get_order_items( $order_id, $item_id = 0 ) {
		$items = get_post_meta( $order_id, '_payever_order_items', true );
		$items = $this->convert_order_items_from_old_versions( $order_id, $items );

		// Store order items in metadata if not exists
		if ( empty( $items ) || ! is_array( $items ) ) {
			$order = $this->get_order_wrapper()->get_wc_order( $order_id );
			$items = array();

			$order_items = $order->get_items( array( 'line_item', 'fee', 'shipping' ) );
			foreach ( $order_items as $order_item ) {
				/** @var WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $order_item */
				$type = $this->get_item_type( $order_item );
				$unit_price = ( 'line_item' === $type )
					? $this->get_order_item_subtotal( $order_item )
					: $this->get_order_shipping_item_total( $order_item );

				$items[] = array(
					'order_id'        => $order_id,
					'name'            => $this->get_order_item_name( $order_item ),
					'type'            => $type,
					'item_id'         => $this->get_order_item_id( $order_item ),
					'unit_price'      => $unit_price,
					'qty'             => $this->get_item_quantity( $order_item ),
					'cancelled_qty'   => 0,
					'captured_qty'    => 0,
					'refunded_qty'    => 0,
					'captured_amount' => 0,
					'refunded_amount' => 0,
					'is_payment_fee'  => is_a( $order_item, 'WC_Order_Item_Fee' ),
				);
			}
			update_post_meta( $order_id, '_payever_order_items', $items );
		}
		if ( ! $item_id ) {
			return $items;
		}
		foreach ( $items as $item ) {
			if ( $item_id == $item['item_id'] ) {
				return $item;
			}
		}
		throw new Exception( 'Unable to find item ' . $item_id );
	}

	/**
	 * Backward compatibility
	 *
	 * @return array
	 */
	protected function convert_order_items_from_old_versions( $order_id, $items ) {
		$captures = get_post_meta( $order_id, '_payever_partial_capture', true );
		if ( empty( $items ) && ! empty( $captures ) ) {
			$order = $this->get_order_wrapper()->get_wc_order( $order_id );
			$order_items = $order->get_items( array( 'line_item', 'fee', 'shipping' ) );

			$items = array();
			foreach ( $captures as $capture ) {
				foreach ( $order_items as $order_item ) {
					/** @var WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $order_item */
					if ( $capture['item_id'] == $this->get_order_item_id( $order_item ) ) {
						$items[] = array(
							'order_id'        => $capture['order_id'],
							'name'            => $capture['name'],
							'item_id'         => $capture['item_id'],
							'unit_price'      => $capture['amount'],
							'qty'             => $order_item->get_quantity(),
							'cancelled_qty'   => 0,
							'captured_qty'    => $capture['qty'],
							'refunded_qty'    => 0,
							'captured_amount' => 0,
							'refunded_amount' => 0,
							'is_payment_fee'  => is_a( $order_item, 'WC_Order_Item_Fee' ),
						);
						break;
					}
				}
			}
			update_post_meta( $order_id, '_payever_order_items', $items );
		}
		return $items;
	}

	/**
	 * @param WC_Order_Item $order_item
	 *
	 * @return string
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function get_order_item_name( $order_item ) {
		$item_name = $order_item['name'];
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$item_name = $order_item->get_name();
		}
		return $item_name;
	}

	/**
	 * @param $order_item
	 *
	 * @return int
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function get_order_item_id( $order_item ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$item_id = $order_item->get_id();
		} else {
			$item_id = $order_item['id'];
		}

		return $item_id;
	}

	/**
	 * @param WC_Order_Item_Shipping $order_item
	 *
	 * @return float|int
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function get_order_shipping_item_total( $order_item ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$shipping_item_total = $order_item->get_total() + $order_item->get_total_tax();
		} else {
			$shipping_item_total = $order_item['total'] + $order_item['total_tax'];
		}
		return $shipping_item_total;
	}

	/**
	 * @param WC_Order_Item_Product $order_item
	 *
	 * @return float|int
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function get_order_item_subtotal( $order_item ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$qty = $order_item->get_quantity();
			$item_total = $qty > 0 ? ( ( $order_item->get_subtotal() + $order_item->get_subtotal_tax() ) / $qty ) : 0;
		} else {
			$qty = $order_item['quantity'];
			$item_total = $qty > 0 ? ( ( $order_item['subtotal'] + $order_item['subtotal_tax'] ) / $qty ) : 0;
		}

		return $item_total;
	}

	/**
	 * Get Product type.
	 *
	 * @param WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $order_item $order_item
	 *
	 * @return string
	 */
	private function get_item_type( $order_item ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			return $order_item->get_type();
		}

		return $order_item['type'];
	}

	/**
	 * Get item quantity.
	 *
	 * @param WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $order_item $order_item
	 *
	 * @return string
	 */
	private function get_item_quantity( $order_item ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			return $order_item->get_quantity();
		}

		return $order_item['quantity'];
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
