<?php

use Payever\ExternalIntegration\Core\Authorization\Token as CoreToken;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class WC_Payever_Token extends CoreToken
{
}