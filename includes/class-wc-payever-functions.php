<?php

use Payever\ExternalIntegration\Core\ChannelSet;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

class Payever_Functions {

	protected static $_instance = null;
	public $global_settings;

	/**
	 * Returns instance of payever_Functions class
	 *
	 * @param none
	 *
	 * @return object
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}

	public function __construct() {
		$this->global_settings = wc_payever_global_configurations();
		if ( ! is_admin() ) :
			add_action( 'wp_enqueue_scripts', array( &$this, 'enqueue_styles' ) );
		endif;
	}

	function enqueue_styles() {
		wp_enqueue_script( 'payever_admin', PE_Fns()->pe_plugin_url() . '/assets/js/checkout.js');
		wp_register_style( 'payever_admin', PE_Fns()->pe_plugin_url() . '/assets/css/payever_frontend.css', '' );
		wp_enqueue_style( 'payever_admin' );
	}

	/**
	 * Get the plugin url.
	 *
	 * @param none
	 *
	 * @return string
	 */
	function pe_plugin_url() {
		return untrailingslashit( plugins_url( 'payever-woocommerce-gateway' ) );
	}
}

/**
 * Creates instance for the class payever_Functions
 *
 * @param none
 *
 * @return object
 */
function PE_Fns() {
	return Payever_Functions::instance();
}

PE_Fns();

if ( WOOCOMMERCE_VERSION < '2.3.0' ) {
	add_action( 'woocommerce_order_details_after_order_table', 'wc_payever_display_transaction_info' );
} elseif ( WOOCOMMERCE_VERSION < '3.0.0' )  {
	add_action( 'woocommerce_order_items_table', 'wc_payever_align_transaction_info' );
} else {
	add_action( 'woocommerce_order_details_after_order_table_items', 'wc_payever_align_transaction_info' );
}

/**
 * Calls from the hook "woocommerce_order_details_after_order_table"
 * To display the customer notes for the order in the success page
 *
 * @param object $order
 *
 * @return void
 */
function wc_payever_display_transaction_info( $order ) {
	$payever_payments = wc_payever_get_payments();
	if ( in_array( $order->get_payment_method(), $payever_payments ) && $order->get_customer_note() ) {
		echo wpautop( '<h2>' . __( 'payever transaction details', 'payever-woocommerce-gateway' ) . '</h2>' );
		echo wpautop( wptexturize( $order->get_customer_note() ) );
	}
}

/**
 * Calls from the hook "woocommerce_order_items_table"
 * To align the customer notes in the order success page
 *
 * @param object $order
 *
 * @return void
 */
function wc_payever_align_transaction_info( $order ) {
	$payever_payments = wc_payever_get_payments();
	if ( in_array( $order->get_payment_method(), $payever_payments ) && $order->get_customer_note() ) {
		$order->set_customer_note ( wpautop( $order->get_customer_note() ) );
	}
}

/**
 * Clears the sessions on each page fragments
 *
 * @param none
 *
 * @return void
 */
function wc_payever_clear_session_fragments() {
	if ( isset( WC()->session->payever_thankyou_page ) ) {
		unset( WC()->session->payever_thankyou_page );
	}
	if ( isset( WC()->session->payever_receipt_page ) ) {
		unset( WC()->session->payever_receipt_page );
	}
	if ( isset( $_SESSION['payever_email_notes'] ) ) {
		unset( $_SESSION['payever_email_notes'] );
	}
}

/**
 * Customize the admin error messages on global validation
 *
 * @param none
 *
 * @return void
 */
function wc_payever_custom_admin_redirect() {
	$get      = $_GET;
	$redirect = get_admin_url() . 'admin.php?' . http_build_query( $get );
	if ( isset( $get['wc_error'] ) ) {
		$redirect = remove_query_arg( 'wc_error' );
		echo '<script type="text/javascript">
            var url = "' . $redirect . '"
            jQuery("form").attr("action",url);
          </script>';
	}
}

/**
 * Redirects to the given url
 *
 * @param string $type
 * @param string $url
 *
 * @return array
 */
function wc_payever_redirect( $url = '' ) {
	if ( empty( $url ) ) {
		$url = WC()->cart->get_checkout_url();
	}

	return array(
		'result'   => 'success',
		'redirect' => $url
	);
}

/**
 * To display the success and failure messages from woocommerce session
 *
 * @param string $message
 * @param string $message_type
 *
 * @return void
 */
