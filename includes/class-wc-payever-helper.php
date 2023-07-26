<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Helper' ) ) {
	return;
}

use Payever\Sdk\Payments\Enum\PaymentMethod;
use Payever\Sdk\Payments\Enum\Status;

/**
 * WC_Payever_Helper Class.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class WC_Payever_Helper {

	use WC_Payever_WP_Wrapper_Trait;

	const PAYEVER_PREFIX = 'payever_';
	const SANTANDER_PREFIX = 'santander_';
	const SESSION_HIDDEN_METHODS_KEY = 'payever_hidden_methods';
	const DEFAULT_SHIPPED_STATUS = 'wc-completed';

	const SANDBOX_URL_CONFIG_KEY = 'payeverSandboxUrl';
	const LIVE_URL_CONFIG_KEY = 'payeverLiveUrl';
	const SANDBOX_THIRD_PARTY_PLODUCTS_URL_KEY = 'payeverSandboxThirdPartyProductsUrl';
	const LIVE_THIRD_PARTY_PLODUCTS_URL_KEY = 'payeverLiveThirdPartyProductsUrl';
	const KEY_PLUGIN_COMMAND_TIMESTAMP = 'payeverCommandTimestamp';
	const KEY_PLUGIN_VERSION = 'payeverPluginVersion';
	const KEY_API_VERSION = 'payeverApiVersion';
	const DEFAULT_API_VERSION = 2;

	const PAYEVER_ENABLED = 'payever_enabled';
	const PAYEVER_ENVIRONMENT = 'payever_environment';
	const PAYEVER_CLIENT_SECRET = 'payever_client_secrect';
	const PAYEVER_CLIENT_ID = 'payever_client_id';
	const PAYEVER_BUSINESS_ID = 'payever_slug';
	const PAYEVER_ACTIVE_FE_ON_SINGLE_PAGE = 'payever_active_widget_on_single_page';
	const PAYEVER_ACTIVE_FE_ON_CART = 'payever_active_widget_on_cart';
	const PAYEVER_FE_DEFAULT_SHIPPING_METHOD = 'payever_fe_default_shipping_method';
	const PAYEVER_WIDGET_ID = 'payever_widget_id';
	const PAYEVER_CHECKOUT_ID = 'payever_checkout_id';
	const PAYEVER_DISPLAY_TITLE = 'payever_display_payment_name';
	const PAYEVER_DISPLAY_ICON = 'payever_display_payment_icon';
	const PAYEVER_DISPLAY_DESCRIPTION = 'payever_display_payment_description';
	const PAYEVER_SHIPPED_STATUS = 'payever_shipped_status';
	const PAYEVER_LANGUAGES = 'payever_languages';
	const PAYEVER_REDIRECT_MODE = 'payever_redirect_to_payever';
	const PAYEVER_LOG_LEVEL = 'payever_log_level';
	const PAYEVER_LOG_DIAGNOSTIC = 'payever_log_diagnostic';
	const PAYEVER_APM_SECRET_SANDBOX = 'payever_apm_secret_sandbox';
	const PAYEVER_APM_SECRET_LIVE = 'payever_apm_secret_live';
	const PAYEVER_ACTIVE_PAYMENTS = 'woocommerce_payever_active_payments';
	const PAYEVER_ADDRESS_EQUALITY_METHODS = 'payever_address_equality_payments';
	const PAYEVER_SHIPPING_NOT_ALLOWED_METHODS = 'payever_shipping_not_allowed_payments';
	const PAYEVER_ISSET_LIVE = 'payever_isset_live';
	const PAYEVER_LIVE_CLIENT_SECRET = 'payever_live_client_secrect';
	const PAYEVER_LIVE_CLIENT_ID = 'payever_live_client_id';
	const PAYEVER_LIVE_BUSINESS_ID = 'payever_live_slug';
	const PAYEVER_OAUTH_TOKEN = 'payever_oauth_token';
	const PAYEVER_MIGRATION = 'payever_migration';
	const PAYEVER_LAST_MIGRATION_FAILED = 'payever_last_migration_failed';
	const PAYEVER_PRODUCTS_SYNC_ENABLED = 'payever_products_synchronization_enabled';
	const PAYEVER_PRODUCTS_SYNC_ENTITY = 'payever_products_synchronization_entity';
	const PAYEVER_PRODUCTS_SYNC_TOKEN = 'payever_products_synchronization_token';
	const PAYEVER_PRODUCTS_SYNC_MODE = 'payever_products_synchronization_mode';
	const PAYEVER_FE_CALLBACK = 'finance_express_%s';
	const PAYEVER_FE_REFERENCE_PLACEHOLDER = '?reference=--PAYMENT-ID--';

	private static $instance;

	/** @var WC_Payever_Order_Total */
	private $order_total_model;

	private function __construct() {
	}

	/**
	 *
	 * @return WC_Payever_Helper
	 * @codeCoverageIgnore
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * @throws \RuntimeException
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	public static function assert_wc_version_exists() {
		if ( ! defined( 'WOOCOMMERCE_VERSION' ) ) {
			$wcVersion = get_option( 'woocommerce_version' );
			if ( $wcVersion ) {
				define( 'WOOCOMMERCE_VERSION', $wcVersion );
			} else {
				throw new \RuntimeException( 'Unable to load woocommerce version' );
			}
		}
	}

	/**
	 * Fetch the global configuration values from the database
	 *
	 * @return array
	 */
	public function get_payever_plugin_settings() {
		return array(
			self::PAYEVER_ENABLED             => $this->get_wp_wrapper()->get_option( self::PAYEVER_ENABLED ) == 'yes' ? true : false,
			self::PAYEVER_ENVIRONMENT         => $this->get_wp_wrapper()->get_option( self::PAYEVER_ENVIRONMENT ),
			self::PAYEVER_CLIENT_SECRET       => $this->get_wp_wrapper()->get_option( self::PAYEVER_CLIENT_SECRET ),
			self::PAYEVER_CLIENT_ID           => $this->get_wp_wrapper()->get_option( self::PAYEVER_CLIENT_ID ),
			self::PAYEVER_BUSINESS_ID         => $this->get_wp_wrapper()->get_option( self::PAYEVER_BUSINESS_ID ),
			self::PAYEVER_DISPLAY_TITLE       => $this->get_wp_wrapper()->get_option( self::PAYEVER_DISPLAY_TITLE ),
			self::PAYEVER_DISPLAY_ICON        => $this->get_wp_wrapper()->get_option( self::PAYEVER_DISPLAY_ICON ),
			self::PAYEVER_DISPLAY_DESCRIPTION => $this->get_wp_wrapper()->get_option( self::PAYEVER_DISPLAY_DESCRIPTION ),
			self::PAYEVER_SHIPPED_STATUS      => $this->get_wp_wrapper()->get_option( self::PAYEVER_SHIPPED_STATUS ),
			self::PAYEVER_LANGUAGES           => $this->get_wp_wrapper()->get_option( self::PAYEVER_LANGUAGES ),
			self::PAYEVER_REDIRECT_MODE       => $this->get_wp_wrapper()->get_option( self::PAYEVER_REDIRECT_MODE ),
			self::PAYEVER_LOG_LEVEL           => $this->get_wp_wrapper()->get_option( self::PAYEVER_LOG_LEVEL ),
			self::PAYEVER_LOG_DIAGNOSTIC      => $this->get_wp_wrapper()->get_option( self::PAYEVER_LOG_DIAGNOSTIC ),
		);
	}

	/**
	 * Fetch the widget configuration values from the database
	 *
	 * @return array
	 */
	public function get_payever_widget_settings() {
		return array(
			self::PAYEVER_ACTIVE_FE_ON_SINGLE_PAGE   => $this->get_wp_wrapper()->get_option( self::PAYEVER_ACTIVE_FE_ON_SINGLE_PAGE ) == 'yes' ? true : false,
			self::PAYEVER_ACTIVE_FE_ON_CART          => $this->get_wp_wrapper()->get_option( self::PAYEVER_ACTIVE_FE_ON_CART ) == 'yes' ? true : false,
			self::PAYEVER_FE_DEFAULT_SHIPPING_METHOD => $this->get_wp_wrapper()->get_option( self::PAYEVER_FE_DEFAULT_SHIPPING_METHOD ),
			self::PAYEVER_ENVIRONMENT                => $this->get_wp_wrapper()->get_option( self::PAYEVER_ENVIRONMENT ),
			self::PAYEVER_CHECKOUT_ID                => $this->get_wp_wrapper()->get_option( self::PAYEVER_CHECKOUT_ID ),
			self::PAYEVER_WIDGET_ID                  => $this->get_wp_wrapper()->get_option( self::PAYEVER_WIDGET_ID ),
			self::PAYEVER_BUSINESS_ID                => $this->get_wp_wrapper()->get_option( self::PAYEVER_BUSINESS_ID ),
		);
	}

	/**
	 * @param $payment_option
	 *
	 * @return mixed
	 */
	public function remove_payever_prefix( $payment_option ) {
		return str_replace( self::PAYEVER_PREFIX, '', $payment_option );
	}

	/**
	 * @param $payment_option
	 *
	 * @return string
	 */
	public function add_payever_prefix( $payment_option ) {
		return self::PAYEVER_PREFIX . $payment_option;
	}

	/**
	 * Checks santanders
	 *
	 * @param $payment_method
	 *
	 * @return bool
	 */
	public function is_santander( $payment_method ) {
		if ( strpos( $payment_method, self::SANTANDER_PREFIX ) !== false ) {
			return true;
		}

		return false;
	}

	/**
	 * Checks if payment methods is ivy
	 *
	 * @param $payment_method
	 *
	 * @return bool
	 */
	public function is_ivy( $payment_method ) {
		if ( strpos( $payment_method, PaymentMethod::METHOD_IVY ) !== false ) {
			return true;
		}

		return false;
	}

	/**
	 * Checks if payment methods is openbank
	 *
	 * @param $payment_method
	 *
	 * @return bool
	 */
	public function is_openbank( $payment_method ) {
		if ( strpos( $payment_method, PaymentMethod::METHOD_OPENBANK ) !== false ) {
			return true;
		}

		return false;
	}

	/**
	 * @param $payment_method
	 *
	 * @return bool
	 */
	public function is_payever_method( $payment_method ) {
		if ( strpos( $payment_method, self::PAYEVER_PREFIX ) !== false ) {
			return true;
		}

		return false;
	}

	/**
	 * Checks if v2 api version is activated
	 *
	 * @return bool
	 */
	public function is_v2_api_version() {
		if ( $this->get_api_version() == 2 ) {
			return true;
		}

		return false;
	}

	public function validate_order_payment_method( $order ) {
		$payment_method = $this->get_payment_method( $order );

		return $this->is_payever_method( $payment_method );
	}

	/**
	 * @param WC_Order $order
	 *
	 * @return string|null
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	public function get_payment_method( $order ) {
		$payment_method = null;
		if ( is_object( $order ) ) {
			if ( $this->get_wp_wrapper()->version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$payment_method = $order->get_payment_method();
			} else {
				$payment_method = $order->payment_method;
			}
		}

		return $payment_method;
	}

	/**
	 * @param $order_id
	 *
	 * @return bool
	 */
	public function is_allow_order_capture_by_qty( $order_id ) {
		$order_items = $this->get_order_total_model()->get_order_items( $order_id );
		foreach ( $order_items as $item ) {
			if ( array_key_exists( 'captured_amount', $item ) && $item['captured_amount'] > 0 ) {
				//customer was use shipping by qty before
				return false;
			}
		}

		return true;
	}

	/**
	 * @param $order_id
	 *
	 * @return bool
	 */
	public function is_allow_order_capture_by_amount( $order_id ) {
		$totals = $this->get_order_total_model()->get_totals( $order_id );

		/**
		 * order not captured yet or not allowed capture by qty
		 */
		return 0 == $totals['captured'] || ! $this->is_allow_order_capture_by_qty( $order_id );
	}

	/**
	 * @param WC_Order $order
	 *
	 * @return string|null
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	public function get_customer_note( $order ) {
		$note = null;
		if ( is_object( $order ) ) {
			if ( $this->get_wp_wrapper()->version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
				$note = $order->get_customer_note();
			} else {
				$note = $order->customer_note;
			}
		}

		return $note;
	}

	/**
	 * Hide payever methods
	 *
	 * @param $methods
	 */
	public function add_payever_hidden_method( $method ) {
		$method         = $this->add_payever_prefix( $method );
		$hidden_methods = $this->get_payever_hidden_methods();
		if ( in_array( $method, $this->get_allowed_to_hide_methods() ) && ! in_array( $method, $hidden_methods ) ) {
			$hidden_methods[] = $method;
			WC()->session->set( self::SESSION_HIDDEN_METHODS_KEY, $hidden_methods );
		}
	}

	/**
	 * Returns payever hidden methods from session
	 *
	 * @return array
	 */
	private function get_payever_hidden_methods() {
		return WC()->session->get( self::SESSION_HIDDEN_METHODS_KEY )
			? WC()->session->get( self::SESSION_HIDDEN_METHODS_KEY )
			: array();
	}

	/**
	 * Returns methods to hide
	 * @return array
	 */
	private function get_allowed_to_hide_methods() {
		return $this->add_payever_prefix_to_payment_methods( PaymentMethod::getShouldHideOnRejectMethods() );
	}

	/**
	 * @param $method
	 *
	 * @return bool
	 */
	public function validate_hidden_methods( $method ) {
		$method         = $this->add_payever_prefix( $method );
		$hidden_methods = $this->get_payever_hidden_methods();

		if ( $this->payever_is_current_addresses_different() ) {
			$hidden_methods = array_merge( $hidden_methods, $this->get_payever_hide_on_different_address_methods() );
		}

		if ( in_array( $method, $hidden_methods ) ) {
			return false;
		}

		return true;
	}


	/**
	 * Returns api version
	 *
	 * @return int
	 */
	private function get_api_version() {
		$api_version = $this->get_wp_wrapper()->get_option( self::KEY_API_VERSION );
		if ( $api_version ) {
			return (int) $api_version;
		}

		return self::DEFAULT_API_VERSION;
	}

	/**
	 * @return bool
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	private function payever_is_current_addresses_different() {
		static $checkFields = array(
			'country',
			'postcode',
			'state',
			'city',
			'address_1',
			'address_2',
			'first_name',
			'last_name',
		);
		static $result = null;

		if ( null === $result ) {
			/** @var WooCommerce $woocommerce */
			global $woocommerce;

			$result   = false;
			$checkout = $woocommerce->checkout();

			$postedData = array();
			if ( version_compare( WOOCOMMERCE_VERSION, '3.1.0', '>=' ) ) {
				$postedData = $checkout->get_posted_data();
			} else {
				parse_str( isset( $_POST['post_data'] ) ? wc_clean( wp_unslash( $_POST['post_data'] ) ) : '', $postedData );
			}

			$isShippingEmpty = true;
			foreach ( $checkFields as $field ) {
				$shippingVal = ! empty( $postedData[ 'shipping_' . $field ] ) ? $postedData[ 'shipping_' . $field ] : $checkout->get_value( 'shipping_' . $field );
				$billingVal  = ! empty( $postedData[ 'billing_' . $field ] ) ? $postedData[ 'billing_' . $field ] : $checkout->get_value( 'billing_' . $field );

				if ( 'postcode' === $field ) {
					$shippingVal = str_replace( ' ', '', $shippingVal );
					$billingVal  = str_replace( ' ', '', $billingVal );
				}

				if ( 'country' !== $field && ! empty( $shippingVal ) ) {
					$isShippingEmpty = false;
				}

				if ( $shippingVal && $billingVal && $billingVal !== $shippingVal ) {
					$result = true;
					break;
				}
			}

			if ( $isShippingEmpty ) {
				$result = false;
			}
		}

		return $result;
	}

	/**
	 * Methods we should hide if shipping and billing addresses is different
	 * @return array
	 */
	private function get_payever_hide_on_different_address_methods() {
		$addressEqualityMethods = $this->get_wp_wrapper()->get_option( self::PAYEVER_ADDRESS_EQUALITY_METHODS )
			?: PaymentMethod::getShouldHideOnDifferentAddressMethods();

		return $this->add_payever_prefix_to_payment_methods( $addressEqualityMethods );
	}

	/**
	 * @param array $payment_methods
	 *
	 * @return array
	 */
	private function add_payever_prefix_to_payment_methods( $payment_methods ) {
		foreach ( $payment_methods as &$payment_method ) {
			$payment_method = $this->add_payever_prefix( $payment_method );
		}

		return $payment_methods;
	}

	public function clear_session_notices() {
		wc_clear_notices();
		$_SESSION['errors']   = array();
		$_SESSION['messages'] = array();
		$_SESSION['info']     = array();
	}

	/**
	 * To display the success and failure messages from woocommerce session
	 *
	 * @param string $message
	 * @param string $message_type
	 *
	 * @return void
	 */
	public function add_session_notices( $message, $message_type = 'error' ) {
		switch ( $message_type ) {
			case 'error':
				$_SESSION['errors'][] = $message;
				$_SESSION['errors']   = array_unique( wc_clean( wp_unslash( $_SESSION['errors'] ) ) );
				$this->get_wp_wrapper()->wc_add_notice( $message, 'error' );
				break;
			case 'message':
				$_SESSION['messages'][] = $message;
				$_SESSION['messages']   = array_unique( wc_clean( wp_unslash( $_SESSION['messages'] ) ) );
				$this->get_wp_wrapper()->wc_add_notice( $message );
				break;
			case 'info':
				$_SESSION['info'][] = $message;
				$_SESSION['info']   = array_unique( wc_clean( wp_unslash( $_SESSION['info'] ) ) );
				$this->get_wp_wrapper()->wc_add_notice( $message );
				break;
		}
	}

	/**
	 * Clears the sessions on each page fragments
	 *
	 * @return void
	 */
	public function clear_session_fragments() {
		if ( isset( WC()->session->payever_thankyou_page ) ) {
			unset( WC()->session->payever_thankyou_page );
		}
		if ( isset( WC()->session->payever_receipt_page ) ) {
			unset( WC()->session->payever_receipt_page );
		}
		if ( isset( $_SESSION['payever_email_notes'] ) ) {
			unset( $_SESSION['payever_email_notes'] );
		}

		if ( version_compare( WOOCOMMERCE_VERSION, '7.1.0', '>=' ) ) {
			session_write_close();
		}
	}

	/**
	 * Returns payever modes
	 *
	 * @return array
	 */
	public function get_payever_modes() {
		return array(
			'0' => __( 'Live', 'payever-woocommerce-gateway' ),
			'1' => __( 'Sandbox', 'payever-woocommerce-gateway' ),
		);
	}

	public function get_payever_status_mapping() {
		return array(
			Status::STATUS_IN_PROCESS => 'on-hold',
			Status::STATUS_ACCEPTED   => 'processing',
			Status::STATUS_PAID       => 'processing',
			Status::STATUS_DECLINED   => 'failed',
			Status::STATUS_CANCELLED  => 'cancelled',
			Status::STATUS_FAILED     => 'cancelled',
			Status::STATUS_REFUNDED   => 'refunded',
			Status::STATUS_NEW        => 'pending',
		);
	}

	/**
	 * @return bool
	 */
	public function is_products_sync_enabled() {
		return (bool) $this->get_wp_wrapper()->get_option( self::PAYEVER_PRODUCTS_SYNC_ENABLED );
	}

	/**
	 * @return string
	 */
	public function get_product_sync_token() {
		return $this->get_wp_wrapper()->get_option( self::PAYEVER_PRODUCTS_SYNC_TOKEN );
	}

	/**
	 * @return bool
	 */
	public function is_products_sync_cron_mode() {
		return (bool) ( $this->get_wp_wrapper()->get_option( self::PAYEVER_PRODUCTS_SYNC_MODE ) == 'cron' );
	}

	/**
	 * Gets product id by sku
	 *
	 * @param string $sku
	 *
	 * @return int The found product variation ID, or 0 on failure.
	 */
	public function get_product_variation_id_by_sku( $sku ) {
		global $wpdb;
		$postId = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT posts.ID
				FROM $wpdb->posts AS posts
				WHERE posts.post_type IN ( 'product', 'product_variation' )
				AND posts.post_status != 'trash'
				AND posts.post_name = %s
				LIMIT 1",
				$sku
			)
		);

		return (int) $this->get_wp_wrapper()->apply_filters( 'get_product_id_by_sku', $postId, $sku );
	}

	/**
	 * Gets the incoming request headers. Some servers are not using
	 * Apache and "getallheaders()" will not work so we may need to
	 * build our own headers.
	 */
	public function get_request_headers() {
		$headers = array();

		foreach ( $_SERVER as $name => $value ) {
			if ( 'HTTP_' === substr( $name, 0, 5 ) ) {
				$headers[ str_replace( ' ', '-', ucwords( strtolower( str_replace( '_', ' ', substr( $name, 5 ) ) ) ) ) ] = $value;
			}
		}

		return $headers;
	}

	/**
	 * @param string|int $key
	 *
	 * @return false|string
	 * @throws Exception
	 */
	public function getHash( $key ) {
		$clientConfig = WC_Payever_Api::getInstance()->getPluginsApiClient()->getConfiguration();

		return hash_hmac( 'sha256', $clientConfig->getClientId() . $key, $clientConfig->getClientSecret() );
	}

	/**
	 * @param WC_Payever_Checkout_Wrapper $checkout_wrapper
	 *
	 * @return $this
	 * @codeCoverageIgnore
	 * @internal
	 */
	public function set_checkout_wrapper( WC_Payever_Checkout_Wrapper $checkout_wrapper ) {
		$this->checkout_wrapper = $checkout_wrapper;

		return $this;
	}

	/**
	 * Returns callback url for express widget
	 *
	 * @param string $type
	 *
	 * @return string
	 */
	public function get_widget_callback_url( $type ) {
		return WC()->api_request_url( '' ) . sprintf( self::PAYEVER_FE_CALLBACK, $type );
	}

	/**
	 * Returns notice url for express widget
	 *
	 * @param string $type
	 *
	 * @return string
	 */
	public function get_widget_notice_url() {
		$notice_url = WC()->api_request_url( '' ) . sprintf( self::PAYEVER_FE_CALLBACK, 'notice' );

		return $notice_url . self::PAYEVER_FE_REFERENCE_PLACEHOLDER;
	}

	/**
	 * @return array
	 */
	public function get_available_shipping_methods() {
		$zones = WC_Shipping_Zones::get_zones();

		$shipping_methods = array_column( $zones, 'shipping_methods' );

		return reset( $shipping_methods );
	}

	/**
	 * @return array
	 */
	public function get_available_shipping_method_options() {
		$shipping_methods = $this->get_available_shipping_methods();

		$shipping_method_options = array();
		foreach ( $shipping_methods as $shipping_method ) {
			$shipping_method_options[ $shipping_method->id . ':' . $shipping_method->get_instance_id() ] = $shipping_method->get_method_title();
		}

		return $shipping_method_options;
	}


	/**
	 * @return WC_Payever_Checkout_Wrapper
	 * @codeCoverageIgnore
	 */
	protected function get_checkout_wrapper() {
		return null === $this->checkout_wrapper
			? $this->checkout_wrapper = new WC_Payever_Checkout_Wrapper()
			: $this->checkout_wrapper;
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
