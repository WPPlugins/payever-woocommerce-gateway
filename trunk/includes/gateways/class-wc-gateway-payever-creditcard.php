<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class WC_Gateway_Payever_Creditcard extends Payever_Payment_Gateway {
    var $id = 'payever_stripe';
}

?>