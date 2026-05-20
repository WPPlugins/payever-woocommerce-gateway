<?php

defined( 'ABSPATH' ) || exit;

class Payever_Invoice_Generator {
	/**
	 * @var Payever_PDF_Factory
	 */
	private $pdf_factory;

	/**
	 * @var Payever_Order_Total
	 */
	private $order_total;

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

		$this->pdf_factory = new Payever_PDF_Factory();
		$this->order_total = new Payever_Order_Total();
	}

	public function generate_invoice( WC_Order $order, string $number, \DateTime $date, string $comment ) {
		$pdf = $this->pdf_factory->create();
		$pdf->AddPage();
		$pdf->SetDrawColor( 190, 190, 190 );
		$pdf->SetTextColor( 20, 20, 20 );
		$pdf->Ln( 15 );

		// Invoice details
		$pdf->SetFont( 'helvetica', '', 20 );
		$pdf->Cell( 0, 10, 'Invoice ' . $number, 0, 1, 'L' );

		$pdf->SetFont( 'helvetica', '', 10 );
		$pdf->Ln( 20 );

		$this->render_order_info( $pdf, $order, $date );
		$this->render_table_header( $pdf );
		$this->render_table_content( $pdf, $order );
		$this->render_totals( $pdf, $order );
		$this->render_comment( $pdf, $comment );

		return $pdf->Output( 'S' );
	}

	private function render_order_info( FPDF $pdf, WC_Order $order, \DateTime $date ): void {
		$order_date = new \DateTime(
			$order->get_date_created()
		);

		$line1 = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$line2 = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		$line3 = trim( $order->get_billing_postcode() . ' ' . $order->get_billing_city() );

		// Billing Information
		$billingY = $pdf->GetY();
		$pdf->Cell( 100, 5, $line1, 0, 1 );
		$pdf->Cell( 100, 5, $line2, 0, 1 );
		$pdf->Cell( 100, 5, $line3, 0, 1 );
		$pdf->Cell( 100, 5, $order->get_billing_country(), 0, 1 );

		// Order Information
		$pdf->SetY( $billingY );
		$pdf->setX( 100 );
		$pdf->Cell( 100, 5, sprintf( 'Order no.: %s', $order->get_order_number() ), 0, 1, 'R' );
		$pdf->setX( 100 );
		$pdf->Cell( 100, 5, sprintf( 'Order date: %s', $order_date->format( 'd M Y' ) ), 0, 1, 'R' );
		$pdf->setX( 100 );
		$pdf->Cell( 100, 5, sprintf( 'Date: %s', $date->format( 'd M Y' ) ), 0, 1, 'R' );
		$pdf->Ln( 12 );
	}

	/**
	 * @param FPDF $pdf
	 * @return void
	 */
	private function render_table_header( FPDF $pdf ): void {
		// Table header
		$pdf->Ln( 5 );
		$pdf->SetFont( 'helvetica', 'B', 10 );
		$pdf->Cell( 40, 10, 'Prod. sku' );
		$pdf->Cell( 60, 10, 'Prod. name' );
		$pdf->Cell( 30, 10, 'Quantity', 0, 0, 'R' );
		$pdf->Cell( 30, 10, 'Unit price', 0, 0, 'R' );
		$pdf->Cell( 30, 10, 'Total', 0, 0, 'R' );
		$pdf->Ln( 15 );

		$pdf->Line( $pdf->GetX(), $pdf->GetY(), 200, $pdf->GetY() );
		$pdf->Ln( 5 );
	}

	private function render_table_content( FPDF $pdf, WC_Order $order ): void {
		// Table content
		$pdf->SetFont( 'helvetica', '', 10 );

		$order_items = $this->order_total->get_order_items( $order );
		foreach ( $order_items as $item ) {
			if ( 'shipping' === $item['type'] ) {
				continue;
			}

			$pdf->Cell( 40, 10, $item['item_id'] ); // @todo SKU
			$pdf->Cell( 60, 10, $item['name'] );
			$pdf->Cell( 30, 10, $item['qty'], 0, 0, 'R' );
			$pdf->Cell( 30, 10, $item['unit_price'], 0, 0, 'R' );
			$pdf->Cell( 30, 10, $item['unit_price'] * $item['qty'], 0, 0, 'R' );
			$pdf->Ln( 8 );
		}

		$pdf->Ln( 7 );

		$pdf->Line( $pdf->GetX(), $pdf->GetY(), 200, $pdf->GetY() );
	}

	private function render_totals( FPDF $pdf, WC_Order $order ): void {
		// Totals
		// @todo Add fees
		$currency = $order->get_currency();
		$delivery_fee = $order->get_shipping_total();

		$total_raw = wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $currency ) ) );
		$total_clean = html_entity_decode( $total_raw, ENT_QUOTES, 'UTF-8' );
		$total_for_pdf = iconv( 'UTF-8', 'CP1252//IGNORE', $total_clean );

		$shipping_price_raw = wp_strip_all_tags( wc_price( $delivery_fee, array( 'currency' => $currency ) ) );
		$shipping_price_clean = html_entity_decode( $shipping_price_raw, ENT_QUOTES, 'UTF-8' );
		$shipping_price_for_pdf = iconv( 'UTF-8', 'CP1252//IGNORE', $shipping_price_clean );

		if ( $delivery_fee > 0 ) {
			$pdf->Cell( 130 );
			$pdf->Cell( 30, 10, 'Shipping:', 0, 0, 'R' );
			$pdf->Cell( 30, 10, $shipping_price_for_pdf, 0, 0, 'R' );
			$pdf->Ln( 8 );
		}

		$pdf->Cell( 130 );
		$pdf->SetFont( 'helvetica', 'B', 10 );
		$pdf->Cell( 30, 10, 'Total:', 0, 0, 'R' );
		$pdf->Cell( 30, 10, $total_for_pdf, 0, 0, 'R' );
		$pdf->Ln( 12 );

		$pdf->SetFont( 'helvetica', 'B', 10 );
		$pdf->Cell( 40, 10, 'Payment Method:' );
		$pdf->SetFont( 'helvetica', '', 10 );
		$pdf->Cell( 30, 10, $order->get_payment_method_title() );
		$pdf->Ln( 8 );

		if ( $delivery_fee > 0 ) {
			$pdf->SetFont( 'helvetica', 'B', 10 );
			$pdf->Cell( 40, 10, 'Shipping Method:' );
			$pdf->SetFont( 'helvetica', '', 10 );
			$pdf->Cell( 30, 10, $order->get_shipping_method() );
		}
	}

	/**
	 * @param \FPDF $pdf
	 * @param string $comment
	 * @return void
	 */
	private function render_comment( FPDF $pdf, string $comment ): void {
		if ( ! empty( $comment ) ) {
			$pdf->Ln( 8 );
			$pdf->SetFont( 'helvetica', 'B', 10 );
			$pdf->Cell( 40, 10, 'Comment:' );
			$pdf->SetFont( 'helvetica', '', 10 );
			$pdf->Cell( 30, 10, $comment );
		}
	}
}
