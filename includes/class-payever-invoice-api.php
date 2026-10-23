<?php

defined( 'ABSPATH' ) || exit;

class Payever_Invoice_Api {
	use Payever_WP_Wrapper_Trait;

	/**
	 * @var Payever_Invoice_Manager
	 */
	private $invoice_manager;

	public function __construct() {
		$this->invoice_manager = new Payever_Invoice_Manager();

		$this->get_wp_wrapper()->add_action(
			'woocommerce_api_payever_get_invoice',
			array( $this, 'api_download_invoice' )
		);

		$this->get_wp_wrapper()->add_action(
			'woocommerce_api_payever_invoices',
			array( $this, 'api_show_invoices' )
		);
	}

	/**
	 * Get Invoice PDF in API response.
	 *
	 * @see /wc-api/payever_invoices/
	 * @return void
	 */
	public function api_show_invoices() {
		$this->request_must_be_authorized();

		$external_id = empty( $_GET['buyerId'] ) ? '' : sanitize_text_field( wp_unslash( $_GET['buyerId'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- request is authenticated with HTTP Basic auth in request_must_be_authorized().

		$result   = array();
		$invoices = $this->invoice_manager->get_invoices_by_external_id( $external_id );
		foreach ( $invoices as $invoice ) {
			$result[] = array(
				'url'       => $this->get_api_url( 'payever_get_invoice', array( 'key' => $invoice['document_key'] ) ),
				'paymentId' => $invoice['payment_id'],
			);
		}

		$this->wp_wrapper->wp_send_json( $result );
		$this->wp_wrapper->die();
	}

	/**
	 * Get Invoice PDF in API response.
	 *
	 * @see /wc-api/payever_get_invoice/
	 * @return void
	 */
	public function api_download_invoice() {
		$this->request_must_be_authorized();

		$document_key = empty( $_GET['key'] ) ? '' : sanitize_text_field( wp_unslash( $_GET['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- request is authenticated with HTTP Basic auth in request_must_be_authorized().
		$invoice = $this->invoice_manager->get_invoice( $document_key );
		if ( ! $invoice ) {
			echo 'Invoice could not be found.';
			$this->wp_wrapper->die();
			return;
		}

		// Force browser to download the pdf
		header( 'Content-type: application/pdf' );
		header( 'Content-Disposition: attachment; filename=invoice_' . $invoice['invoice_id'] . '.pdf' );
		header( 'Content-length: ' . strlen( $invoice['contents'] ) );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		$this->wp_wrapper->readfile( $invoice['path'] );
		exit();
	}

	private function get_api_url( string $endpoint, array $params = array() ): string {
		return add_query_arg(
			$params,
			get_home_url( null, 'wc-api/' . $endpoint . '/', is_ssl() ? 'https' : 'http' )
		);
	}

	/**
	 * Checks if the request must be authorized and returns an error response if not.
	 */
	private function request_must_be_authorized() {
		$auth_user = isset( $_SERVER['PHP_AUTH_USER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) ) : null;
		$auth_pass = isset( $_SERVER['PHP_AUTH_PW'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_PW'] ) ) : null;

		if ( empty( $auth_user ) || empty( $auth_pass ) || ! $this->validate_user_credentials( $auth_user, $auth_pass ) ) {
			$this->create_authenticate_response();
		}
	}

	/**
	 * Creates an authentication response with 401 Unauthorized status code and www-authenticate header.
	 */
	private function create_authenticate_response() {
		header( 'WWW-Authenticate: Basic realm="My Realm"' );
		header( 'HTTP/1.0 401 Unauthorized' );
		echo 'Unauthorized';
		$this->wp_wrapper->die();
	}

	private function validate_user_credentials( $login, $password ): bool {
		$check = wp_authenticate_username_password( null, $login, $password );
		return ! is_wp_error( $check );
	}
}