function wc_payever_display_info( $message, $message_type = 'error' ) {

	switch ( $message_type ) {
		case 'error':
			$_SESSION['errors'][] = $message;
			$_SESSION['errors']   = array_unique( $_SESSION['errors'] );
			wc_add_notice( $message, 'error' );
			break;
		case 'message':
			$_SESSION['messages'][] = $message;
			$_SESSION['messages']   = array_unique( $_SESSION['messages'] );
			wc_add_notice( $message );
			break;
		case 'info':
			$_SESSION['info'][] = $message;
			$_SESSION['info']   = array_unique( $_SESSION['info'] );
			wc_add_notice( $message );
			break;
	}
}

function wc_payever_clear_info() {
	wc_clear_notices();
	$_SESSION['errors']   = array();
	$_SESSION['messages'] = array();
	$_SESSION['info']     = array();
}

/**
 * Validates the payever global configuration
 *
 * @param array $options
 *
 * @return boolean
 */
function wc_payever_global_validation() {
	WC_Payever_Api::getInstance()->getConfiguration()->load();
	$global_configurations = wc_payever_global_configurations();
	$payever_payments = wc_payever_get_payments();

	$params = explode( "_", get_locale() );
	$params = ['_locale' => $params[0]];

	$paymentOptions = WC_Payever_Api::getInstance()->listPaymentOptionsRequest($global_configurations['slug'], ChannelSet::CHANNEL_WOOCOMMERCE, $params);
	if ( $paymentOptions->isSuccessful() ) {
		$responseResult         = $paymentOptions->getResponseEntity()->getResult();
		$preparedPaymentOptions = wc_prepare_payment_options( $responseResult );
	} else {
		return $paymentOptions->getResponseEntity()->getErrorDescription();
	}

	foreach ( $payever_payments as $payever_payment ) {
		$paymentCode = str_replace( "payever_", "", $payever_payment );
		if ( ! array_key_exists( $paymentCode, $preparedPaymentOptions ) ) {
			$preparedPaymentOptions[ $paymentCode ] = array(
				"enabled" => false
			);
		}
	}

	$optionsKeys = array(
		0 => 'title',
		1 => 'description',
		2 => 'min_order_total',
		3 => 'max_order_total',
		4 => 'variable_fee',
		5 => 'fee',
		6 => 'accept_fee'
	);

	foreach ( $payever_payments as $payever_payment ) {
		$paymentData            = get_option( 'woocommerce_' . $payever_payment . '_settings' );
		$paymentCode            = str_replace( "payever_", "", $payever_payment );
		$paymentData["enabled"] = "yes";
		update_option( 'woocommerce_' . $payever_payment . '_settings', $paymentData );
		$can_update = false;

		if ( $preparedPaymentOptions[ $paymentCode ]["enabled"] == "active" ) {
			foreach ( $optionsKeys as $key ) {
				if ( $paymentData[ $key ] !== $preparedPaymentOptions[ $paymentCode ][ $key ] ) {
					$paymentData[ $key ] = $preparedPaymentOptions[ $paymentCode ][ $key ];
					$can_update          = true;
				}
			}

			if ( $can_update ) {
				update_option( 'woocommerce_' . $payever_payment . '_settings', $paymentData );
			}

			$option_name     = 'woocommerce_' . $payever_payment . '_icon';
			$upload_dir      = wp_upload_dir();
			$payever_dirname = $upload_dir['basedir'] . '/payever';
			if ( ! file_exists( $payever_dirname ) ) {
				wp_mkdir_p( $payever_dirname );
			}

			$save_path = $payever_dirname . '/' . $paymentCode . '.png';
			$saved_url = $upload_dir['baseurl'] . '/payever/' . $paymentCode . '.png';
			$thumbnail = $preparedPaymentOptions[ $paymentCode ]['icon'];
			$error     = false;

			$fp = fopen( $save_path, 'w+' );
			$ch = curl_init( $thumbnail );
			curl_setopt( $ch, CURLOPT_HEADER, 0 );
			curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
			curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
			curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 0 );
			curl_setopt( $ch, CURLOPT_TIMEOUT, 100 );
			curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 300 );
			curl_setopt( $ch, CURLOPT_HTTP_VERSION, 1.1 );
			curl_setopt( $ch, CURLOPT_FILE, $fp );
			curl_exec( $ch );
			curl_close( $ch );
			fclose( $fp );

			if ( file_exists( $save_path ) ) {
				if ( get_option( $option_name ) ) {
					update_option( $option_name, $saved_url );
				} else {
					add_option( $option_name, $saved_url, '', 'no' );
				}
			} else {
				$thumbnail_url = PE_Fns()->pe_plugin_url() . '/assets/images/' . $paymentCode . '.png';
				if ( get_option( $option_name ) ) {
					update_option( $option_name, $thumbnail_url );
				} else {
					add_option( $option_name, $thumbnail_url, '', 'no' );
				}
				//$error = true;
			}
		} else {
			$paymentData["enabled"] = "no";
			update_option( 'woocommerce_' . $payever_payment . '_settings', $paymentData );
		}
	}

	if ( $error ) {
		//wc_payever_display_info(sprintf(__('Failed to update thumbnails for payment methods, permission denied in %s', 'payever-woocommerce-gateway'), $payever_dirname));
		$errors[] = sprintf( __( 'Failed to update thumbnails for payment methods, permission denied in %s',
			'payever-woocommerce-gateway' ), $payever_dirname );

		return $errors;
	}

	return false;
}

