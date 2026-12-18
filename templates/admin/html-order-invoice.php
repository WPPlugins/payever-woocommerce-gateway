<?php

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to the including method's scope.

/** @var WC_Order $order */
/** @var int $order_id */
/** @var float $total_invoiced */
/** @var float $available_invoice */
$currency = $order->get_currency();
$allowed_tags = array(
	'span' => array(),
	'bdi'  => array(),
);
?>
<div class="wc-order-data-row wc-order-data-row-toggle wc-payever-invoice wc-payever-action" style="display: none;">
	<div class="wc-order-totals payever-order-totals">
		<div class="wc-order-row">
			<span class="label">
				<?php esc_html_e( 'Amount already invoiced', 'payever-woocommerce-gateway' ); ?>:
			</span>
			<span class="total">
				<?php echo wp_kses( wc_price( $total_invoiced, array( 'currency' => $currency ) ), $allowed_tags ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
		</div>
		<div class="wc-order-row">
			<span class="label">
				<label for="invoice_amount">
					<?php esc_html_e( 'Amount of partial payment', 'payever-woocommerce-gateway' ); ?>:
				</label>
			</span>
			<span class="total">
				<input type="number"
					min="0"
					max="<?php echo esc_attr( $available_invoice ); ?>"
					step="<?php echo esc_attr( 1 / pow( 10, wc_get_price_decimals() ) ); ?>"
					id="invoice_amount"
					name="invoice_amount"
					value="<?php echo esc_attr( $available_invoice ); ?>"/>
			</span>
		</div>
	</div>
	<div class="clear"></div>
	<div class="payment-actions">
		<span id="invoice-spinner" class="spinner" style="float:none;"></span>
		<button type="button" id="payever-invoice-action" class="button button-primary" data-order-id="<?php echo esc_attr( $order_id ); ?>">
			<?php esc_html_e( 'Register part payment', 'payever-woocommerce-gateway' ); ?>
		</button>
		<button type="button" class="button cancel-action">
			<?php esc_html_e( 'Cancel', 'payever-woocommerce-gateway' ); ?>
		</button>
		<div class="clear"></div>
	</div>
</div>

