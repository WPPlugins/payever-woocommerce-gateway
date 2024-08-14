<?php

use Payever\Sdk\Core\Http\RequestEntity;
use Payever\Sdk\Core\Enum\ChannelSet;
use Payever\Sdk\Payments\Http\RequestEntity\CreatePaymentRequest;
use Payever\Sdk\Payments\Http\RequestEntity\CreatePaymentV2Request;
use Payever\Sdk\Payments\Http\RequestEntity\SubmitPaymentRequest;
use Payever\Sdk\Payments\Http\MessageEntity\CustomerAddressEntity;
use Payever\Sdk\Payments\Http\MessageEntity\ChannelEntity;
use Payever\Sdk\Payments\Http\MessageEntity\PaymentDataEntity;

defined( 'ABSPATH' ) || exit;

class WC_Payever_Payment_Service {
	use WC_Payever_WP_Wrapper_Trait;
	use WC_Payever_Api_Wrapper_Trait;
	use WC_Payever_Helper_Trait;
	use WC_Payever_Url_Helper_Trait;
	use WC_Payever_Order_Helper_Trait;

	/**
	 * @var array
	 */
	private $plugin_settings;

	/**
	 * @var array
	 */
	private $settings = array();

	/**
	 * @var bool
	 */
	private $is_redirect_method = false;

	/**
	 * @param WC_Order $order
	 *
	 * @return string
	 * @throws Exception
	 */
	public function get_payment_url( WC_Order $order ) {
		$this->plugin_settings = $this->get_helper()->get_payever_plugin_settings();
		$this->settings = $this->get_helper()
			->get_payever_payment_settings( $order->get_payment_method() );
		$this->is_redirect_method = isset( $this->settings['is_redirect_method'] ) &&
			'yes' === $this->settings['is_redirect_method'];

		return $this->create_payment_v2( $order );
	}

	/**
	 * Create payment request
	 *
	 * @param WC_Order $order
	 *
	 * @return string
	 * @throws Exception
	 */
	private function create_payment_v2( WC_Order $order ) {
		$payment_parameters = $this->build_payment_parameters( $order, new CreatePaymentV2Request() );

		$payment_data = $payment_parameters->getPaymentData() ?: new PaymentDataEntity();
		$payment_data->setForceRedirect( (bool) $this->is_redirect_method );
		$payment_parameters->setPaymentData( $payment_data );
		$payment_parameters->setLocale( $this->get_helper()->get_checkout_language() );

		$payment_response = $this->get_api_wrapper()
			->get_payments_api_client()
			->createPaymentV2Request( $payment_parameters );

		return $payment_response
			->getResponseEntity()
			->getRedirectUrl();
	}

