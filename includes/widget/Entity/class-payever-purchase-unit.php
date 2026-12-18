<?php
/**
 * The purchase unit object.
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Widget_Purchase_Unit' ) ) {
	return;
}

/**
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class Payever_Widget_Purchase_Unit {
	use Payever_WP_Wrapper_Trait;
	use Payever_Helper_Trait;

	const CART_REFERENCE_PREFIX = 'cart_';
	const PROD_REFERENCE_PREFIX = 'prod_';
	const REFERENCE_SEPARATOR   = '_';

	/**
	 * The active widgets list.
	 *
	 * @var array
	 */
	private $widgets;

	/**
	 * The widget theme.
	 *
	 * @var string
	 */
	private $widget_theme;

	/**
	 * The widget type.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * The Items.
	 *
	 * @var Payever_Widget_Cart[]
	 */
	private $cart;

	/**
	 * The shipping.
	 *
	 * @var Payever_Widget_Shipping_Option|null
	 */
	private $shipping_option;

	/**
	 * The reference.
	 *
	 * @var string
	 */
	private $reference;

	/**
	 * The amount.
	 *
	 * @var float
	 */
	private $amount;

	/**
	 * The currency.
	 *
	 * @var string
	 */
	private $currency;

	/**
	 * The cancel url.
	 *
	 * @var string
	 */
	private $cancel_url;

	/**
	 * The success url.
	 *
	 * @var string
	 */
	private $success_url;

	/**
	 * The pending url.
	 *
	 * @var string
	 */
	private $pending_url;

	/**
	 * The failure url.
	 *
	 * @var string
	 */
	private $failure_url;

	/**
	 * The notice url.
	 *
	 * @var string
	 */
	private $notice_url;
	/**
	 * @var string
	 */
	private $quote_callback_url;

	/**
	 * @param float $amount
	 * @param string $reference
	 * @param Payever_Widget_Cart[] $cart
	 * @param Payever_Widget_Shipping_Option|null $shipping_option
	 * @param string $type
	 * @param WC_Cart|null $wc_cart
	 */
	public function __construct(
		$amount,
		$reference,
		$cart = array(),
		$shipping_option = null,
		$type = 'button',
		$wc_cart = null
	) {
		$this->amount          = $amount;
		$this->currency        = $this->get_wp_wrapper()->get_woocommerce_currency();
		$this->reference       = $reference;
		$this->shipping_option = $shipping_option;
		$this->type            = $type;

		$this->cart = array_map(
			static function ( Payever_Widget_Cart $cart_item ) {
				return $cart_item->toArray();
			},
			$cart
		);

		$widget_settings = $this->get_helper()->get_payever_widget_settings();

		$this->widgets      = $widget_settings[ Payever_Helper::PAYEVER_WIDGETS ];
		$this->widget_theme = $widget_settings[ Payever_Helper::PAYEVER_WIDGET_THEME ];

		$this->success_url = $this->get_helper()->get_widget_callback_url( 'success' );
		$this->pending_url = $this->get_helper()->get_widget_callback_url( 'success' );
		$this->failure_url = $this->get_helper()->get_widget_callback_url( 'failure' );
		$this->cancel_url  = $this->get_helper()->get_widget_callback_url( 'cancel' );
		$this->notice_url  = $this->get_helper()->get_widget_callback_url( 'notice' );

		// Save cart in session get the url
		$this->quote_callback_url = $this->get_widget_callback_url( $wc_cart );
	}

	/**
	 * Builds a widget reference unique to this rendering: <prefix><id>_<timestamp><random>.
	 *
	 * @param string $prefix CART_REFERENCE_PREFIX or PROD_REFERENCE_PREFIX.
	 * @param string|int $identifier The cart hash or the product id.
	 *
	 * @return string
	 */
	public static function build_reference( $prefix, $identifier ) {
		return $prefix . $identifier . self::REFERENCE_SEPARATOR . time() . bin2hex( random_bytes( 3 ) );
	}

	/**
	 * Returns the cart hash or product id of a widget reference, or null if it does not start with the prefix.
	 * References without the unique suffix, issued by earlier plugin versions, are accepted too.
	 *
	 * @param string $reference
	 * @param string $prefix CART_REFERENCE_PREFIX or PROD_REFERENCE_PREFIX.
	 *
	 * @return string|null
	 */
	public static function parse_reference( $reference, $prefix ) {
		$reference = (string) $reference;
		if ( 0 !== strpos( $reference, $prefix ) ) {
			return null;
		}

		$parts = explode( self::REFERENCE_SEPARATOR, substr( $reference, strlen( $prefix ) ), 2 );

		return '' === $parts[0] ? null : $parts[0];
	}

	/**
	 * Returns the amount.
	 *
	 * @return float
	 */
	public function amount() {
		return $this->amount;
	}

	/**
	 * Returns the currency.
	 *
	 * @return string
	 */
	public function currency() {
		return $this->currency;
	}

	/**
	 * Returns the reference.
	 *
	 * @return string
	 */
	public function reference() {
		return $this->reference;
	}

	/**
	 * Returns the cart items.
	 *
	 * @return array
	 */
	public function cart() {
		return $this->cart;
	}

	/**
	 * Returns the widget theme.
	 *
	 * @return string
	 */
	public function widget_theme() {
		return $this->widget_theme;
	}

	/**
	 * Returns the type.
	 *
	 * @return string
	 */
	public function type() {
		return $this->type;
	}

	/**
	 * Returns the cancel_url.
	 *
	 * @return string
	 */
	public function cancel_url() {
		return $this->cancel_url;
	}

	/**
	 * Returns the success_url.
	 *
	 * @return string
	 */
	public function success_url() {
		return $this->success_url;
	}

	/**
	 * Returns the pending_url.
	 *
	 * @return string
	 */
	public function pending_url() {
		return $this->pending_url;
	}

	/**
	 * Returns the failure_url.
	 *
	 * @return string
	 */
	public function failure_url() {
		return $this->failure_url;
	}

	/**
	 * Returns the notice_url.
	 *
	 * @return string
	 */
	public function notice_url() {
		return $this->notice_url;
	}

	public function quote_callback_url() {
		return $this->quote_callback_url;
	}

	/**
	 * Returns the Quote callback url.
	 *
	 * @param WC_Cart $cart
	 * @return string
	 */
	private function get_widget_callback_url( WC_Cart $cart ) {
		delete_expired_transients();

		// Clone the cart
		if ( method_exists( $cart, '__clone' ) ) {
			$cart = clone $cart;
		}

		$cart_hash = $cart->get_cart_hash();

		// Check if phpunit is on. Refactor this class to get rid of get_wp_wrapper() in the constructor
		if ( ! defined( 'PHPUNIT_COMPOSER_INSTALL' ) ) {
			$this->get_wp_wrapper()->set_transient(
				'payever_cart_' . $cart_hash,
				$cart,
				30 * MINUTE_IN_SECONDS
			);
		}

		return add_query_arg(
			array(
				'reference' => $this->reference(),
				'hash'      => $cart_hash,
			),
			$this->get_helper()->get_widget_callback_url( 'quotecallback' )
		);
	}

	/**
	 * Prepares array of widget parameters
	 *
	 * @param array $widget
	 *
	 * @return array
	 */
	private function to_array_params( $widget ) {
		$purchase_unit = array(
			'data-widgetid'         => $widget['widget_id'],
			'data-checkoutid'       => $widget['checkout_id'],
			'data-business'         => $widget['business_id'],
			'data-type'             => $widget['type'],
			'data-theme'            => $this->widget_theme(),
			'data-reference'        => $this->reference(),
			'data-currency'         => $this->currency(),
			'data-amount'           => $this->amount(),
			'data-cancelurl'        => $this->cancel_url(),
			'data-failureurl'       => $this->failure_url(),
			'data-pendingurl'       => $this->success_url(),
			'data-successurl'       => $this->success_url(),
			'data-noticeurl'        => $this->notice_url(),
			'data-quotecallbackurl' => $this->quote_callback_url(),
		);

		if ( $this->cart() && ! empty( $this->cart() ) ) {
			$purchase_unit['data-cart'] = wp_json_encode( $this->cart() );
		}

		if ( $this->shipping_option && ! empty( $this->shipping_option ) ) {
			$purchase_unit['data-shippingoption'] = wp_json_encode( $this->shipping_option->getShippingOption() );
		}

		if ( ! empty( $widget['payment_method'] ) ) {
			$purchase_unit['data-payment'] = $widget['payment_method'];
		}

		if ( ! empty( $widget['filter_methods'] ) ) {
			$purchase_unit['data-filter'] = wp_json_encode( $widget['filter_methods'] );
		}

		return $purchase_unit;
	}

	/**
	 * Prepares html parameters for widget block
	 *
	 * @return array
	 */
	public function to_html_params( $widget, $is_product_page = null ) {
		$purchase_params = $this->to_array_params( $widget );

		if ( $is_product_page ) {
			unset( $purchase_params['data-reference'] );
			unset( $purchase_params['data-amount'] );
			unset( $purchase_params['data-cart'] );
		}

		return $purchase_params;
	}
}