function wc_get_active_payments( $paymentOptions ) {

	$activePayments = array();
	foreach ( $paymentOptions as $paymentOption ) {
		$activePayments[] = $paymentOption->payment_method;
	}

	return $activePayments;
}

function wc_prepare_payment_options( $paymentOptions ) {
	$preparedPaymentOptions = array();
	$currencies             = getCurrencies();

	foreach ( $paymentOptions as $paymentOption ) {
		$payment_method = $paymentOption->getPaymentMethod();
		$preparedPaymentOptions[ $payment_method ] = array(
			'enabled'         => $paymentOption->getStatus(),
			'title'           => $paymentOption->getName(),
			'description'     => trim( wp_strip_all_tags( $paymentOption->getDescriptionOffer() ) ),
			'icon'            => $paymentOption->getThumbnail1(),
			'accept_fee'      => ( $paymentOption->getAcceptFee() ) ? 'yes' : 'no',
			'variable_fee'    => $paymentOption->getVariableFee(),
			'fee'             => $paymentOption->getFixedFee()
		);

		if ( false === strpos($payment_method, 'santander') ) {
			$preparedPaymentOptions[ $payment_method ]['min_order_total'] = ceil ( convertToCurrency( $paymentOption->getMin(), $currencies ) );
			$preparedPaymentOptions[ $payment_method ]['max_order_total'] = floor ( convertToCurrency( $paymentOption->getMax(), $currencies ) );
		} else {
			$preparedMinMaxAmount = prepareMinMaxAmount( $payment_method );
			$preparedPaymentOptions[ $payment_method ]['min_order_total'] = ceil ( $preparedMinMaxAmount['min'] );
			$preparedPaymentOptions[ $payment_method ]['max_order_total'] = floor ( $preparedMinMaxAmount['max'] );
		}
	}

	return $preparedPaymentOptions;
}

function convertToCurrency( $amount, $currencies ) {
	$baseCurrency = get_woocommerce_currency();
	return $currencies[ $baseCurrency ] * $amount;
}

function prepareMinMaxAmount( $payment_method ) {
	$payment_details = wc_payever_payment_details();
	$slug = wc_payever_global_configurations()['slug'];
	$params = ['_currency' => $payment_details['payever_' . $payment_method]['currency'][0]];

	$paymentOptions = WC_Payever_Api::getInstance()->listPaymentOptionsRequest($slug, ChannelSet::CHANNEL_WOOCOMMERCE, $params);
	foreach ( $paymentOptions->getResponseEntity()->getResult() as $paymentOption ) {
		if ( $paymentOption->getPaymentMethod() == $payment_method ) {
			return array(
				'min' => $paymentOption->getMin(),
				'max' => $paymentOption->getMax(),
			);
		}
	}
}

function getCurrencies() {
	$response   = WC_Payever_Api::getInstance()->getCurrenciesRequest();
	$ret = array();
	foreach ( $response AS $curr ) {
		$ret[ $curr->code ] = $curr->rate;
	}

	return $ret;
}

function groupByLang( $translations ) {
	$data = array();
	foreach ( $translations AS $arrayData ) {
		if ( ! empty( $arrayData->content ) ) {
			$data[ $arrayData->field ][ $arrayData->locale ] = $arrayData->content;
		}
	}

	return $data;
}

