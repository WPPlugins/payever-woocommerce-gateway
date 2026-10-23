<?php

defined( 'ABSPATH' ) || exit;

/** @var WC_Order $order */
/** @var int $order_id */
?>
<div class="wc-order-data-row wc-order-data-row-toggle wc-payever-settle wc-payever-action" style="display: none;">
	<div class="payment-actions">
		<span id="settle-spinner" class="spinner" style="float:none;"></span>
		<button type="button" id="payever-settle-action" class="button button-primary" data-order-id="<?php echo esc_attr( $order_id ); ?>">
			<?php esc_html_e( 'Settle', 'payever-woocommerce-gateway' ); ?>
		</button>
		<button type="button" class="button cancel-action">
			<?php esc_html_e( 'Cancel', 'payever-woocommerce-gateway' ); ?>
		</button>
		<div class="clear"></div>
	</div>
</div>
