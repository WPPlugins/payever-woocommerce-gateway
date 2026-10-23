<?php

defined( 'ABSPATH' ) || exit;

class Payever_Invoice_Manager {
	use Payever_WP_Wrapper_Trait;

	/**
	 * @var Payever_Invoice_Generator
	 */
	private $invoice_generator;

	/**
	 * @var Payever_Customer_Company
	 */
	private $customer_company;

	/**
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * @param bool $dry_run
	 *
	 * @throws Exception
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 */
	public function __construct( $dry_run = false ) {
		if ( $dry_run ) {
			return;
		}

		global $wpdb;

		$this->invoice_generator = new Payever_Invoice_Generator();
		$this->customer_company  = new Payever_Customer_Company();
		$this->wpdb = $wpdb;

		$this->install_schema();
	}

	public function add_invoice( WC_Order $order ) {
		$wpdb         = $this->wpdb;
		$order_id     = $order->get_id();
		$order_number = $order->get_order_number();
		$document_key = wp_generate_password( 12, false );
		$payment_id   = $order->get_meta( Payever_Gateway::PAYEVER_PAYMENT_ID );

		$company = $this->customer_company->get_item(
			$order->get_billing_company(),
			$order->get_billing_email(),
			$order->get_billing_city(),
			$order->get_billing_postcode()
		);
		$company_data = unserialize( $company['company'] );

		$contents = $this->invoice_generator->generate_invoice(
			$order,
			$order_number,
			new DateTime(),
			''
		);
		file_put_contents( $this->get_invoices_dir() . $document_key . '.pdf', $contents );

		$fields = array(
			'order_id'     => $order_id,
			'document_key' => $document_key,
			'payment_id'   => $payment_id,
			'external_id'  => $company_data['id'],
			'contents'     => '',
			'created'      => gmdate( 'Y-m-d H:i:s' ),
		);
		$result = $wpdb->insert( $wpdb->prefix . 'woocommerce_payever_invoices', $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- insert into the plugin's own invoices table.
		if ( $result > 0 ) {
			return $wpdb->insert_id;
		}

		return new WP_Error(
			'insert_failed',
			__( 'Failed to insert the invoice to the table.', 'payever-woocommerce-gateway' )
		);
	}

	public function get_invoices_by_external_id( string $external_id ) {
		/** @var wpdb $wpdb */
		$wpdb = $this->wpdb;

		// phpcs:disable
		$query = $wpdb->prepare(
			"SELECT * FROM " . esc_sql( $wpdb->prefix ) . "woocommerce_payever_invoices WHERE external_id = %s;",
			$external_id
		);

		$results = $wpdb->get_results( $query, ARRAY_A );
		// phpcs:enable

		foreach ( $results as $key => $result ) {
			$invoice = $this->get_invoices_dir() . $result['document_key'] . '.pdf';
			if ( file_exists( $invoice ) ) {
				$results[ $key ]['contents'] = file_get_contents( $invoice );
			}
		}

		return $results;
	}

	public function invoice_exists( string $payment_id ) {
		/** @var wpdb $wpdb */
		$wpdb = $this->wpdb;

		// phpcs:disable
		$query = $wpdb->prepare(
			"SELECT * FROM " . esc_sql( $wpdb->prefix ) . "woocommerce_payever_invoices WHERE payment_id = %s;",
			$payment_id
		);

		$result = $wpdb->get_row( $query, ARRAY_A );
		if ( ! $result ) {
			return false;
		}
		// phpcs:enable

		$invoice = $this->get_invoices_dir() . $result['document_key'] . '.pdf';
		if ( file_exists( $invoice ) ) {
			return true;
		}

		return false;
	}

	public function get_invoice( string $document_key ) {
		/** @var wpdb $wpdb */
		$wpdb = $this->wpdb;

		// phpcs:disable
		$query = $wpdb->prepare(
			"SELECT * FROM " . esc_sql( $wpdb->prefix ) . "woocommerce_payever_invoices WHERE document_key = %s;",
			$document_key
		);

		$result = $wpdb->get_row( $query, ARRAY_A );
		// phpcs:enable

		$invoice = $this->get_invoices_dir() . $result['document_key'] . '.pdf';
		if ( file_exists( $invoice ) ) {
			$result['path'] = $invoice;
			$result['contents'] = file_get_contents( $invoice );
		}

		return $result;
	}

	public function get_next_invoice_id() {
		/** @var wpdb $wpdb */
		$wpdb = $this->wpdb;

		// phpcs:disable
		$result = $wpdb->get_row(
			"SELECT MAX(invoice_id) AS next_id FROM " . esc_sql( $wpdb->prefix ) . "woocommerce_payever_invoices;",
			ARRAY_A
		);
		if ( ! $result ) {
			return false;
		}
		// phpcs:enable

		return $result['next_id'] + 1;
	}

	/**
	 * Install DB Schema
	 */
	private function install_schema() {
		/** @var wpdb $wpdb */
		$wpdb = $this->wpdb;

		// phpcs:disable
		$result = $wpdb->query( "
CREATE TABLE IF NOT EXISTS `" . esc_sql( $wpdb->prefix ) . "woocommerce_payever_invoices` (
  `invoice_id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) DEFAULT NULL,
  `document_key` varchar(255) DEFAULT NULL,
  `payment_id` varchar(255) DEFAULT NULL,
  `external_id` varchar(255) DEFAULT NULL,
  `contents` longtext,
  `created` datetime DEFAULT NULL,
  PRIMARY KEY (`invoice_id`),
  UNIQUE KEY `document_key` (`document_key`),
  KEY `order_id` (`order_id`),
  KEY `external_id` (`external_id`)
) ENGINE=INNODB;" );
		// phpcs:enable
		if ( false === $result ) {
			throw new Exception(
				esc_html__( 'Failed to install the invoice table.', 'payever-woocommerce-gateway' )
			);
		}
	}

	private function get_invoices_dir() {
		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}

		$filesystem = new WP_Filesystem_Direct( true );

		$upload_dir = wp_upload_dir();
		$dir = $upload_dir['basedir'] . '/payever/invoices/';
		$filesystem->mkdir( $dir, 0777 );

		// Create infrastructure to prevent listing contents of the logs directory.
		try {
			file_put_contents( $dir . '.htaccess', 'deny from all' );
			file_put_contents( $dir . 'index.html', '' );
		} catch ( Exception $exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Creation failed.
		}

		return $dir;
	}
}