/**
 * Fetch the global configuration values from the database
 *
 * @param boolean $return_data
 *
 * @return array
 */
function wc_payever_global_configurations() {
	$configuration_data = array(
		'enabled'                     => get_option( 'payever_enabled' ) == 'yes' ? true : false,
		'environment'                 => get_option( 'payever_environment' ),
		'client_secrect'              => get_option( 'payever_client_secrect' ),
		'client_id'                   => get_option( 'payever_client_id' ),
		'slug'                        => get_option( 'payever_slug' ),
		'payever_logo_path'           => get_option( 'payever_logo_path' ),
		'display_payment_name'        => get_option( 'payever_display_payment_name' ),
		'display_payment_icon'        => get_option( 'payever_display_payment_icon' ),
		'display_payment_description' => get_option( 'payever_display_payment_description' ),
		'shipped_status'              => get_option( 'payever_shipped_status' ),
		'languages'                   => get_option( 'payever_languages' ),
		'enable_more_info_link'       => get_option( 'payever_enable_more_info_link' ),
		'redirect_to_payever'         => get_option( 'payever_redirect_to_payever' ),
		'active_overlay'              => get_option( 'payever_active_overlay' ),
		'shop_id'                     => get_option( 'payever_shop_id' ),
		'installment_slug'            => get_option( 'payever_installment_slug' ),
		'debug_log'                   => get_option( 'payever_debug_log' ),
		'log'                         => get_option( 'payever_log' )
	);

	return $configuration_data;
}

function wc_payever_status_mapping() {
	return array(
		'STATUS_IN_PROCESS' => 'on-hold',
		'STATUS_ACCEPTED'   => 'processing',
		'STATUS_PAID'       => 'processing',
		'STATUS_DECLINED'   => 'failed',
		'STATUS_CANCELLED'  => 'cancelled',
		'STATUS_FAILED'     => 'cancelled',
		'STATUS_REFUNDED'   => 'refunded',
		'STATUS_NEW'        => 'pending'
	);
}

function wc_payever_payment_titles() {
	return array(
		'paymill_directdebit'      => array(
			'en' => 'Direct Debit',
			'de' => 'Lastschrift'
		),
		'payever_sofort'           => array(
			'en' => 'Sofort Banking',
			'de' => 'Sofort'
		),
		'paymill_creditcard'       => array(
			'en' => 'Paymill Credit Card',
			'de' => 'Paymill Kreditkarte'
		),
		'santander_installment_no' => array(
			'en' => 'Santander Installment Nordics',
			'de' => 'Santander Ratenkauf Nordics'
		),
		'santander_installment_dk' => array(
			'en' => 'Santander Installment Denmark',
			'de' => 'Santander Ratenkauf Denmark'
		),
		'santander_installment_se' => array(
			'en' => 'Santander Installment Sweden',
			'de' => 'Santander Ratenkauf Sweden'
		),
		'santander_installment'    => array(
			'en' => 'Santander Installment',
			'de' => 'Santander Ratenkauf'
		),
		'santander_invoice_no'     => array(
			'en' => 'Santander Invoice Nordics',
			'de' => 'Santander Faktura'
		),
		'paypal'                   => array(
			'en' => 'PayPal',
			'de' => 'PayPal'
		),
		'santander_invoice_de'     => array(
			'en' => 'Santander DE Invoice',
			'de' => 'Rechnungskauf'
		),
		'santander_factoring_de'     => array(
			'en' => 'Santander Factoring',
			'de' => 'Santander Ratenkauf'
		),
		'stripe'                   => array(
			'en' => 'Credit Card',
			'de' => 'Kreditkarte'
		),
		'stripe_directdebit'       => array(
			'en' => 'Stripe Direct Debit',
			'de' => 'Stripe Direct Debit'
		),
		'sofort'                   => array(
			'en' => 'SOFORT Banking',
			'de' => 'Sofortüberweisung'
		),
		'payex_faktura'            => array(
			'en' => 'PayEx Invoice',
			'de' => 'PayEx Faktura'
		),
		'payex_creditcard'         => array(
			'en' => 'PayEx Credit Card',
			'de' => 'PayEx Kreditkarte'
		)
	);
}

/**
 * Forms the payever payment details
 *
 * @param none
 *
 * @return array
 */
