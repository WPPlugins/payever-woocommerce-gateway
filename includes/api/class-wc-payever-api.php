<?php

use \Payever\ExternalIntegration\Payments\Api as PaymentsApi;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class  WC_Payever_Api extends PaymentsApi
{
    protected function loadConfiguration()
    {
        $this->configuration = new WC_Payever_Configuration();
        $this
            ->getConfiguration()
            ->load()
        ;

        return $this;
    }

    protected function loadTokens()
    {
        $this->tokens = new WC_Payever_TokenList();
        $this
            ->getTokens()
            ->load($this->getConfiguration()->getClientId())
        ;
    }

    public function resetConfiguration()
    {

    }
}
