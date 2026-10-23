<?php

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Payments Blocks integration
 */
final class Payever_Payments_Blocks extends AbstractPaymentMethodType {
	use Payever_Helper_Trait;
	use Payever_Checkout_Helper_Trait;

	/**
	 * The gateway instance.
	 *
	 * @var Payever_Gateway[]
	 */
	private $gateways = array();

	/**
	 * Payment method name/id/slug.
	 *
	 * @var string
	 */
	protected $name = 'payever_gateway';

	/**
	 * Initializes the payment method type.
	 */
	public function initialize() {
		$gateways = WC()->payment_gateways->payment_gateways();

		$data = array();
		foreach ( $gateways as $gateway ) {
			if ( ! $gateway instanceof Payever_Gateway ) {
				continue;
			}
			if ( $this->get_helper()->is_payever_method( $gateway->id ) ) {
				$data[] = $gateway;
			}
		}

		$this->gateways = $data;
	}

	/**
	 * Returns if this payment method should be active. If false, the scripts will not be enqueued.
	 * @codeCoverageIgnore
	 * @return boolean
	 */
	public function is_active() {
		return true;
	}

	/**
	 * Returns an array of scripts/handles to be registered for this payment method.
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles() {
		$script_dependencies = require __DIR__ . '/../../dist/payever-payment-gateway.asset.php';

		wp_register_script(
			'payever-payment-blocks',
			PAYEVER_PLUGIN_URL . '/dist/payever-payment-gateway.js',
			$script_dependencies['dependencies'],
			$script_dependencies['version'],
			array(
				'in_footer' => true,
			)
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations(
				'payever-payment-blocks',
				'payever-woocommerce-gateway',
				PAYEVER_PLUGIN_PATH . '/languages/'
			);
		}

		// Localize the script with new data
		wp_localize_script(
			'payever-payment-blocks',
			'Payever_Payments_Blocks',
			array(
				'nonce'    => wp_create_nonce( 'payever_get_availability' ),
				'ajax_url' => admin_url( 'admin-ajax.php' ),
			)
		);

		return array( 'payever-payment-blocks' );
	}

	/**
	 * Returns an array of key=>value pairs of data made available to the payment methods script.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$data = array();
		foreach ( $this->gateways as $gateway ) {
			$data[] = array(
				'id'                        => $gateway->id,
				'title'                     => $gateway->get_title(),
				'description'               => $gateway->get_description(),
				'icon'                      => $gateway->get_icon( true ),
				'supports'                  => array_filter( $gateway->supports, array( $gateway, 'supports' ) ),
				'is_enabled'                => $this->get_checkout_helper()->is_payment_enabled(
					$gateway->id
				),
				'is_hidden'                 => $this->get_checkout_helper()->is_hidden_method(
					$gateway->settings['method_code']
				),
				'is_diff_address'           => $this->get_checkout_helper()->is_hidding_applicable_on_different_address(
					$gateway->settings['method_code'],
					$gateway->settings['variant_id']
				),
				'is_b2b'                    => $this->get_helper()->is_b2b( $gateway->id ),
				'is_company_search_enabled' => $this->get_helper()->is_company_search_enabled(),
				'b2b_widget_mode'           => $this->get_helper()->get_b2b_widget_mode(),
				'company_search_position'   => $this->get_helper()->get_b2b_widget_position(),
				'business_type'             => $gateway->settings['business_type'],
				'currencies'                => $gateway->settings['currencies'],
				'countries'                 => $gateway->settings['countries'],
				'method_code'               => $gateway->settings['method_code'],
				'variant_id'                => $gateway->settings['variant_id'],
				'max_amount'                => $gateway->max_amount,
				'min_amount'                => $gateway->min_amount,
				'terms'                     => Payever_Terms_Helper::collect_terms_data( $gateway ),
			);
		}

		return $data;
	}

	/**
	 * @return Payever_Gateway[]
	 */
	public function get_gateways() {
		return $this->gateways;
	}
}
