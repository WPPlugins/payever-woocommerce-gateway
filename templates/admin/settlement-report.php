<?php

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to the including method's scope.

/** @var array $payment_methods */
/** @var string $default_payment_method */
/** @var string $date_from */
/** @var string $date_to */
?>
<h2><?php esc_html_e( 'Settlement Report', 'payever-woocommerce-gateway' ); ?></h2>

<form>
	<label for="date-from"><?php esc_html_e( 'Date From', 'payever-woocommerce-gateway' ); ?></label>
	<input type="text" id="date-from" name="date-from" value="<?php echo esc_attr( $date_from ); ?>">
	<label for="date-to"><?php esc_html_e( 'Date To', 'payever-woocommerce-gateway' ); ?></label>
	<input type="text" id="date-to" name="date-to" value="<?php echo esc_attr( $date_to ); ?>">
	<label for="operations"><?php esc_html_e( 'Operations', 'payever-woocommerce-gateway' ); ?></label>
	<select id="operations" name="operations">
		<option selected value=""><?php esc_html_e( 'All', 'payever-woocommerce-gateway' ); ?></option>
		<option value="paid"><?php esc_html_e( 'Paid', 'payever-woocommerce-gateway' ); ?></option>
		<option value="refund"><?php esc_html_e( 'Refund', 'payever-woocommerce-gateway' ); ?></option>
		<option value="cancel"><?php esc_html_e( 'Cancel', 'payever-woocommerce-gateway' ); ?></option>
	</select>
	<label for="payment_method"><?php esc_html_e( 'Payment method', 'payever-woocommerce-gateway' ); ?></label>
	<select id="payment_method" name="payment_method">
		<?php foreach ( $payment_methods as $code => $title ) : ?>
			<option value="<?php echo esc_attr( $code ); ?>" <?php echo selected( $code, $default_payment_method ); ?> >
				<?php echo esc_attr( $title ); ?>
			</option>
		<?php endforeach; ?>
	</select>
	<button type="button" id="generate-report"><?php esc_html_e( 'Generate Report', 'payever-woocommerce-gateway' ); ?></button>
</form>

<table id="jqGrid"></table>
<div id="jqGridPager"></div>

<br/>
<button type="button" class="export pdf" id="export-pdf"><?php esc_html_e( 'Export PDF', 'payever-woocommerce-gateway' ); ?></button>
<button type="button" class="export csv" id="export-csv"><?php esc_html_e( 'Export CSV', 'payever-woocommerce-gateway' ); ?></button>
<button type="button" class="export xlsx" id="export-xlsx"><?php esc_html_e( 'Export XLSX', 'payever-woocommerce-gateway' ); ?></button>