function wc_payever_payment_details() {

	$lang = explode( "_", get_locale() );
	$lang = $lang[0];
	if ( $lang != 'en' && $lang != 'de' ) {
		$lang = 'en';
	}
	$titles = wc_payever_payment_titles();

	return array(
		'payever_paymill_directdebit'      => array(
			'payment_key'  => 'paymill_directdebit',
			'payment_name' => $titles['paymill_directdebit'][ $lang ],
			'payment_logo' => 'lastschrift_smll11.png',
			'currency'     => array( 'EUR' ),
			'countries'    => array( 'DE' ),
		),
		'payever_sofort'                   => array(
			'payment_key'  => 'sofort',
			'payment_name' => $titles['sofort'][ $lang ],
			'payment_logo' => 'Sofort_small1.png',
			'currency'     => array( 'EUR' ),
			'countries'    => array( 'BE', 'NL', 'CH', 'HU', 'DE', 'AT', 'SK', 'GB', 'IT', 'PL', 'ES' ),
		),
		'payever_paymill_creditcard'       => array(
			'payment_key'  => 'paymill_creditcard',
			'payment_name' => $titles['paymill_creditcard'][ $lang ],
			'payment_logo' => 'payever_stripe1.png',
			'currency'     => array( 'any' ),
			'countries'    => array( 'any' ),
		),
		'payever_santander_installment_no' => array(
			'payment_key'  => 'santander_installment_no',
			'payment_name' => $titles['santander_installment_no'][ $lang ],
			'payment_logo' => 'Santander2.png',
			'currency'     => array( 'NOK' ),
			'countries'    => array( 'NO' ),
		),
		'payever_santander_installment_dk' => array(
			'payment_key'  => 'santander_installment_dk',
			'payment_name' => $titles['santander_installment_dk'][ $lang ],
			'payment_logo' => 'Santander2.png',
			'currency'     => array( 'DKK' ),
			'countries'    => array( 'DK' ),
		),
		'payever_santander_installment_se' => array(
			'payment_key'  => 'santander_installment_se',
			'payment_name' => $titles['santander_installment_se'][ $lang ],
			'payment_logo' => 'Santander2.png',
			'currency'     => array( 'SEK' ),
			'countries'    => array( 'SE' ),
		),
		'payever_santander_installment'    => array(
			'payment_key'  => 'santander_installment',
			'payment_name' => $titles['santander_installment'][ $lang ],
			'payment_logo' => 'Santander2.png',
			'currency'     => array( 'EUR' ),
			'countries'    => array( 'DE' ),
		),
		'payever_santander_invoice_no'     => array(
			'payment_key'  => 'santander_invoice_no',
			'payment_name' => $titles['santander_invoice_no'][ $lang ],
			'payment_logo' => 'Santander2.png',
			'currency'     => array( 'NOK' ),
			'countries'    => array( 'NO' ),
		),
		'payever_paypal'                   => array(
			'payment_key'  => 'paypal',
			'payment_name' => $titles['paypal'][ $lang ],
			'payment_logo' => 'paypal_small1.png',
			'currency'     => array( 'any' ),
			'countries'    => array( 'any' ),
		),
		'payever_santander_invoice_de'     => array(
			'payment_key'  => 'santander_invoice_de',
			'payment_name' => $titles['santander_invoice_de'][ $lang ],
			'payment_logo' => 'rechnung1.png',
			'currency'     => array( 'EUR' ),
			'countries'    => array( 'DE' ),
		),
		'payever_santander_factoring_de'     => array(
			'payment_key'  => 'santander_factoring_de',
			'payment_name' => $titles['santander_factoring_de'][ $lang ],
			'payment_logo' => 'rechnung1.png',
			'currency'     => array( 'EUR' ),
			'countries'    => array( 'DE' ),
		),
		'payever_stripe'                   => array(
			'payment_key'  => 'stripe',
			'payment_name' => $titles['stripe'][ $lang ],
			'payment_logo' => 'payever_stripe1.png',
			'currency'     => array( 'any' ),
			'countries'    => array( 'any' ),
		),
		'payever_stripe_directdebit'       => array(
			'payment_key'  => 'stripe_directdebit',
			'payment_name' => $titles['stripe_directdebit'][ $lang ],
			'payment_logo' => 'payever_stripe1.png',
			'currency'     => array( 'any' ),
			'countries'    => array( 'any' ),
		),
		'payever_payex_faktura'            => array(
			'payment_key'  => 'payex_faktura',
			'payment_name' => $titles['payex_faktura'][ $lang ],
			'payment_logo' => 'payex_faktura.png',
			'currency'     => array( 'SEK', 'NOK' ),
			'countries'    => array( 'SE', 'NO' ),
		),
		'payever_payex_creditcard'         => array(
			'payment_key'  => 'payex_creditcard',
			'payment_name' => $titles['payex_creditcard'][ $lang ],
			'payment_logo' => 'payex_creditcard.png',
			'currency'     => array( 'any' ),
			'countries'    => array( 'any' ),
		)
	);
}

