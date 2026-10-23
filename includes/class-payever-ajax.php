<?php

defined( 'ABSPATH' ) || exit;

/**
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class Payever_Ajax {
	use Payever_WP_Wrapper_Trait;
	use Payever_Order_Totals_Trait;
	use Payever_Api_Shipping_Goods_Service_Trait;
	use Payever_Api_Claim_Service_Trait;
	use Payever_Api_Settle_Service_Trait;
	use Payever_Api_Refund_Service_Trait;
	use Payever_Api_Invoice_Service_Trait;
	use Payever_Api_Wrapper_Trait;

	/**
	 * Add actions
	 */
	public function __construct() {
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_capture_item', array( $this, 'capture_item' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_cancel_item', array( $this, 'cancel_item' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_claim_upload', array( $this, 'claim_upload' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_claim', array( $this, 'claim' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_invoice', array( $this, 'invoice' ) );
		$this->get_wp_wrapper()->add_action( 'wp_ajax_payever_settle', array( $this, 'settle' ) );
	}

	/**
	 * Payment capture action
	 *
	 * @return void
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @codeCoverageIgnore
	 */
	public function capture_item() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : null;
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_ajax_payever_capture_item' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			$this->get_api_wrapper()->get_logger()->error( __( 'Invalid wp_ajax_payever_capture_item nonce.', 'payever-woocommerce-gateway' ) );
			exit;
		}

		$order_id          = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0; // WPCS: input var ok, CSRF ok.
		$amount            = ! empty( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : 0; // WPCS: input var ok, CSRF ok.
		$items             = isset( $_POST['items'] ) ? (array) wc_clean( wp_unslash( $_POST['items'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized recursively by wc_clean().
		$comment           = isset( $_POST['comment'] ) ? sanitize_text_field( wp_unslash( $_POST['comment'] ) ) : null; // WPCS: input var ok, CSRF ok.
		$tracking_number   = isset( $_POST['tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['tracking_number'] ) ) : ''; // WPCS: input var ok, CSRF ok.
		$tracking_url      = isset( $_POST['tracking_url'] ) ? sanitize_text_field( wp_unslash( $_POST['tracking_url'] ) ) : ''; // WPCS: input var ok, CSRF ok.
		$shipping_provider = isset( $_POST['shipping_provider'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_provider'] ) ) : ''; // WPCS: input var ok, CSRF ok.
		$shipping_date     = isset( $_POST['shipping_date'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_date'] ) ) : ''; // WPCS: input var ok, CSRF ok.

		$order = $this->get_wp_wrapper()->wc_get_order( $order_id );
		if ( ! empty( $items ) ) {
			// Capture by qty
			$this->capture_by_items(
				$order,
				$items,
				$comment,
				$tracking_number,
				$tracking_url,
				$shipping_provider,
				$shipping_date
			);

			return;
		}

		// Capture by amount
		$this->capture_by_amount(
			$order,
			$amount,
			$comment,
			$tracking_number,
			$tracking_url,
			$shipping_provider,
			$shipping_date
		);
	}

	/**
	 * Claim upload.
	 *
	 * @return void
	 */
	public function claim() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : null;
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_ajax_payever_claim' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			$this->get_api_wrapper()->get_logger()->error( __( 'Invalid wp_ajax_payever_claim nonce.', 'payever-woocommerce-gateway' ) );
			exit;
		}

		$is_disputed = isset( $_POST['is_disputed'] ) ? sanitize_text_field( wp_unslash( $_POST['is_disputed'] ) ) : 0;
		$order_id    = isset( $_POST['order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order       = $this->get_wp_wrapper()->wc_get_order( $order_id );

		try {
			$this->get_api_claim_service()->claim( $order, $is_disputed );

			wp_send_json_success();
		} catch ( Exception $exception ) {
			wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
	}

	/**
	 * Claim upload.
	 *
	 * @return void
	 */
	public function claim_upload() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : null;
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_ajax_payever_claim_upload' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			$this->get_api_wrapper()->get_logger()->error( __( 'Invalid wp_ajax_payever_claim_upload nonce.', 'payever-woocommerce-gateway' ) );
			exit;
		}

		$order_id = isset( $_POST['order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) : 0;
		$files    = isset( $_FILES['claim_upload_files'] ) ? (array) wc_clean( $_FILES['claim_upload_files'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- uploaded file array, sanitized recursively by wc_clean().
		$order    = $this->get_wp_wrapper()->wc_get_order( $order_id );

		if ( 0 === count( $files ) ) {
			throw new \InvalidArgumentException(
				'Amount doesn\'t match, for cancel please use qty inputs inside each item.'
			);
		}

		try {
			$this->get_api_claim_service()->claim_upload( $order, $files );

			wp_send_json_success();
		} catch ( Exception $exception ) {
			wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
	}

	/**
	 * Settle payment action.
	 *
	 * @return void
	 */
	public function settle() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce and capability are verified via the WP wrapper right below.
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : null;
		if (
			empty( $nonce ) || ! $this->get_wp_wrapper()->wp_verify_nonce( $nonce, 'wp_ajax_payever_settle' )
			|| ! $this->get_wp_wrapper()->current_user_can( 'edit_shop_orders' )
		) {
			$this->get_api_wrapper()->get_logger()->error( 'Invalid nonce for settle action.' );
			$this->get_wp_wrapper()->die();
			return;
		}

		$order_id    = isset( $_POST['order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order       = $this->get_wp_wrapper()->wc_get_order( $order_id );

		try {
			$this->get_api_settle_service()->settle( $order );

			$this->get_wp_wrapper()->wp_send_json_success();
		} catch ( Exception $exception ) {
			$this->get_wp_wrapper()->wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Capture by amount.
	 *
	 * @return void
	 */
	private function capture_by_amount(
		WC_Order $order,
		$amount,
		$comment,
		$tracking_number,
		$tracking_url,
		$shipping_provider,
		$shipping_date
	) {
		try {
			if ( ! $this->get_order_total_model()->is_allow_order_capture_by_amount( $order ) && $amount > 0 ) {
				throw new \UnexpectedValueException( 'This capture method not allowed.' );
			}

			$this->get_api_shipping_goods_service()->capture(
				$order,
				$amount,
				$comment,
				$tracking_number,
				$tracking_url,
				$shipping_provider,
				$shipping_date
			);

			$this->get_wp_wrapper()->wp_send_json_success();
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'error' => $e->getMessage() ) );
		}
	}

	/**
	 * Capture by items.
	 *
	 * @return void
	 * @codeCoverageIgnore
	 */
	private function capture_by_items(
		WC_Order $order,
		array $items,
		$comment,
		$tracking_number,
		$tracking_url,
		$shipping_provider,
		$shipping_date
	) {
		try {
			if ( ! $this->get_order_total_model()->is_allow_order_capture_by_qty( $order ) ) {
				throw new \UnexpectedValueException( 'This capture method not allowed.' );
			}

			$this->validate_items_before_capture( $order, $items );
			$this->get_api_shipping_goods_service()->capture_items(
				$order,
				$items,
				$comment,
				$tracking_number,
				$tracking_url,
				$shipping_provider,
				$shipping_date
			);

			wp_send_json_success();
		} catch ( Exception $exception ) {
			wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
	}

	/**
	 * Cancel action.
	 *
	 * @return void
	 * @codeCoverageIgnore
	 */
	public function cancel_item() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : null;
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_ajax_payever_cancel_item' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			$this->get_api_wrapper()->get_logger()->error( __( 'Invalid wp_ajax_payever_cancel_item nonce.', 'payever-woocommerce-gateway' ) );
			exit;
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0; // WPCS: input var ok, CSRF ok.
		$items    = isset( $_POST['items'] ) ? (array) wc_clean( wp_unslash( $_POST['items'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized recursively by wc_clean().
		$order    = $this->get_wp_wrapper()->wc_get_order( $order_id );

		try {
			$this->validate_items_before_cancel( $order, $items );
			$this->get_api_refund_service()->cancel_items(
				$order,
				$items
			);

			wp_send_json_success();
		} catch ( Exception $exception ) {
			wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
	}

	/**
	 * Invoice payment action.
	 *
	 * @return void
	 */
	public function invoice() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce and capability are verified via the WP wrapper right below.
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : null;
		if (
			empty( $nonce ) || ! $this->get_wp_wrapper()->wp_verify_nonce( $nonce, 'wp_ajax_payever_invoice' )
			|| ! $this->get_wp_wrapper()->current_user_can( 'edit_shop_orders' )
		) {
			$this->get_api_wrapper()->get_logger()->error( 'Invalid nonce for invoice action.' );
			$this->get_wp_wrapper()->die();
			return;
		}

		$amount      = isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : 0;
		$order_id    = isset( $_POST['order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order       = $this->get_wp_wrapper()->wc_get_order( $order_id );

		try {
			$this->get_api_invoice_service()->invoice( $order, (float) $amount );

			$this->get_wp_wrapper()->wp_send_json_success();
		} catch ( Exception $exception ) {
			$this->get_wp_wrapper()->wp_send_json_error( array( 'error' => $exception->getMessage() ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Validate items qty and amount before capture.
	 *
	 * @param WC_Order $order
	 * @param array    $items
	 * @throws InvalidArgumentException
	 * @throws UnexpectedValueException
	 */
	private function validate_items_before_capture( WC_Order $order, array $items ) {
		if ( 0 === count( $items ) ) {
			throw new \InvalidArgumentException(
				'Amount doesn\'t match, for capture please use qty inputs inside each item.'
			);
		}

		$amount = 0;

		// Validate available quantities
		foreach ( $items as $item ) {
			$item_id    = $item['item_id'];
			$quantity   = $item['qty'];
			$order_item = $this->get_order_total_model()->get_order_item( $order, $item_id );
			if ( $quantity + $order_item['captured_qty'] > $order_item['qty'] ) {
				throw new \InvalidArgumentException( 'Qty is more than left qty.' );
			}

			// Calculate amount
			$amount += $quantity * $order_item['unit_price'];
		}

		// Validate available amount
		$totals = $this->get_order_total_model()->get_totals( $order );
		if ( $amount > $totals['available_capture'] ) {
			throw new \UnexpectedValueException( 'Capture amount is higher than order remaining amount.' );
		}
	}

	/**
	 * Validate items qty and amount before cancel.
	 *
	 * @param WC_Order $order
	 * @param array    $items
	 * @throws InvalidArgumentException
	 * @throws UnexpectedValueException
	 */
	private function validate_items_before_cancel( WC_Order $order, array $items ) {
		if ( 0 === count( $items ) ) {
			throw new \InvalidArgumentException(
				'Amount doesn\'t match, for cancel please use qty inputs inside each item.'
			);
		}

		$amount = 0;

		// Validate available quantities
		foreach ( $items as $item ) {
			$item_id    = $item['item_id'];
			$quantity   = $item['qty'];
			$order_item = $this->get_order_total_model()->get_order_item( $order, $item_id );
			if ( $quantity + $order_item['cancelled_qty'] > $order_item['qty'] ) {
				throw new \InvalidArgumentException( 'Qty is more than left qty.' );
			}

			// Calculate amount
			$amount += $quantity * $order_item['unit_price'];
		}

		// Validate available amount
		$totals = $this->get_order_total_model()->get_totals( $order );
		if ( $amount > $totals['available_cancel'] ) {
			throw new \UnexpectedValueException( 'Cancel amount is higher than order remaining amount.' );
		}
	}
}
