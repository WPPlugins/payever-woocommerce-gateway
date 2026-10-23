<?php

defined( 'ABSPATH' ) || exit;

use Payever\Sdk\Payments\Http\MessageEntity\Settlement\FilterEntity;
use Payever\Sdk\Payments\Enum\Settlement\Format;

class Payever_Settlement_Report {
	use Payever_WP_Wrapper_Trait;

	/** @var \Payever\Sdk\Payments\SettlementReportApiClient */
	private $settlement_api_client;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_javascript_script' ) );
		add_action( 'wp_ajax_payever_settlement_list', array( $this, 'settlement_list' ) );
		add_action( 'wp_ajax_payever_settlement_export', array( $this, 'settlement_export' ) );
		add_action( 'wp_ajax_payever_settlement_by_reference', array( $this, 'get_settlement_by_reference' ) );
	}

	/**
	 * Adds a submenu page under the WooCommerce menu in the WordPress admin dashboard.
	 *
	 * @return void
	 */
	public function add_admin_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Settlement Report', 'payever-woocommerce-gateway' ),
			__( 'Settlement Report', 'payever-woocommerce-gateway' ),
			'manage_options',
			'payever-settlement-report',
			array( $this, 'settlement_report_page' )
		);
	}

	/**
	 * Renders the settlement report page in the WordPress admin dashboard.
	 *
	 * @return void
	 */
	public function settlement_report_page() {
		wc_get_template(
			'admin/settlement-report.php',
			array(
				'payment_methods'        => $this->get_b2b_payment_methods(),
				'default_payment_method' => $this->get_default_payment_method(),
				'date_from'              => $this->get_default_date_from(),
				'date_to'                => $this->get_default_date_to(),
			),
			'',
			__DIR__ . '/../templates/'
		);
	}

	/**
	 * Enqueues JavaScript and CSS files required for the settlement report page in the WordPress admin dashboard.
	 *
	 * @param string $hook The current admin page hook identifier.
	 *
	 * @return void
	 */
	public function enqueue_javascript_script( $hook ) {
		if ( 'woocommerce_page_payever-settlement-report' === $hook ) {
			// jQuery UI
			wp_enqueue_script( 'jquery' );
			wp_enqueue_script( 'jquery-ui-core' );
			wp_enqueue_script( 'jquery-ui-datepicker' );
			wp_enqueue_style( 'jquery-ui-style', PAYEVER_PLUGIN_URL . '/assets/jquery-ui/themes/ui-lightness/jquery-ui.css', array(), PAYEVER_PLUGIN_VERSION, 'all' );
			wp_enqueue_style( 'jquery-ui-theme', PAYEVER_PLUGIN_URL . '/assets/jquery-ui/themes/ui-lightness/theme.css', array( 'jquery-ui-style' ), PAYEVER_PLUGIN_VERSION, 'all' );

			// Add jqGrid
			wp_enqueue_script( 'jqgrid-i18n', PAYEVER_PLUGIN_URL . '/assets/jqgrid/i18n/grid.locale-en.js', array(), '4.15.6', false );
			wp_enqueue_script( 'jqgrid-js', PAYEVER_PLUGIN_URL . '/assets/jqgrid/jquery.jqgrid.min.js', array(), '4.15.6', false );
			wp_enqueue_style( 'jqgrid-css', PAYEVER_PLUGIN_URL . '/assets/jqgrid/css/ui.jqgrid.css', array(), '4.15.6', 'all' );

			// Scripts
			wp_register_script(
				'payever-settlement-report-js',
				PAYEVER_PLUGIN_URL . '/assets/js/admin/settlement-report.js',
				array( 'jquery', 'jquery-ui-datepicker', 'jqgrid-js' ),
				PAYEVER_PLUGIN_VERSION,
				false
			);

			// Localize the script
			$translation_array = array(
				'grid_data_url'    => add_query_arg(
					array(
						'action' => 'payever_settlement_list',
						'nonce'  => wp_create_nonce( 'wp_ajax_payever_settlement_list' ),
					),
					admin_url( 'admin-ajax.php' )
				),
				'export_url'       => add_query_arg(
					array(
						'action' => 'payever_settlement_export',
						'nonce'  => wp_create_nonce( 'wp_ajax_payever_settlement_export' ),
					),
					admin_url( 'admin-ajax.php' )
				),
				'retrieve_url'     => add_query_arg(
					array(
						'action' => 'payever_settlement_by_reference',
						'nonce'  => wp_create_nonce( 'wp_ajax_payever_settlement_by_reference' ),
					),
					admin_url( 'admin-ajax.php' )
				),
				'transactionId'    => __( 'Transaction ID', 'payever-woocommerce-gateway' ),
				'orderId'          => __( 'Order ID', 'payever-woocommerce-gateway' ),
				'amount'           => __( 'Amount', 'payever-woocommerce-gateway' ),
				'customerEmail'    => __( 'Customer E-Mail', 'payever-woocommerce-gateway' ),
				'customerName'     => __( 'Customer name', 'payever-woocommerce-gateway' ),
				'paymentMethod'    => __( 'Payment method', 'payever-woocommerce-gateway' ),
				'operationType'    => __( 'Operation type', 'payever-woocommerce-gateway' ),
				'settlementStatus' => __( 'Settlement status', 'payever-woocommerce-gateway' ),
				'currency'         => __( 'Currency', 'payever-woocommerce-gateway' ),
				'initiationDate'   => __( 'Initiation date', 'payever-woocommerce-gateway' ),
				'executionDate'    => __( 'Execution date', 'payever-woocommerce-gateway' ),
			);
			wp_localize_script( 'payever-settlement-report-js', 'Payever_Settlement_Report', $translation_array );

			// Enqueued script with localized data
			wp_enqueue_script( 'payever-settlement-report-js' );
		}
	}

	/**
	 * Verifies the request nonce and the current user's capability, sending a JSON error
	 * response when either check fails.
	 *
	 * @param string $action The nonce action to verify the request against.
	 *
	 * @return bool True when the request is authorized, false otherwise.
	 */
	private function verify_ajax_request( $action ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce read here and verified (with capability) in verify_ajax_request().
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( ! $this->get_wp_wrapper()->current_user_can( 'manage_options' ) || ! $this->get_wp_wrapper()->wp_verify_nonce( $nonce, $action ) ) {
			$this->get_wp_wrapper()->wp_send_json_error( __( 'Invalid request.', 'payever-woocommerce-gateway' ), 403 );

			return false;
		}

		return true;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * @param \Payever\Sdk\Payments\SettlementReportApiClient $settlement_api_client
	 *
	 * @return $this
	 * @internal
	 */
	public function set_settlement_api_client( $settlement_api_client ) {
		$this->settlement_api_client = $settlement_api_client;

		return $this;
	}

	/**
	 * @return \Payever\Sdk\Payments\SettlementReportApiClient
	 * @throws Exception
	 */
	private function get_settlement_api_client() {
		return null === $this->settlement_api_client
			? $this->settlement_api_client = Payever_Api::get_instance()->get_settlement_api_client()
			: $this->settlement_api_client;
	}

	/**
	 * Generates and retrieves a settlement report based on provided filters and sends the result as a JSON response.
	 *
	 * The method fetches the required parameters for pagination, date range, and payment methods from the HTTP GET request.
	 * It then utilizes the Payever API client to create and retrieve the settlement report.
	 * Finally, it structures and sends the response as JSON.
	 *
	 * @return void
	 */
	public function settlement_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce and capability are checked by verify_ajax_request() before any input is used.
		if ( ! $this->verify_ajax_request( 'wp_ajax_payever_settlement_list' ) ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? (int) $_GET['page'] : 1;
		$limit = isset( $_GET['rows'] ) ? (int) $_GET['rows'] : 20;

		// Extra parameters
		$payment_method = ! empty( $_GET['payment_method'] ) ?
			sanitize_text_field( wp_unslash( $_GET['payment_method'] ) ) : $this->get_default_payment_method();
		$date_from = ! empty( $_GET['date-from'] ) ? sanitize_text_field( wp_unslash( $_GET['date-from'] ) ) :
			$this->get_default_date_from();
		$date_to = ! empty( $_GET['date-to'] ) ? sanitize_text_field( wp_unslash( $_GET['date-to'] ) ) : $this->get_default_date_to();

		$settlement_api_client = $this->get_settlement_api_client();

		$filter_entity = new FilterEntity();
		$filter_entity->setStartDate( $date_from );
		$filter_entity->setEndDate( $date_to );
		$filter_entity->setPaymentMethods( array( $payment_method ) );

		if ( ! empty( $_GET['operations'] ) ) {
			$filter_entity->setOperationType( sanitize_text_field( wp_unslash( $_GET['operations'] ) ) );
		}

		$result = $settlement_api_client->createSettlementReport(
			$filter_entity,
			array(),
			Format::JSON,
			$page,
			$limit
		);
		$report_id = $result->getResponseEntity()->getId();

		$result = $settlement_api_client->retrieveSettlementReport( $report_id );
		$response = $result->getResponseEntity();
		$result = $response->getResult();

		$rows = array();
		foreach ( $result as $row ) {
			/** @var \Payever\Sdk\Payments\Http\MessageEntity\RetrieveSettlementReportResultEntity $row */
			$rows[] = $row->toArray();
		}

		$result = array(
			'total'   => $response->getTotalPages(),
			'page'    => $response->getPage(),
			'records' => $response->getTotal(),
			'rows'    => $rows,
		);

		$this->get_wp_wrapper()->wp_send_json( $result );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Exports a settlement report based on specified filters and sends the report data in JSON format.
	 *
	 * This method retrieves settlement data using the specified date range, payment method, and other filters.
	 * It generates the settlement report in the desired format and returns the report contents along with its ID.
	 *
	 * @return void
	 */
	public function settlement_export() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce and capability are checked by verify_ajax_request() before any input is used.
		if ( ! $this->verify_ajax_request( 'wp_ajax_payever_settlement_export' ) ) {
			return;
		}

		$format = isset( $_GET['format'] ) ? sanitize_text_field( wp_unslash( $_GET['format'] ) ) : Format::PDF;

		// Extra parameters
		$payment_method = ! empty( $_GET['payment_method'] ) ?
			sanitize_text_field( wp_unslash( $_GET['payment_method'] ) ) : $this->get_default_payment_method();
		$date_from = ! empty( $_GET['date-from'] ) ? sanitize_text_field( wp_unslash( $_GET['date-from'] ) ) :
			$this->get_default_date_from();
		$date_to = ! empty( $_GET['date-to'] ) ? sanitize_text_field( wp_unslash( $_GET['date-to'] ) ) : $this->get_default_date_to();

		$settlement_api_client = $this->get_settlement_api_client();

		$filter_entity = new FilterEntity();
		$filter_entity->setStartDate( $date_from );
		$filter_entity->setEndDate( $date_to );
		$filter_entity->setPaymentMethods( array( $payment_method ) );

		if ( ! empty( $_GET['operations'] ) ) {
			$filter_entity->setOperationType( sanitize_text_field( wp_unslash( $_GET['operations'] ) ) );
		}

		$response  = $settlement_api_client->createSettlementReport( $filter_entity, array(), $format );
		$report_id = $response->getResponseEntity()->getId();

		// Download the report
		$content = $settlement_api_client->retrieveSettlementReportContents( $report_id );
		$this->get_wp_wrapper()->wp_send_json_success(
			array(
				'format'    => $format,
				'report_id' => $report_id,
				'content'   => base64_encode( $content ),
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Retrieves a settlement report based on the provided reference and additional query parameters.
	 * The method uses the settlement API client to generate and retrieve the settlement report contents.
	 *
	 * @return void Outputs the settlement report as a JSON success response, containing the format, report ID, and content.
	 */
	public function get_settlement_by_reference() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce and capability are checked by verify_ajax_request() before any input is used.
		if ( ! $this->verify_ajax_request( 'wp_ajax_payever_settlement_by_reference' ) ) {
			return;
		}

		$format    = isset( $_GET['format'] ) ? sanitize_text_field( wp_unslash( $_GET['format'] ) ) : Format::PDF;
		$reference = isset( $_GET['reference'] ) ? sanitize_text_field( wp_unslash( $_GET['reference'] ) ) : Format::PDF;

		// Extra parameters
		$payment_method = ! empty( $_GET['payment_method'] ) ?
			sanitize_text_field( wp_unslash( $_GET['payment_method'] ) ) : $this->get_default_payment_method();
		$date_from = ! empty( $_GET['date-from'] ) ? sanitize_text_field( wp_unslash( $_GET['date-from'] ) ) :
			$this->get_default_date_from();
		$date_to = ! empty( $_GET['date-to'] ) ? sanitize_text_field( wp_unslash( $_GET['date-to'] ) ) : $this->get_default_date_to();

		$settlement_api_client = $this->get_settlement_api_client();

		$filter_entity = new FilterEntity();
		$filter_entity->setStartDate( $date_from );
		$filter_entity->setEndDate( $date_to );
		$filter_entity->setPaymentMethods( array( $payment_method ) );

		if ( ! empty( $_GET['operations'] ) ) {
			$filter_entity->setOperationType( sanitize_text_field( wp_unslash( $_GET['operations'] ) ) );
		}

		$response = $settlement_api_client->retrieveSettlementReportByReference(
			$reference,
			$filter_entity,
			array(),
			$format
		);
		$report_id = $response->getResponseEntity()->getId();
		$content = $settlement_api_client->retrieveSettlementReportContents( $report_id );

		$this->get_wp_wrapper()->wp_send_json_success(
			array(
				'format'    => $format,
				'report_id' => $report_id,
				'content'   => base64_encode( $content ),
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Retrieves a list of active B2B payment methods and their titles.
	 *
	 * This method filters the payment methods configured in the plugin settings
	 * to return only those marked as B2B payment methods.
	 *
	 * @return array An associative array where the keys are the method codes and the values are the method titles.
	 */
	private function get_b2b_payment_methods() {
		$result = array();
		$payment_options = $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_ACTIVE_PAYMENTS ) ?: array();
		foreach ( array_keys( $payment_options ) as $code ) {
			$current_method = new Payever_Gateway( $code );

			if ( 'yes' === $current_method->settings['is_b2b_method'] ) {
				$code = $current_method->settings['method_code'];
				$result[ $code ] = $current_method->settings['title'];
			}
		}

		return $result;
	}

	/**
	 * Retrieves the default payment method from the list of B2B payment methods.
	 *
	 * @return string|null The key of the default payment method, or null if no methods are available.
	 */
	private function get_default_payment_method() {
		return array_key_first( $this->get_b2b_payment_methods() );
	}

	/**
	 * Retrieves the default starting date set to one year prior to the current date.
	 *
	 * @return string The default date in 'Y-m-d' format.
	 */
	private function get_default_date_from() {
		return gmdate( 'Y-m-d', strtotime( '-365 days' ) );
	}

	/**
	 * Retrieves the default end date in 'Y-m-d' format.
	 *
	 * @return string The current date in 'Y-m-d' format.
	 */
	private function get_default_date_to() {
		return gmdate( 'Y-m-d' );
	}
}