function wc_payever_set_sandbox_api_keys() {
	$sandbox_api = array(
		'payever_environment'=> 1,
		'payever_client_secrect' => '2fjpkglmyeckg008oowckco4gscc4og4s0kogskk48k8o8wgsc',
		'payever_client_id' => '2746_6abnuat5q10kswsk4ckk4ssokw4kgk8wow08sg0c8csggk4o00',
		'payever_slug' => 'payever'
	);

	foreach ($sandbox_api as $key => $value) {
		update_option( $key, $value );
	}
}

function wc_payever_install() {
}

function wc_payever_get_modes() {
	return array(
		'0' => __( 'Live', 'payever-woocommerce-gateway' ),
		'1' => __( 'Sandbox', 'payever-woocommerce-gateway' )
	);
}

/**
 * @TODO Remove from here once moved inside SDK
 *
 * @return array
 */
function wc_payever_get_payments() {
	return array(
		'payever_paymill_directdebit',
		'payever_sofort',
		'payever_paymill_creditcard',
		'payever_santander_installment',
		'payever_santander_installment_no',
		'payever_santander_installment_dk',
		'payever_santander_installment_se',
		'payever_santander_invoice_no',
		'payever_santander_invoice_de',
		'payever_santander_factoring_de',
		'payever_paypal',
		'payever_stripe',
		'payever_stripe_directdebit',
		'payever_payex_faktura',
		'payever_payex_creditcard'
	);
}

/**
 * Return methods to hide
 *
 * @TODO Remove from here once moved inside SDK
 *
 * @return array
 */
function getAllowedToHideMethods() {
    return array(
        'payever_santander_invoice_de',
		'payever_santander_factoring_de',
    );
}

/**
 * Methods we should hide if shipping and billing addresses is different
 *
 * @TODO Remove from here once moved inside SDK
 *
 * @return array
 */
function getPayeverHideOnDifferentAddressMethods()
{
    return array(
        'payever_santander_invoice_de',
        'payever_payex_faktura',
		'payever_santander_factoring_de'
    );
}

/**
 * @return bool
 */
function payeverIsCurrentAddressesDifferent()
{
    static $checkFields = array('country', 'postcode', 'state', 'city', 'address_1', 'address_2', 'first_name', 'last_name');
    static $result = null;

    if ($result === null) {
        /** @var WooCommerce $woocommerce */
        global $woocommerce;

        $checkout = $woocommerce->checkout();
        $result = false;

		foreach ($checkFields as $field) {
		    $shippingVal = $checkout->get_value('shipping_' . $field);
		    $billingVal = $checkout->get_value('billing_' . $field);
			if ($shippingVal && $billingVal && $billingVal !== $shippingVal) {
				$result = true;
				break;
			}
		}
    }

    return $result;
}

/**
 * Hide payever methods
 *
 * @param $methods
 */
function addPayeverHiddenMethod($method)
{
    $hidden_methods = getPayeverHiddenMethods();
    if (in_array($method, getAllowedToHideMethods())
        && !in_array($method, $hidden_methods)) {
        $hidden_methods[] = $method;
        WC()->session->set( 'payever_hidden_methods' , $hidden_methods );
    }
}

/**
 * Return payever hidden methods
 *
 * @return array
 */
function getPayeverHiddenMethods()
{
    return WC()->session->get( 'payever_hidden_methods' ) ? WC()->session->get( 'payever_hidden_methods' ) : array();
}

/**
 * @param $method
 * @return bool
 */
function validateHiddenMethods($method)
{
    $hidden_methods = getPayeverHiddenMethods();

    if (payeverIsCurrentAddressesDifferent()) {
        $hidden_methods = array_merge($hidden_methods, getPayeverHideOnDifferentAddressMethods());
    }

    if (in_array($method, $hidden_methods)) {
        return false;
    }
    return true;
}

