<?php

use Payever\ExternalIntegration\Core\Base\IToken;
use Payever\ExternalIntegration\Core\Authorization\TokenList as CoreTokenList;
use WC_Payever_Token as Token;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class WC_Payever_TokenList extends CoreTokenList
{
    /**
     * {@inheritdoc}
     */
    public function load()
    {
        $savedTokens = $this->getTokenStorage();

        foreach ($savedTokens as $name => $token) {
            $this->add(
                $name,
                $this->create()->load($token)
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function save()
    {
        $savedTokens = array();

        /** @var PluginToken $token */
        foreach ($this->getAll() as $name => $token) {
            $savedTokens[$name] = $token->getParams();
        }

        update_option( 'payever_oauth_token', json_encode($savedTokens) );
    }

    /**
     * Returns new Token
     *
     * @return IToken
     *
     * @throws \Exception
     */
    public function create()
    {
        return new Token();
    }

    /**
     * @return array|mixed
     */
    private function getTokenStorage()
    {
        return get_option( 'payever_oauth_token' ) ? (array) json_decode(get_option( 'payever_oauth_token', true)) : array();
    }
}
