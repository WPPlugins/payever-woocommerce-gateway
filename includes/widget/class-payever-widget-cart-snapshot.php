<?php
/**
 * Server-side record of what a cart finance-express widget was rendered with.
 *
 * The widget passes its amount and cart to payever through HTML data attributes, which the
 * buyer can edit. The success/notice callbacks therefore validate the payment against this
 * snapshot, keyed by the cart hash carried in the payment reference, and never against
 * anything the payment itself reports about the cart.
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Widget_Cart_Snapshot' ) ) {
	return;
}

class Payever_Widget_Cart_Snapshot {
	use Payever_WP_Wrapper_Trait;

	const TRANSIENT_PREFIX = 'payever_fe_cart_snapshot_';

	/**
	 * How long a rendered cart widget stays payable: one day.
	 */
	const TTL = 86400;

	/**
	 * Stores the snapshot of a rendered cart widget.
	 *
	 * @param string $cart_hash
	 * @param float $amount The amount the widget asks payever to charge, shipping excluded.
	 * @param string $currency
	 * @param array $items List of [ 'product_id' => int, 'quantity' => int ].
	 *
	 * @return void
	 */
	public function save( $cart_hash, $amount, $currency, array $items ) {
		if ( ! $this->is_valid_hash( $cart_hash ) ) {
			return;
		}

		$this->get_wp_wrapper()->set_transient(
			self::TRANSIENT_PREFIX . $cart_hash,
			array(
				'amount'   => (float) $amount,
				'currency' => (string) $currency,
				'items'    => array_values( $items ),
			),
			self::TTL
		);
	}

	/**
	 * Returns the snapshot stored for the cart hash, or null if there is none or it is malformed.
	 *
	 * @param string $cart_hash
	 *
	 * @return array|null [ 'amount' => float, 'currency' => string, 'items' => array ]
	 */
	public function get( $cart_hash ) {
		if ( ! $this->is_valid_hash( $cart_hash ) ) {
			return null;
		}

		$snapshot = $this->get_wp_wrapper()->get_transient( self::TRANSIENT_PREFIX . $cart_hash );
		if ( ! is_array( $snapshot ) ||
			! isset( $snapshot['amount'], $snapshot['currency'], $snapshot['items'] ) ||
			! is_array( $snapshot['items'] ) ||
			empty( $snapshot['items'] )
		) {
			return null;
		}

		foreach ( $snapshot['items'] as $item ) {
			if ( ! $this->is_valid_item( $item ) ) {
				return null;
			}
		}

		return $snapshot;
	}

	/**
	 * @param mixed $item
	 *
	 * @return bool
	 */
	private function is_valid_item( $item ) {
		return is_array( $item ) &&
			isset( $item['product_id'], $item['quantity'] ) &&
			(int) $item['product_id'] > 0 &&
			(int) $item['quantity'] > 0;
	}

	/**
	 * @param string $cart_hash
	 *
	 * @return bool
	 */
	private function is_valid_hash( $cart_hash ) {
		return is_string( $cart_hash ) && 1 === preg_match( '/^[a-zA-Z0-9]{1,64}$/', $cart_hash );
	}
}
