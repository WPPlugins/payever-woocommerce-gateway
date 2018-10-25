<?php

use Payever\ExternalIntegration\Core\Http\CurlClient;
use Payever\ExternalIntegration\Core\Http\Request;
use Payever\ExternalIntegration\Core\Http\Response;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class WC_Payever_Api_Client extends CurlClient
{
    /**
     * @param Request $request
     *
     * @return Response
     *
     * @throws \Exception
     */
    public function execute($request)
    {
        try {
            return parent::execute($request);
        } catch (\Exception $exception) {
            /**
             * Reset tokens in case some of them caused this error
             */
            WC_Payever_Api::getInstance()->getTokens()->clear()->save();
            throw $this->humanizeExceptionMessage($exception);
        }
    }

    /**
     * @param \Exception $exception
     *
     * @return \Exception
     */
    private function humanizeExceptionMessage(Exception $exception)
    {
        $content = $exception->getMessage();

        if (($data = json_decode($content, true)) && isset($data['error_description'])) {
            $exception = new \Exception($data['error_description'], $exception->getCode(), $exception);
        }

        return $exception;
    }
}
