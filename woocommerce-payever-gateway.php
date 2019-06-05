<?php
/**
 * Plugin Name: payever - WooCommerce Gateway
 * Plugin URI: https://getpayever.com/
 * Description: Extends WooCommerce by Adding the payever Gateway.
 * Version: 1.10.2
 * Author: payever
 * Author URI: https://getpayever.com/
 *
 * Text Domain: payever-woocommerce-gateway
 * Domain Path: /languages/
 *
 * WC requires at least: 2.2.0
 * WC tested up to: 3.5.7
 */

// Include our Gateway Class and Register Payment Gateway with WooCommerce

add_action( 'plugins_loaded', 'wc_payever_init', 0 );

ob_start();
/**
 * Check if WooCommerce is active, and if it isn't, disable payever payments.
 */
function wc_payever_checks_woocommerce_active() {
	echo '<div id="notice" class="error"><p>';
	echo sprintf( __( 'WooCommerce plugin must be active for the plugin <b>payever Payment Gateway for WooCommerce</b>.Kindly %s install & activate it %s ',
		'payever-woocommerce-gateway' ), '<a href="http://www.woothemes.com/woocommerce/" target="_new">', '</a>' );
	echo '</p></div>';
}

function wc_payever_init() {
	// If the parent WC_Payment_Gateway class doesn't exist
	// it means WooCommerce is not installed on the site
	// so do nothing
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action( 'admin_notices', 'wc_payever_checks_woocommerce_active' );

		return;
	}

	// include all the payment files
	require_once( dirname( __FILE__ ) . '/includes/api/Payever/ExternalIntegration/Core/Engine.php' );
	\Payever\ExternalIntegration\Core\Engine::getLoader();
	require_once( dirname( __FILE__ ) . '/includes/api/class-wc-payever-configuration.php' );
	require_once( dirname( __FILE__ ) . '/includes/api/class-wc-payever-api.php' );
	require_once( dirname( __FILE__ ) . '/includes/api/class-wc-payever-api-client.php' );
	require_once( dirname( __FILE__ ) . '/includes/api/class-wc-payever-token.php' );
	require_once( dirname( __FILE__ ) . '/includes/api/class-wc-payever-tokenlist.php' );
	require_once( dirname( __FILE__ ) . '/includes/class-wc-payever-functions.php' );
	require_once( dirname( __FILE__ ) . '/includes/admin/class-wc-payever-settings.php' );

	if ( ! class_exists( 'Payever_Payment_Gateway' ) ) {
		// If we made it this far, then include our Gateway Class
		include_once( 'woocommerce-payever.php' );
	}

	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wc_payever_action_links' );
	function wc_payever_action_links( $links ) {
		$plugin_links = array(
			'<a href="' . admin_url( 'admin.php?page=wc-settings&tab=payever_settings' ) . '">' . __( 'Configuration',
				'payever-woocommerce-gateway' ) . '</a>',
		);

		// Merge our new link with the default ones
		return array_merge( $plugin_links, $links );
	}

	function paym_add_payever_gateway( $methods ) {
		$all_methods          = payment_map();
		$display_all_payments = ( get_option( 'payever_display_active_payments' ) == 'yes' ) ? false : true;
		foreach ( $all_methods as $key => $method ) {
			$current_method = new $method;
			if ( $current_method->enabled == 'yes' || $display_all_payments ) {
				$methods[] = $method;
			}
		}

		return $methods;
	}

	add_filter( 'woocommerce_payment_gateways', 'paym_add_payever_gateway' );

	function payever_thankyou_order_received_text( $text, $order ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			$payment_method = $order->get_payment_method();
		} else {
			$payment_method = get_post_meta( $order->id, '_payment_method', true );
		}

		if (strpos($payment_method, 'payever') !== false && strpos($order->get_status(), 'on-hold') !== false ) {
			return __( 'Thank you, your order has been received. You will receive an update once your request has been processed.', 'payever-woocommerce-gateway' );
		} else {
			return $text;
		}
	}

	add_filter('woocommerce_thankyou_order_received_text', 'payever_thankyou_order_received_text', 10, 2 );

	add_action( 'woocommerce_email_after_order_table', 'add_panid_to_email', 20, 4 );
	function add_panid_to_email ( $order, $sent_to_admin, $plain_text, $email = false  )
	{
		if(is_object($email)) {
			if ( $email->id == 'customer_processing_order' || $email->id == 'customer_on_hold_order'
				|| $email->id == 'customer_invoice') {
				include dirname( __FILE__ ) . '/views/email-panid-details.php';
			}
		}
	}

	function payment_map() {

		$methods['payever_paymill_directdebit']      = 'WC_Gateway_Payever_Directdebit';
		$methods['payever_sofort']                   = 'WC_Gateway_Payever_Sofortuberweis';
		$methods['payever_paymill_creditcard']       = 'WC_Gateway_Payever_Paymillkreditkarte';
		$methods['payever_santander_installment']    = 'WC_Gateway_Payever_Santanderinstallment';
		$methods['payever_santander_installment_no'] = 'WC_Gateway_Payever_Santanderinstallment_No';
		$methods['payever_santander_installment_dk'] = 'WC_Gateway_Payever_Santanderinstallment_Dk';
		$methods['payever_santander_installment_se'] = 'WC_Gateway_Payever_Santanderinstallment_Se';
		$methods['payever_santander_invoice_no']     = 'WC_Gateway_Payever_Santanderinvoice';
		$methods['payever_santander_invoice_de']     = 'WC_Gateway_Payever_Santanderinvoice_De';
		$methods['payever_santander_factoring_de']   = 'WC_Gateway_Payever_Santanderfactoring_De';
		$methods['payever_paypal']                   = 'WC_Gateway_Payever_Paypal';
		$methods['payever_stripe']                   = 'WC_Gateway_Payever_Creditcard';
		$methods['payever_stripe_directdebit']       = 'WC_Gateway_Payever_Stripe_Directdebit';
		$methods['payever_payex_faktura']            = 'WC_Gateway_Payever_Payex_Faktura';
		$methods['payever_payex_creditcard']         = 'WC_Gateway_Payever_Payex_Creditcard';

		return $methods;
	}

	foreach ( glob( dirname( __FILE__ ) . '/includes/gateways/*.php' ) as $filename ) {
		include_once $filename;
	}

	require_once( dirname( __FILE__ ) . '/classes/class.wc-pf.php' );
	new WC_Payever_Fees();

	require_once( dirname( __FILE__ ) . '/classes/class.wc-payever-order-changes.php' );
	new WC_Payever_Order_Changes();

	/* loads the payever language translation strings */
	load_plugin_textdomain( 'payever-woocommerce-gateway', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
}

function install() {
}

register_activation_hook( __FILE__, 'install' );
