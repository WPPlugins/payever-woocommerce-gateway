<?php
/**
 * Class ApiClientRegistry
 */
class ApiClientRegistry
{

    /** @var array */
    private static $apiClients = array();


    /**
     * @var null
     */
    private static $currentApiClient = null;

    /**
     * ApiClientRegistry constructor.
     */
    private function __construct()
    {
    }

    /**
     * @param $key
     * @return mixed|null
     */
    private static function getClient($key)
    {
        return isset(static::$apiClients[$key]) ? static::$apiClients[$key] : null;
    }

    /**
     * @param $key
     * @param $val
     */
    private static function setClient($key, $val)
    {
        static::$apiClients[$key] = $val;
    }

    /**
     * @param $apiKeys
     * @return mixed|null|payeverApi
     */
    public static function load()
    {
        if (static::$currentApiClient) {
            return static::$currentApiClient;
        }

        $apiKeys = array(
            'payever_environment'=> get_option('payever_environment'),
            'payever_client_secrect' => get_option('payever_client_secrect'),
            'payever_client_id' => get_option('payever_client_id'),
            'payever_slug' => get_option('payever_slug')
        );

        static::$currentApiClient = static::getClient($apiKeys['payever_client_id']);
        if (!static::$currentApiClient) {
            static::$currentApiClient = payeverApi::init($apiKeys);
            static::setClient($apiKeys['payever_client_id'], static::$currentApiClient);
        }

        return static::$currentApiClient;
    }

    public static function reset($apiKeys)
    {
        static::$currentApiClient = payeverApi::init($apiKeys);
        ApiClientRegistry::setClient($apiKeys['payever_client_id'], static::$currentApiClient);
    }
}
