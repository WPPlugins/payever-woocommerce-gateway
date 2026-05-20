<?php

use Payever\Sdk\Payments\Enum\PaymentMethod;

defined( 'ABSPATH' ) || exit;

class Payever_Terms_Helper {
	const LIVE_WIDGET_JS = 'https://checkout.payever.org/terms.public.js';
	const STAGE_WIDGET_JS = 'https://checkout.staging.devpayever.com/terms.public.js';

	const MODE_LIVE = 'production';
	const MODE_STAGE = 'stage';

	/**
	 * @param Payever_Gateway $gateway
	 *
	 * @return array|null
	 */
	public static function collect_terms_data( $gateway ) {
		if ( ! self::is_terms_widget_enabled_for_method( $gateway->id ) ) {
			return null;
		}

		if ( ! is_checkout() ) {
			return null;
		}

		return self::get_terms_params( $gateway->settings['method_code'], $gateway->settings['variant_id'] );
	}

	/**
	 * @param string $method
	 * @param array $settings
	 *
	 * @return void
	 */
	public static function render_configs( $method, $settings ) {
		echo sprintf( '<div id="terms_widget_%s"></div>', $method );

		$variant_id = ! empty( $settings['variant_id'] ) ? $settings['variant_id'] : '';
		$params = self::get_terms_params( $method, $variant_id );

		echo '<script type="application/javascript">(top || window).termsWidgetConfig = ' . wp_json_encode( $params ) . ';</script>';
	}

	/**
	 * @return void
	 */
	public static function connect_script() {
		$url = get_option( Payever_Helper::PAYEVER_ENVIRONMENT ) === '1' ? self::STAGE_WIDGET_JS : self::LIVE_WIDGET_JS;

		wp_enqueue_script(
			'pe_terms_widget_loader',
			$url,
			array(),
			null,
			true
		);

		add_filter(
			'script_loader_tag',
			function ( $tag, $handle ) {
				if ( 'pe_terms_widget_loader' !== $handle ) {
					return $tag;
				}
				return str_replace( 'src=', 'type="module" src=', $tag );
			},
			10,
			2
		);
	}

	/**
	 * Is terms widget relevant for current payment method
	 *
	 * @return bool
	 */
	public static function is_terms_widget_enabled_for_method( $payment_method ) {
		if ( false !== strpos( $payment_method, PaymentMethod::METHOD_RESURS_INSTALLMENT ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private static function get_terms_params( $method_code, $variant_id ) {
		$cart = WC()->cart;
		$customer = WC()->customer;
		$locale = Payever_Helper::instance()->get_checkout_language();
		$env = get_option( Payever_Helper::PAYEVER_ENVIRONMENT ) === '1' ? self::MODE_STAGE : self::MODE_LIVE;

		$customer_billing = $customer->get_changes()['billing'];
		$country = isset( $customer_billing['country'] ) ? $customer_billing['country'] : wc_get_base_location()['country'];

		return array(
			'environment'    => $env,
			'locale'         => $locale,
			'access_token'   => self::get_token(),
			'amount'         => $cart->get_total( '' ),
			'payment_method' => $method_code,
			'variant_id'     => $variant_id,
			'country'        => $country,
		);
	}

	/**
	 * @return string
	 */
	private static function get_token() {
		try {
			return Payever_Api::get_instance()
								->get_payments_api_client()
								->getToken()
								->getAccessToken();
		} catch ( Exception $e ) {
			return null;
		}
	}
}
