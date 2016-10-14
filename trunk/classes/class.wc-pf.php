<?php

if( !class_exists( 'WC_Payever_Fees' ) ) :
class WC_Payever_Fees {
    /**
     * @var string
     */
    public $version;
    /**
     * @var string
     */
    public $suffix;

    /**
     * @var string
     */
    public $plugin_url;

    /**
     * @var string
     */
    public $plugin_path;

    /**
     * @var object
     */
    public $current_gateway;

    /**
     * @var double
     */
    public $current_extra_charge_amount;

    /**
     * Constructor
     *
     * @param string $id Order id
     */
    public function __construct() {
        $this->version                              = '1.5';
        $this->suffix                               = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
        $this->plugin_url                           = $this->plugin_url();
        $this->plugin_path                          = $this->plugin_path();
        $this->current_gateway                      = null;
        $this->current_extra_charge_amount          = 0;

        //Load plugin languages
        load_plugin_textdomain( 'wc-payever', false, dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/i18n/' );

        //Hooks & Filters
        add_action( 'woocommerce_cart_calculate_fees',          array( $this, 'calculate_order_totals' ) );
        add_action( 'wp_enqueue_scripts' ,                      array( $this, 'enqueue_scripts_frontend' ) );

    }

    public function enqueue_scripts_frontend() {
        $min = !defined( 'SCRIPT_DEBUG' ) || !SCRIPT_DEBUG  ? '.min' : '';

        if( !is_checkout() ) { return; }

        wp_enqueue_script( 'wc-pf-checkout', $this->plugin_url . '/assets/js/checkout' . $min . '.js', array( 'jquery' ), $this->version, true );
    }
    /**
     * Add extra charge to cart totals
     *
     * @param double $totals
     * return double
     */
    public function calculate_order_totals( $cart ) {
        if( !defined( 'WOOCOMMERCE_CHECKOUT' ) ) { return; }

        $current_gateway    = WC()->session->chosen_payment_method;
        $subtotal           = $cart->cart_contents_total;
        $shipping           = $cart->shipping_total;
        $total              = $subtotal + $shipping;

        $this->current_gateway          = $current_gateway; //Note: this is an object

        //Add charges to cart totals
        if( !empty( $current_gateway ) ) {

            $extra_charge_name              = 'payever Fee';
            $paymentData = get_option( 'woocommerce_'.$current_gateway.'_settings' );
            if(strpos($current_gateway, 'payever_') !== false && $paymentData['accept_fee'] == "yes") {
                $paymentData = get_option( 'woocommerce_'.$current_gateway.'_settings' );
                $fee = $paymentData['fee'];
                $variable_fee = $paymentData['variable_fee'];
                $extra_charge_amount            = $total*$variable_fee/100 + $fee;
            } else {
                $extra_charge_amount            = 0;
            }

            $taxable    = false;

            $extra_charge_amount        = apply_filters( 'woocommerce_wc_pf_' . $current_gateway . '_amount' , $extra_charge_amount , $subtotal , $current_gateway );
            $do_apply                   = $extra_charge_amount != 0;
            $do_apply                   = apply_filters( 'woocommerce_wc_pf_apply' , $do_apply , $extra_charge_amount , $subtotal , $current_gateway );
            $do_apply                   = apply_filters( 'woocommerce_wc_pf_apply_for_' . $current_gateway , $do_apply , $extra_charge_amount , $subtotal , $current_gateway );

            if ( $do_apply ) {

                $already_exists = false;
                $fees           = $cart->get_fees();
                for( $i = 0; $i < count( $fees ); $i++ ) {
                    if( $fees[$i]->id == 'payment-method-fee' ) {
                        $already_exists = true;
                        $fee_id = $i;
                    }
                }

                if( !$already_exists ) {
                    $cart->add_fee( $extra_charge_name, $extra_charge_amount, $taxable );
                } else {
                    $fees[$fee_id]->amount = $extra_charge_amount;
                }
            }

            $this->current_extra_charge_amount = $extra_charge_amount;

        }
    }

    /**
     * Get the plugin url.
     *
     * @return string
     */
    public function plugin_url() {
        if ( $this->plugin_url ) return $this->plugin_url;
        return $this->plugin_url = untrailingslashit( plugins_url( '/', dirname( __FILE__ ) ) );
    }


    /**
     * Get the plugin path.
     *
     * @return string
     */
    public function plugin_path() {
        if ( $this->plugin_path ) return $this->plugin_path;

        return $this->plugin_path = untrailingslashit( dirname( plugin_dir_path( __FILE__ ) ) );
    }
}
endif;