	/**
	 * Forms the payever payment parameters
	 *
	 * @param WC_Order $order
	 * @param CreatePaymentV2Request $payment_parameters
	 *
	 * @return CreatePaymentV2Request
	 */
	private function build_payment_parameters( WC_Order $order, RequestEntity $payment_parameters ) {
		$products    = $this->get_order_helper()->get_order_products( $order );
		$order_total = $order->get_total();

		// Calculate fees
		$fees = 0.0;
		$fee_name = __( 'payever Fee', 'payever-woocommerce-gateway' );
		foreach ( $order->get_fees() as $order_item_fee ) {
			/** @var $order_item_fee WC_Order_Item_Fee */
			if ( $fee_name === $order_item_fee->get_name() ) {
				$fees += ( (float) $order_item_fee->get_total() + (float) $order_item_fee->get_total_tax() );
			}
		}

		$order_id = strval( $order->get_id() );
		if ( strlen( $order_id ) < 4 ) {
			$order_id = str_repeat( '0', 4 - strlen( $order_id ) ) . $order_id;
		}

		// set order data
		$payment_parameters
			->setAmount( $this->get_wp_wrapper()->apply_filters( 'pewc_format', $order_total - $fees ) )
			->setFee( $this->get_wp_wrapper()->apply_filters( 'pewc_format', (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() ) )
			->setOrderId( $order_id )
			->setCurrency( $order->get_currency() )
			->setPaymentMethod( $this->get_helper()->remove_payever_prefix( $this->settings['method_code'] ) )
			->setCart( wp_json_encode( $products ) );

		if ( array_key_exists( 'variant_id', $this->settings ) ) {
			$payment_parameters->setVariantId( $this->settings['variant_id'] );
		}

		$this->set_billing_address( $order, $payment_parameters );
		if ( $order->has_shipping_address() ) {
			$this->set_shipping_address( $order, $payment_parameters );
		}

		$payment_parameters
			->setSuccessUrl( $this->get_url_helper()->get_success_url( $order ) )
			->setFailureUrl( $this->get_url_helper()->get_failure_url( $order ) )
			->setCancelUrl( $this->get_url_helper()->get_cancel_url( $order ) )
			->setNoticeUrl( $this->get_url_helper()->get_notice_url( $order ) )
			->setPendingUrl( $this->get_url_helper()->get_pending_url( $order ) );

		return $payment_parameters;
	}

	/**
	 * @param WC_Order $order
	 * @param RequestEntity $payment_parameters
	 *
	 * @return $this
	 */
	private function set_shipping_address( WC_Order $order, &$payment_parameters ) {
		$shipping_address = array(
			'country'    => $order->get_shipping_country(),
			'state'      => $order->get_shipping_state(),
			'address_1'  => $order->get_shipping_address_1(),
			'address_2'  => $order->get_shipping_address_2(),
			'first_name' => $order->get_shipping_first_name(),
			'last_name'  => $order->get_shipping_last_name(),
			'city'       => $order->get_shipping_city(),
			'postcode'   => $order->get_shipping_postcode(),
		);
		$base_location    = $this->get_wp_wrapper()->wc_get_base_location();
		$country          = $base_location['country'];
		$billing_country  = $order->get_billing_country();
		if ( ! empty( $billing_country ) ) {
			$country = $billing_country;
		}

		$address_entity = new CustomerAddressEntity();
		$address_entity
			->setFirstName( $shipping_address['first_name'] )
			->setLastName( $shipping_address['last_name'] )
			->setCity( $shipping_address['city'] )
			->setZip( $shipping_address['postcode'] )
			->setStreet( trim( $shipping_address['address_1'] . ' ' . $shipping_address['address_2'] ) )
			->setCountry( $country );

		$state = $shipping_address['state'];
		if ( ! empty( $state ) ) {
			$states = WC()->countries->get_states( $country );
			$address_entity->setRegion( $states[ $state ] ?? $state );
		}

		$payment_parameters->setShippingAddress( $address_entity );

		return $this;
	}

	/**
	 * @param WC_Order $order
	 * @param RequestEntity $payment_parameters
	 *
	 * @return $this
	 */
	private function set_billing_address( WC_Order $order, &$payment_parameters ) {
		$billing_address = array(
			'country'    => $order->get_billing_country(),
			'company'    => $order->get_billing_company(),
			'email'      => $order->get_billing_email(),
			'phone'      => $order->get_billing_phone(),
			'state'      => $order->get_billing_state(),
			'address_1'  => $order->get_billing_address_1(),
			'address_2'  => $order->get_billing_address_2(),
			'first_name' => $order->get_billing_first_name(),
			'last_name'  => $order->get_billing_last_name(),
			'city'       => $order->get_billing_city(),
			'postcode'   => $order->get_billing_postcode(),
		);

		$street = trim( $billing_address['address_1'] . ' ' . $billing_address['address_2'] );
		$payment_parameters
			->setPluginVersion( WC_PAYEVER_PLUGIN_VERSION )
			->setEmail( $billing_address['email'] )
			->setPhone( $billing_address['phone'] );

		if ( $payment_parameters instanceof CreatePaymentV2Request ) {
			$billing_address_entity = new CustomerAddressEntity();
			$billing_address_entity
				->setFirstName( $billing_address['first_name'] )
				->setLastName( $billing_address['last_name'] )
				->setCity( $billing_address['city'] )
				->setZip( $billing_address['postcode'] )
				->setStreet( $street )
				->setCountry( $billing_address['country'] );

			$state = $billing_address['state'];
			if ( ! empty( $state ) ) {
				$states = WC()->countries->get_states( $billing_address['country'] );
				$billing_address_entity->setRegion( $states[ $state ] ?? $state );
			}

			$channel_entity = new ChannelEntity();
			$channel_entity
				->setName( ChannelSet::CHANNEL_WOOCOMMERCE )
				->setSource( $this->get_wp_wrapper()->get_bloginfo( 'version' ) )
				->setType( 'ecommerce' );

			$payment_data = new PaymentDataEntity();
			if ( ! empty( $billing_address['company'] ) ) {
				$payment_data->setOrganizationName( $billing_address['company'] );
			}

			$payment_parameters->setBillingAddress( $billing_address_entity );
			$payment_parameters->setChannel( $channel_entity );
			$payment_parameters->setPaymentData( $payment_data );

			return $this;
		}

		$payment_parameters
			->setFirstName( $billing_address['first_name'] )
			->setLastName( $billing_address['last_name'] )
			->setCity( $billing_address['city'] )
			->setZip( $billing_address['postcode'] )
			->setStreet( $street )
			->setCountry( $billing_address['country'] );

		return $this;
	}
}
