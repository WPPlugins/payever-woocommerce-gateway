<?php

use Payever\ExternalIntegration\Core\ChannelSet;
use Payever\ExternalIntegration\Payments\Configuration as PaymentsConfiguration;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class WC_Payever_Configuration extends PaymentsConfiguration
{
    const SANDBOX_URL_CONFIG_KEY = 'payeverSandboxUrl';

    /**
     * {@inheritdoc}
     */
    public function load()
    {
        $this
            ->setChannelSet( ChannelSet::CHANNEL_WOOCOMMERCE )
            ->setApiMode( $this->getEnvironment( get_option( 'payever_environment' ) ) )
            ->setClientId( get_option( 'payever_client_id' ) )
            ->setClientSecret( get_option( 'payever_client_secrect' ) )
            ->setDebugMode( get_option( 'payever_debug_log' ) == 'yes' ? true : false )
            ->setSlug( get_option( 'payever_slug' ) )
            ->setSandboxUrl( get_option( self::SANDBOX_URL_CONFIG_KEY ) )
        ;
    }

    public function reset($apiKeys)
    {
        $this
            ->setApiMode( $this->getEnvironment( $apiKeys( 'payever_environment' ) ) )
            ->setClientId( $apiKeys( 'payever_client_id' ) )
            ->setClientSecret( $apiKeys( 'payever_client_secrect' ) )
            ->setSlug( $apiKeys( 'payever_slug' ) )
        ;
    }

    /**
     * @param $mode
     * @return int
     */
    private function getEnvironment($mode)
    {
        switch ($mode) {
            case 0:
                $environment = self::MODE_LIVE;
                break;
            case 1:
                $environment = self::MODE_SANDBOX;
                break;
        } // End switch().

        return $environment;
    }
}