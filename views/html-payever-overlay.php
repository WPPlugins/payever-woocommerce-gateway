<?php
$product = get_product(get_the_ID());
$global_settings = wc_payever_global_configurations();

$methods = array();
$methods['paymill_directdebit'] = 'WC_Gateway_Payever_Directdebit';
$methods['sofort'] = 'WC_Gateway_Payever_Sofortuberweis';
$methods['paymill_creditcard'] = 'WC_Gateway_Payever_Paymillkreditkarte';
$methods['santander_installment'] = 'WC_Gateway_Payever_Santanderinstallment';
$methods['santander_installment_no'] = 'WC_Gateway_Payever_Santanderinstallment_No';
$methods['santander_installment_dk'] = 'WC_Gateway_Payever_Santanderinstallment_Dk';
$methods['santander_installment_se'] = 'WC_Gateway_Payever_Santanderinstallment_Se';
$methods['santander_invoice_no'] = 'WC_Gateway_Payever_Santanderinvoice';
$methods['paypal'] = 'WC_Gateway_Payever_Paypal';
$methods['invoice'] = 'WC_Gateway_Payever_Invoice';
$methods['stripe'] = 'WC_Gateway_Payever_Creditcard';
$methods['payex_faktura'] = 'WC_Gateway_Payever_Payex_Faktura';
$methods['payex_creditcard'] = 'WC_Gateway_Payever_Payex_Creditcard';

$callback_base_url = WC()->api_request_url(strtolower($methods[$global_settings['installment_slug']]));
$callback_base_url .= strpos($callback_base_url, "?") ? '&' : '?';
$return_url = $callback_base_url . 'type=express';
$notice_url = $callback_base_url . 'type=notice&paymentId=--PAYMENT-ID--';
$info_url = $callback_base_url;

?>

<?php if ($global_settings['active_overlay'] == 'yes') : ?>
    <script>
        function initPayeverData() {
            window.payeverData = [];
            var name = '<?php echo $product->get_title(); ?>';
            window.payeverData['currency'] = '<?php echo get_woocommerce_currency(); ?>';
            window.payeverData['amount'] = '<?php echo $product->get_price_including_tax(); ?>';
            var code = { id : '<?php echo $product->id; ?>', product_type: 'other' }
            code = JSON.stringify(code);
            <?php if( $product->is_type( 'variable' ) ): ?>
                var id = document.getElementsByName("variation_id")[0].value;
                //alert(id.length);
                if(id.length) {
                    var variations = {};
                    <?php foreach($product->get_available_variations() as $variation): ?>
                    variations['<?php echo $variation['variation_id'] ?>'] = {
                        display_price: <?php echo $variation['display_price'] ?>,
                        attributes: {
                            <?php foreach($variation['attributes'] as $key => $attribute): ?>
                            <?php echo $key; ?>: '<?php echo $attribute ?>',
                            <?php endforeach; ?>
                        }
                    };
                   <?php endforeach; ?>
                   var code = { id : '<?php echo $product->id; ?>', attributes : variations[id].attributes, variation_id: id, product_type: 'variable' }
                   window.payeverData['amount'] = variations[id].display_price;

                   var attributes = [];
                   var attrs = variations[id].attributes;
                   for(var attrkey in attrs) {
                       attributes.push(attrs[attrkey]);
                   }

                   name += ' ('+ attributes.join(', ') +')';
                   code = JSON.stringify(code);
                } else {
                   window.payeverData['amount'] = '';
                   code = '';
                }
            <?php endif; ?>
            window.payeverData['item'] = name;
            window.payeverData['code'] = code;
        }
    </script>
    <div id="payever-activator-div"></div>
    <div id="payever-content-div" data-business="<?php echo $global_settings['slug']; ?>"
         data-channel-set-id="<?php echo $global_settings['shop_id']; ?>"
         data-payment-option="<?php echo $global_settings['installment_slug']; ?>"></div>
    <script
        src="<?php echo $global_settings['payever_url']; ?>shop/<?php echo $global_settings['slug']; ?>/<?php echo $global_settings['shop_id']; ?>/<?php echo $global_settings['installment_slug']; ?>/embed.min.js?return_url=<?php echo urlencode($return_url); ?>&info_url=<?php echo urlencode($info_url); ?>&notice_url=<?php echo urlencode($notice_url); ?>"></script>
<?php endif; ?>