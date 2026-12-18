<?php

defined( 'ABSPATH' ) || exit;

use Payever\Sdk\Core\Lock\LockInterface;
use Payever\Sdk\Payments\Http\MessageEntity\AddressEntity;
use Payever\Sdk\Payments\Http\MessageEntity\RetrievePaymentResultEntity;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class Payever_Widget_Success_Handler {
	use Payever_WP_Wrapper_Trait;
	use Payever_Api_Wrapper_Trait;
	use Payever_Api_Payment_Service_Trait;
	use Payever_Order_Helper_Trait;
	use Payever_Helper_Trait;

	const LOCK_WAIT_SECONDS = 30;

	/**
	 * Rounding slack allowed between the amount paid and the amount expected.
	 */
	const AMOUNT_TOLERANCE_CENTS = 1;

	/**
	 * @var LockInterface
	 */
	private $locker;

	/**
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * @var Payever_Payment_Handler
	 */
	private $payment_handler;

	/**
	 * @var Payever_Widget_Cart_Snapshot|null
	 */
	private $cart_snapshot;

	public function __construct() {
		$this->locker          = $this->get_api_wrapper()->get_locker();
		$this->logger          = $this->get_api_wrapper()->get_logger();
		$this->payment_handler = new Payever_Payment_Handler();
	}

	/**
	 * Handles the payment result entity.
	 *
	 * @param RetrievePaymentResultEntity $payment
	 *
	 * @return WC_Order|null
	 */
	public function handle( RetrievePaymentResultEntity $payment ) {
		$payment_id = $payment->getId();

		$this->logger->debug( sprintf( 'Attempt to lock %s', $payment_id ) );
		$this->locker->acquireLock( $payment_id, self::LOCK_WAIT_SECONDS );

		$payment_status = $payment->getStatus();

		if ( ! ( $this->get_api_payment_service()->is_successful( $payment ) || $this->get_api_payment_service()->is_new( $payment ) ) ) {
			$this->logger->info( sprintf( 'Skip handling payever payment status %s', $payment_status ) );

			return null;
		}

		$order = $this->get_order_helper()->get_order_by_payment_id( $payment_id );
		if ( $order ) {
			$this->logger->debug(
				sprintf( 'Found order %s. Payment ID: %s', $order->get_id(), $payment_id )
			);
		}

		if ( ! $order ) {
			try {
				$order = $this->create_order( $payment );
			} catch ( \UnexpectedValueException $exception ) {
				$this->logger->critical(
					sprintf( 'Finance express order rejected for payment %s: %s', $payment_id, $exception->getMessage() )
				);
				$this->locker->releaseLock( $payment_id );

				throw $exception;
			}
			$this->logger->info( sprintf( 'Generated order %s', $order->get_id() ) );
		}

		// Update order status and data
		$this->payment_handler->update_order( $order, $payment );

		// Update captured items qty
		if ( $this->get_api_payment_service()->is_paid( $payment ) ) {
			$this->payment_handler->allocate_totals( $order );
		}

		$this->locker->releaseLock( $payment_id );
		$this->logger->debug( sprintf( 'Unlocked  %s', $payment_id ) );

		return $order;
	}

	/**
	 * Creates an order based on the payment details.
	 *
	 * @param RetrievePaymentResultEntity $payment The payment details.
	 *
	 * @return WC_Order The created order.
	 *
	 * @throws UnexpectedValueException If the payment does not match what the widget was rendered for.
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	private function create_order( RetrievePaymentResultEntity $payment ) {
		$shipping_option = $payment->getShippingOption();

		// create shipping object
		$shipping = null;
		if ( $shipping_option ) {
			$shipping = new WC_Order_Item_Shipping();
			$shipping->set_method_title( $shipping_option->getName() );
			$shipping->set_method_id( $shipping_option->getCarrier() );
			$shipping->set_total( $shipping_option->getPrice() );
		}

		$payment_fee = null;
		if ( $payment->getPaymentFee() ) {
			$payment_fee = new WC_Order_Item_Fee();
			$payment_fee->set_total( $payment->getPaymentFee() );
		}

		$extra_amount = floatval( $shipping_option ? $shipping_option->getPrice() : 0 ) +
			floatval( $payment->getPaymentFee() );

		$reference  = (string) $payment->getReference();
		$clear_cart = $this->is_cart_reference( $reference );

		// Throws before anything is written if the payment does not match the widget.
		$widget_cart = $this->resolve_widget_cart( $payment, $extra_amount );

		/** @var AddressEntity $payment_address */
		$payment_address = $payment->getAddress();
		$email           = $payment_address->getEmail();
		$customer_id = null;
		/** @var WP_User $user */
		$user            = get_user_by( 'login', $email );

		if ( $user ) {
			$customer_id = $user->ID;
		}

		$order = wc_create_order( array( 'customer_id' => $customer_id ) );

		foreach ( $widget_cart as $widget_cart_item ) {
			$order->add_product( $widget_cart_item['product'], $widget_cart_item['quantity'] );
		}

		$shipping_address = $payment->getAddress();
		if ( $payment->getShippingAddress() && $payment->getShippingAddress()->getCountry() ) {
			$shipping_address = $payment->getShippingAddress();
		}

		$order->set_address( $this->get_address( $payment_address ), 'billing' );
		$order->set_address( $this->get_address( $shipping_address ), 'shipping' );
		$order->set_currency( $payment->getCurrency() );
		$order->set_payment_method( $this->get_helper()->add_payever_prefix( $payment->getPaymentType() ) );
		$order->set_transaction_id( $payment->getId() );
		$order->add_meta_data( Payever_Gateway::PAYEVER_PAYMENT_ID, $payment->getId() );

		if ( $shipping ) {
			$order->add_item( $shipping );
		}

		if ( $payment_fee ) {
			$order->add_item( $payment_fee );
		}

		$order->calculate_totals();

		if ( $clear_cart && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return $order;
	}

	/**
	 * @param AddressEntity $address_entity
	 *
	 * @return array
	 */
	private function get_address( $address_entity ) {
		return array(
			'first_name' => $address_entity->getFirstName(),
			'last_name'  => $address_entity->getLastName(),
			'email'      => $address_entity->getEmail(),
			'phone'      => $address_entity->getPhone(),
			'address_1'  => $address_entity->getStreet(),
			'address_2'  => $address_entity->getStreetNumber(),
			'city'       => $address_entity->getCity(),
			'postcode'   => $address_entity->getZipCode(),
			'country'    => $address_entity->getCountry(),
		);
	}

	/**
	 * Returns the order lines for the payment, after checking that the amount really paid matches
	 * what the widget was rendered for. Nothing the payment reports about its own items is trusted:
	 * the widget's amount, cart and reference come from HTML the buyer can edit.
	 *
	 * @param RetrievePaymentResultEntity $payment
	 * @param float $extra_amount Shipping and payment fee, as charged by payever.
	 *
	 * @return array List of [ 'product' => WC_Product, 'quantity' => int ].
	 *
	 * @throws UnexpectedValueException If the payment does not match.
	 */
	private function resolve_widget_cart( $payment, $extra_amount ) {
		$reference = (string) $payment->getReference();

		$cart_hash = Payever_Widget_Purchase_Unit::parse_reference( $reference, Payever_Widget_Purchase_Unit::CART_REFERENCE_PREFIX );
		if ( null !== $cart_hash ) {
			$snapshot = $this->get_cart_snapshot()->get( $cart_hash );
			if ( ! $snapshot ) {
				throw new \UnexpectedValueException(
					esc_html__( 'Invalid cart hash validation', 'payever-woocommerce-gateway' )
				);
			}

			$this->assert_paid_total(
				$payment,
				floatval( $snapshot['amount'] ) + floatval( $extra_amount ),
				$snapshot['currency'],
				/* translators: 1: amount paid, 2: cart amount */
				__( 'The amount really paid (%1$s) is not equal to the cart amount (%2$s).', 'payever-woocommerce-gateway' )
			);

			return $this->build_widget_cart( $snapshot['items'] );
		}

		$product_id = Payever_Widget_Purchase_Unit::parse_reference( $reference, Payever_Widget_Purchase_Unit::PROD_REFERENCE_PREFIX );
		if ( null !== $product_id ) {
			$product = $this->get_wp_wrapper()->wc_get_product( $product_id );
			if ( ! is_a( $product, WC_Product::class ) ) {
				throw new \UnexpectedValueException(
					esc_html__( 'The product of this payment was not found.', 'payever-woocommerce-gateway' )
				);
			}

			$this->assert_paid_total(
				$payment,
				floatval( $this->get_wp_wrapper()->wc_get_price_including_tax( $product ) ) + floatval( $extra_amount ),
				$this->get_wp_wrapper()->get_woocommerce_currency(),
				/* translators: 1: amount paid, 2: product amount */
				__( 'The amount really paid (%1$s) is not equal to the product amount (%2$s).', 'payever-woocommerce-gateway' )
			);

			return array(
				array(
					'product'  => $product,
					'quantity' => 1,
				),
			);
		}

		throw new \UnexpectedValueException(
			esc_html__( 'Unknown finance express payment reference.', 'payever-woocommerce-gateway' )
		);
	}

	/**
	 * @param RetrievePaymentResultEntity $payment
	 * @param float $expected_total
	 * @param string $expected_currency
	 * @param string $message Translated message with the paid (%1$s) and expected (%2$s) amounts.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException If the currency or the total differs.
	 */
	private function assert_paid_total( $payment, $expected_total, $expected_currency, $message ) {
		if ( strtoupper( (string) $payment->getCurrency() ) !== strtoupper( (string) $expected_currency ) ) {
			throw new \UnexpectedValueException(
				esc_html(
					sprintf(
						/* translators: 1: currency paid, 2: expected currency */
						__( 'The currency really paid (%1$s) is not equal to the order currency (%2$s).', 'payever-woocommerce-gateway' ),
						$payment->getCurrency(),
						$expected_currency
					)
				)
			);
		}

		$paid_cents     = (int) round( floatval( $payment->getTotal() ) * 100 );
		$expected_cents = (int) round( floatval( $expected_total ) * 100 );
		if ( abs( $paid_cents - $expected_cents ) > self::AMOUNT_TOLERANCE_CENTS ) {
			throw new \UnexpectedValueException(
				esc_html( sprintf( $message, $payment->getTotal(), round( floatval( $expected_total ), 2 ) ) )
			);
		}
	}

	/**
	 * @param string $reference
	 *
	 * @return bool
	 */
	private function is_cart_reference( $reference ) {
		return null !== Payever_Widget_Purchase_Unit::parse_reference( $reference, Payever_Widget_Purchase_Unit::CART_REFERENCE_PREFIX );
	}

	/**
	 * @param array $items Snapshot items: [ 'product_id' => int, 'quantity' => int ].
	 *
	 * @return array
	 *
	 * @throws UnexpectedValueException If a product no longer exists.
	 */
	private function build_widget_cart( array $items ) {
		$widget_cart = array();
		foreach ( $items as $item ) {
			$product = $this->get_wp_wrapper()->wc_get_product( (int) $item['product_id'] );
			if ( ! is_a( $product, WC_Product::class ) ) {
				throw new \UnexpectedValueException(
					esc_html__( 'The product of this payment was not found.', 'payever-woocommerce-gateway' )
				);
			}

			$widget_cart[] = array(
				'product'  => $product,
				'quantity' => (int) $item['quantity'],
			);
		}

		return $widget_cart;
	}

	/**
	 * @param Payever_Widget_Cart_Snapshot $cart_snapshot
	 *
	 * @return $this
	 * @internal
	 */
	public function set_cart_snapshot( Payever_Widget_Cart_Snapshot $cart_snapshot ) {
		$this->cart_snapshot = $cart_snapshot;

		return $this;
	}

	/**
	 * @return Payever_Widget_Cart_Snapshot
	 * @codeCoverageIgnore
	 */
	private function get_cart_snapshot() {
		if ( null === $this->cart_snapshot ) {
			$this->cart_snapshot = new Payever_Widget_Cart_Snapshot();
		}

		return $this->cart_snapshot;
	}
}
