<?php

use Payever\Sdk\Payments\Http\RequestEntity\CompanySearch\AddressEntity;
use Payever\Sdk\Payments\Http\RequestEntity\CompanySearch\CompanyCustomEntity;
use Payever\Sdk\Payments\Http\RequestEntity\CompanySearch\CompanyEntity;
use Payever\Sdk\Payments\Http\RequestEntity\CompanySearchRequest;
use Payever\Sdk\Payments\Http\ResponseEntity\CompanySearchResponse;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Company_Search' ) ) {
	return;
}

/**
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class Payever_Company_Search {
	use Payever_WP_Wrapper_Trait;
	use Payever_Api_Wrapper_Trait;
	use Payever_Helper_Trait;
	use Payever_Checkout_Helper_Trait;

	const SECTION_B2B = 'b2b';
	const MODE_MIXED = 'mixed';
	const MODE_POPUP = 'popup';
	const MODE_DROPDOWN = 'dropdown';

	/**
	 * @param Payever_WP_Wrapper|null $wp_wrapper
	 */
	public function __construct( $wp_wrapper = null ) {
		if ( null !== $wp_wrapper ) {
			$this->set_wp_wrapper( $wp_wrapper );
		}

		if ( ! $this->get_wp_wrapper()->apply_filters( 'payever_feature_enabled', false, 'company_search' ) ) {
			return;
		}

		// Add Settings
		add_filter(
			'woocommerce_get_settings_payever_settings',
			array( $this, 'add_settings' ),
			10,
			2
		);

		// Add Settings
		add_filter(
			'woocommerce_get_sections_payever_settings',
			array( $this, 'add_section' ),
			10
		);

		add_action(
			'payever_synchronize_payment_options',
			array( $this, 'sync_b2b_options' )
		);

		$this->get_wp_wrapper()->add_action(
			'wp_enqueue_scripts',
			array( $this, 'enqueue_stylesheets' ),
			10,
			1
		);

		$this->get_wp_wrapper()->add_action(
			'wp_enqueue_scripts',
			array( $this, 'enqueue_js' ),
			10,
			1
		);
		$this->get_wp_wrapper()->add_action(
			'woocommerce_checkout_before_customer_details',
			array( $this, 'add_externalid_field' )
		);

		$this->get_wp_wrapper()->add_filter(
			'woocommerce_checkout_get_value',
			array( $this, 'checkout_get_value' ),
			10,
			2
		);

		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_company_search', array( $this, 'company_search' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_nopriv_payever_company_search', array( $this, 'company_search' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_company_retrieve', array( $this, 'company_retrieve' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_nopriv_payever_company_retrieve', array( $this, 'company_retrieve' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_save_external_data', array( $this, 'save_external_data' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_nopriv_payever_save_external_data', array( $this, 'save_external_data' ) );
	}

	public function add_section( $sections ) {
		$sections[ self::SECTION_B2B ] = __( 'B2B Settings', 'payever-woocommerce-gateway' );

		return $sections;
	}

	/**
	 * Add Settings.
	 *
	 * @param array $settings
	 * @param string $section
	 *
	 * @return array
	 */
	public function add_settings( $settings, $section ) {
		if ( self::SECTION_B2B === $section ) {
			$settings[] = array(
				'title' => __( 'B2B Settings', 'payever-woocommerce-gateway' ),
				'id'    => 'payever_b2b_settings',
				'type'  => 'title',
			);

			$settings[] = array(
				'title' => '',
				'id'    => 'payever_embedded_support',
				'type'  => 'payever_embedded_support',
			);

			$settings[] = array(
				'title'   => __( 'Company Search Enabled', 'payever-woocommerce-gateway' ),
				'id'      => Payever_Admin_Settings::PAYEVER_OPTION_PREFIX . '_enable_company_search',
				'type'    => 'select',
				'options' => array(
					0 => 'No',
					1 => 'Yes',
				),
				'default' => 0,
			);

			$settings[] = array(
				'title'   => __( 'Company Search Mode', 'payever-woocommerce-gateway' ),
				'id'      => Payever_Admin_Settings::PAYEVER_OPTION_PREFIX . '_company_search_mode',
				'type'    => 'select',
				'options' => array(
					'dropdown' => __( 'Dropdown', 'payever-woocommerce-gateway' ),
					'popup'    => __( 'Popup', 'payever-woocommerce-gateway' ),
					'mixed'    => __( 'Mixed', 'payever-woocommerce-gateway' ),
				),
				'default' => 'dropdown',
			);

			$settings[] = array(
				'title'   => __( 'Company Search Countries', 'payever-woocommerce-gateway' ),
				'id'      => Payever_Admin_Settings::PAYEVER_OPTION_PREFIX . '_company_search_countries',
				'type'    => 'multiselect',
				'options' => WC()->countries->get_countries(),
				'default' => Payever_Helper::instance()->get_b2b_countries(),
			);

			$settings[] = array(
				'title'   => __( 'Position', 'payever-woocommerce-gateway' ),
				'id'      => Payever_Admin_Settings::PAYEVER_OPTION_PREFIX . '_company_search_position',
				'type'    => 'select',
				'options' => array(
					'billing'  => __( 'Billing address', 'payever-woocommerce-gateway' ),
					'shipping' => __( 'Shipping address', 'payever-woocommerce-gateway' ),
				),
				'default' => 'shipping',
			);
		}

		return $settings;
	}

	public function sync_b2b_options() {
		update_option(
			Payever_Helper::PAYEVER_B2B_COMPANY_SEARCH,
			Payever_Api::get_instance()->get_payments_api_client()->isB2bSearchActive()
		);
	}

	/**
	 * @param $value
	 * @param $input
	 *
	 * @return mixed|string
	 */
	public function checkout_get_value( $value, $input ) {
		if ( 'billing_company' === $input ) {
			// Reset company name if external id is missing
			return $this->get_external_id() ? $value : '';
		}

		return $value;
	}

	/**
	 * @return void
	 * @codeCoverageIgnore
	 */
	public function enqueue_stylesheets() {
		$this->get_wp_wrapper()->wp_register_style(
			'payever_autocomplete',
			PAYEVER_PLUGIN_URL . '/assets/css/payever_autocomplete.css'
		);

		$this->get_wp_wrapper()->wp_enqueue_style( 'payever_autocomplete' );
	}

	/**
	 * @return void
	 * @codeCoverageIgnore
	 */
	public function enqueue_js() {
		if ( $this->wp_wrapper->is_checkout() && get_option( Payever_Helper::PAYEVER_B2B_COMPANY_SEARCH ) ) {
			$mode = $this->get_helper()->get_b2b_widget_mode();

			// Add styles
			$this->get_wp_wrapper()->wp_register_style(
				'payever_company_search_css',
				PAYEVER_PLUGIN_URL . '/assets/css/company_search.css',
				''
			);
			$this->get_wp_wrapper()->wp_enqueue_style( 'payever_company_search_css' );

			$available_countries = $this->get_available_countries();
			$b2b_countries       = $this->get_helper()->get_b2b_countries();

			// Add scripts
			$this->get_wp_wrapper()->wp_register_script(
				'payever_company_api',
				PAYEVER_PLUGIN_URL . '/assets/js/frontend/company-search/company-search-api.js',
				array()
			);

			$customer = WC()->session->get( 'customer' );
			$company = ! empty( $customer['company'] ) ? wc_clean( $customer['company'] ) : wc_clean( $customer['shipping_company'] );
			$email = isset( $customer['email'] ) ? wc_clean( $customer['email'] ) : '';
			$town = isset( $customer['city'] ) ? wc_clean( $customer['city'] ) : '';
			$zip = isset( $customer['postcode'] ) ? wc_clean( $customer['postcode'] ) : '';
			$country = isset( $customer['country'] ) ? wc_clean( $customer['country'] ) : '';

			$customer_company_service = new Payever_Customer_Company();
			$company_data_model = $customer_company_service->get_item( $company, $email, $town, $zip );

			// Localize the script
			$this->get_wp_wrapper()->wp_localize_script(
				'payever_company_api',
				'Payever_Company_Search',
				array(
					'defaultCountry'  => $country,
					'onlyCountries'   => array_intersect( $b2b_countries, $available_countries['onlyCountries'] ),
					'countryMapping'  => $available_countries['countryMapping'],
					'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
					'nonce'           => wp_create_nonce( 'company_search' ),
					'position'        => $this->get_helper()->get_b2b_widget_position(),
					'isBlocksEnabled' => $this->get_checkout_helper()->is_blocks_checkout_enabled(),
					'companyData'     => ! empty( $company_data_model ) ? unserialize( $company_data_model['company'] ) : '',
				)
			);

			$this->get_wp_wrapper()->wp_register_script(
				'payever_company_search_loader',
				PAYEVER_PLUGIN_URL . '/assets/js/frontend/company-search/company-search-loader.js',
				array()
			);

			if ( in_array( $mode, array( self::MODE_MIXED, self::MODE_DROPDOWN ) ) ) {
				$this->get_wp_wrapper()->wp_register_script(
					'payever_country_picker',
					PAYEVER_PLUGIN_URL . '/assets/js/frontend/company-search/company-search-country-picker.js',
					array()
				);

				$this->get_wp_wrapper()->wp_register_script(
					'payever_autocomplete',
					PAYEVER_PLUGIN_URL . '/assets/js/frontend/company-search/company-search-autocomplete.js',
					array()
				);

				$this->get_wp_wrapper()->wp_register_script(
					'payever_company_search',
					PAYEVER_PLUGIN_URL . '/assets/js/frontend/company-search/company-search.js',
					array(
						'payever_company_api',
						'payever_country_picker',
						'payever_autocomplete',
						'payever_company_search_loader',
					)
				);

				// Enqueued script with localized data
				$this->get_wp_wrapper()->wp_enqueue_script( 'payever_company_search' );
			}

			if ( in_array( $mode, array( self::MODE_MIXED, self::MODE_POPUP ) ) ) {
				$this->get_wp_wrapper()->wp_register_style(
					'payever_company_search_popup_css',
					PAYEVER_PLUGIN_URL . '/assets/css/company-search-popup.css',
					''
				);
				$this->get_wp_wrapper()->wp_enqueue_style( 'payever_company_search_popup_css' );

				// Add scripts
				$this->get_wp_wrapper()->wp_register_script(
					'featherlight',
					PAYEVER_PLUGIN_URL . '/assets/js/featherlight/featherlight.js',
					array( 'jquery' ),
					'1.7.13',
					true
				);

				$this->get_wp_wrapper()->wp_enqueue_style(
					'featherlight-css',
					PAYEVER_PLUGIN_URL . '/assets/js/featherlight/featherlight.css',
					array(),
					'1.7.13',
					'all'
				);

				$this->get_wp_wrapper()->wp_register_script(
					'payever_company_search_popup',
					PAYEVER_PLUGIN_URL . '/assets/js/frontend/company-search/company-search-popup.js',
					array( 'featherlight', 'payever_company_api', 'payever_company_search_loader' ),
					false,
					true
				);

				// Localize the script
				$this->get_wp_wrapper()->wp_localize_script(
					'payever_company_search_popup',
					'Payever_Company_Search_Popup',
					array(
						'methods'        => $this->get_b2b_payment_methods(),
						'modal_template' => $this->get_modal_template(),
					)
				);

				// Enqueued script with localized data
				$this->get_wp_wrapper()->wp_enqueue_script( 'payever_company_search_popup' );
			}
		}
	}

	public function add_externalid_field() {
		$external_id = $this->get_external_id();
		if ( $external_id ) {
			?>
			<input type="hidden" class="payever_external_id" name="payever_external_id" value="<?php echo esc_attr( $external_id ); ?>"/>
			<?php
		}
	}

	/**
	 * Company search ajax action.
	 *
	 * @return void
	 * @throws Exception
	 */
	public function company_search() {
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : null;
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'company_search' ) ) {
			$this->get_wp_wrapper()->wp_send_json( 'No naughty business' );
			return;
		}

		$term          = isset( $_REQUEST['term'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['term'] ) ) : '';
		$country       = isset( $_REQUEST['country'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['country'] ) ) : '';
		$search_result = $this->find_company( $term, $country );

		$result = array();
		foreach ( $search_result as $company ) {
			$result[] = $company->toArray();
		}

		$this->get_wp_wrapper()->wp_send_json( array_filter( $result ) );
	}

	/**
	 * Company search ajax action.
	 *
	 * @return void
	 * @throws Exception
	 */
	public function company_retrieve() {
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'company_search' ) ) {
			$this->get_wp_wrapper()->wp_send_json( 'No naughty business' );
			return;
		}

		$value         = isset( $_REQUEST['value'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['value'] ) ) : '';
		$type          = isset( $_REQUEST['type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['type'] ) ) : '';
		$country       = isset( $_REQUEST['country'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['country'] ) ) : '';
		$retrieve_result = $this->retrieve_company( $value, $type, $country );

		$this->get_wp_wrapper()->wp_send_json( array_filter( $retrieve_result->toArray() ) );
	}

	public function save_external_data() {
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : null;
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'company_search' ) ) {
			$this->get_wp_wrapper()->wp_send_json( 'No naughty business' );
			return;
		}

		$raw_data = json_decode(
			wp_kses_post(
				sanitize_text_field(
					file_get_contents( 'php://input' ) // WPCS: input var ok, CSRF ok.
				)
			),
			true
		);
		$company = isset( $raw_data['company'] ) ? wc_clean( $raw_data['company'] ) : '';
		$email = isset( $raw_data['email'] ) ? wc_clean( $raw_data['email'] ) : '';
		$town = isset( $raw_data['town'] ) ? wc_clean( $raw_data['town'] ) : '';
		$zip = isset( $raw_data['zip'] ) ? wc_clean( $raw_data['zip'] ) : '';
		$company_data = isset( $raw_data['companyData'] ) ? wc_clean( $raw_data['companyData'] ) : '';

		$customer_company_service = new Payever_Customer_Company();
		$company_data_model = $customer_company_service->add_item( $company, $email, $town, $zip, $company_data );

		$this->get_wp_wrapper()->wp_send_json( $company_data_model );
	}

	/**
	 * Find company.
	 *
	 * @param $company
	 * @param $country
	 *
	 * @return \Payever\Sdk\Payments\Http\MessageEntity\CompanySearchResultEntity[]
	 * @throws Exception
	 */
	private function find_company( $company, $country ) {
		$companyEntity = new CompanyEntity();
		$companyEntity->setName( $company );

		$addressEntity = new AddressEntity();
		$addressEntity->setCountry( $country );

		$companySearchRequestEntity = new CompanySearchRequest();
		$companySearchRequestEntity->setCompany( $companyEntity );
		$companySearchRequestEntity->setAddress( $addressEntity );

		$response = $this->get_api_wrapper()->get_payments_api_client()->searchCompany( $companySearchRequestEntity );

		/** @var CompanySearchResponse $responseEntity */
		$responseEntity = $response->getResponseEntity();

		return $responseEntity->getResult();
	}

	/**
	 * Retrieve company.
	 *
	 * @param $companyIdentifier
	 * @param $type
	 *
	 * @return \Payever\Sdk\Payments\Http\MessageEntity\CompanySearchResultEntity
	 * @throws Exception
	 */
	private function retrieve_company( $companyIdentifier, $type, $country ) {
		$companyCustomEntity = new CompanyCustomEntity();
		$companyCustomEntity
			->setValue( $companyIdentifier )
			->setType( $type );

		$companySearchEntity = new CompanyEntity();
		$companySearchEntity->setCustom( $companyCustomEntity );

		$addressEntity = new AddressEntity();
		$addressEntity->setCountry( $country );

		$companySearchRequest = new CompanySearchRequest();
		$companySearchRequest->setCompany( $companySearchEntity );
		$companySearchRequest->setAddress( $addressEntity );

		$response = $this->get_api_wrapper()->get_payments_api_client()
			->searchCompany( $companySearchRequest );

		/** @var CompanySearchResponse $responseEntity */
		$responseEntity = $response->getResponseEntity();

		return $responseEntity->getResult();
	}

	/**
	 * Get buyer ID.
	 *
	 * @param $order_id
	 *
	 * @return string|false
	 */
	private function get_external_id( $order_id = null ) {
		if ( ! $order_id ) {
			$order_id = absint( WC()->session->get( 'order_awaiting_payment' ) );
		}

		$external_id = $this->wp_wrapper->get_post_meta( $order_id, '_payever_external_id', true );
		if ( ! empty( $external_id ) ) {
			return $external_id;
		}

		return false;
	}

	/**
	 * @return array|array[]
	 * @codeCoverageIgnore
	 */
	private function get_available_countries() {
		$country_list = new WC_Countries();

		$result = array(
			'onlyCountries'  => array(),
			'countryMapping' => array(),
		);

		foreach ( array_keys( $country_list->get_allowed_countries() ) as $code ) {
			$result['onlyCountries'][] = strtoupper( $code );
			$result['countryMapping'][ strtoupper( $code ) ] = $code;
		}

		return $result;
	}

	private function get_b2b_payment_methods() {
		$payever_payments = get_option( Payever_Helper::PAYEVER_ACTIVE_PAYMENTS );
		$result = array();

		foreach ( array_keys( $payever_payments ) as $code ) {
			$current_method = new Payever_Gateway( $code );
			if ( ! isset( $current_method->settings ) ) {
				continue;
			}

			if ( in_array( $current_method->settings['method_code'], Payever_Helper::B2B_METHODS, true )
				|| ( isset( $current_method->settings['is_b2b_method'] ) && 'yes' === $current_method->settings['is_b2b_method'] ) ) {
				$result[] = $code;
			}
		}

		return $result;
	}

	private function get_modal_template() {
		ob_start();
		wc_get_template(
			'company-search/modal.php',
			array(),
			'',
			__DIR__ . '/../templates/'
		);
		$contents = ob_get_contents();
		ob_end_clean();

		return $contents;
	}
}
