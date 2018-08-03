<?php

class payeverApi
{
    protected $_client_id;
    protected $_client_secret;
    protected $_slug;
    protected $_lastAuthenticationResponse = false;
    protected $_lastAuthenticationAccessToken = false;
    protected $_logContainer = array();
    protected $_mode;
    protected $_errors = array();
    protected $_debug;
    protected $_requests;

    const SANDBOX_MODE = 0;
    const LIVE_MODE = 1;

    const SANDBOX_URL_CONFIG_KEY = 'payeverSandboxUrl';
    const API_URL_LIVE = 'https://mein.payever.de/';
    const API_URL_SANDBOX = 'https://sandbox.payever.de/';

    const API_SUB_URL_AUTH = 'oauth/v2/token';
    const API_SUB_CREATE_PAYMENT = 'api/payment';
    const API_SUB_RETRIEVE_PAYMENT = 'api/payment';
    const API_SUB_CANCEL_PAYMENT = 'api/payment/cancel';
    const API_SUB_SHIPPING_PAYMENT = 'api/payment/shipping-goods';
    const API_SUB_REFUND_PAYMENT = 'api/payment/refund';
    const API_SUB_CURRENCY = 'api/rest/v1/currency';
    const API_SUB_LIST_PAYMENT_OPTIONS = 'api/shop';
    const API_GRAND_TYPE = 'http://www.payever.de/api/payment';
    const API_GRAND_TYPE_REFRESH_TOKEN = 'refresh_token';
    const API_SCOPE_CREATE_PAYMENT = 'API_CREATE_PAYMENT';
    const API_SCOPE_PAYMENT_INFO = 'API_PAYMENT_INFO';
    const API_SCOPE_PAYMENT_ACTIONS = 'API_PAYMENT_ACTIONS';
    const API_PAYMENT_ACTIONS = 'API_PAYMENT_ACTIONS';

    const ERROR_WRONG_CLIENT_DATA = 'API ERROR: Wrong client id or client secret';
    const ERROR_FAILED_JSON_DECODE = 'JSON DECODE ERROR: ';
    const ERROR_EMPTY_ACCESS_TOKEN = 'Empty access token ';

    const STATUS_NEW = 'STATUS_NEW';
    const STATUS_IN_PROCESS = 'STATUS_IN_PROCESS';
    const STATUS_ACCEPTED = 'STATUS_ACCEPTED';
    const STATUS_FAILED = 'STATUS_FAILED';
    const STATUS_DECLINED = 'STATUS_DECLINED';
    const STATUS_REFUNDED = 'STATUS_REFUNDED';
    const STATUS_PAID = 'STATUS_PAID';
    const STATUS_CANCELLED = 'STATUS_CANCELLED';
    const STATUS_IN_COLLECTION = 'STATUS_IN_COLLECTION';
    const STATUS_LATEPAYMENT = 'STATUS_LATEPAYMENT';
    const STATUS_SANTANDER_IN_PROCESS = 'STATUS_SANTANDER_IN_PROCESS';
    const STATUS_SANTANDER_SHOP_TEMPORARY_APPROVED = 'STATUS_SANTANDER_SHOP_TEMPORARY_APPROVED';

    const CALL_STATUS_FAILED = 'failed';

    private static $statuses = array(
        'STATUS_IN_PROCESS' => array(
            'STATUS_SANTANDER_IN_PROGRESS',
            'STATUS_SANTANDER_IN_PROCESS',
            'STATUS_SANTANDER_DEFERRED',
            'STATUS_SANTANDER_IN_DECISION',
            'STATUS_SANTANDER_DECISION_NEXT_WORKING_DAY',
            'STATUS_SANTANDER_SHOP_TEMPORARY_APPROVED',
            'STATUS_SANTANDER_APPROVED_WITH_REQUIREMENTS',
            'PENDING'
        ),
        'STATUS_ACCEPTED' => array(
            'STATUS_SANTANDER_APPROVED',
            'STATUS_SANTANDER_ACCOUNT_OPENED',
            'STATUS_INVOICE_INCOLLECTION',
            'STATUS_INVOICE_LATEPAYMENT',
            'STATUS_INVOICE_REMINDER'
        ),
        'STATUS_PAID' => '',
        'STATUS_DECLINED' => array(
            'STATUS_SANTANDER_DECLINED',
            'STATUS_SANTANDER_AUTOMATIC_DECLINE'
        ),
        'STATUS_REFUNDED' => '',
        'STATUS_FAILED' => array(
            'STATUS_SANTANDER_CANCELLED',
            'STATUS_SANTANDER_CANCELLED_ANOTHER',
            'STATUS_SANTANDER_IN_CANCELLATION'
        ),
        'STATUS_CANCELLED' => array(
            'STATUS_INVOICE_CANCELLATION'
        ),
        'STATUS_NEW' => '',
    );

    /**
     * is not allowed to call from outside to prevent from creating multiple instances,
     * to use the singleton, you have to obtain the instance from Singleton::getInstance() instead
     */
    private function __construct()
    {
    }

    /**
     * prevent the instance from being cloned (which would create a second instance of it)
     */
    private function __clone()
    {
    }

    /**
     * prevent from being unserialized (which would create a second instance of it)
     */
    private function __wakeup()
    {
    }

    /**
     * @param $apiKeys
     * @return payeverApi
     */
    public static function init($apiKeys)
    {
        $instance = new self();
        $instance->setMode($apiKeys['payever_environment']);
        $instance->setClientId($apiKeys['payever_client_id']);
        $instance->setClientSecret($apiKeys['payever_client_secrect']);
        $instance->setSlug($apiKeys['payever_slug']);
        $instance->setDebug(true);

        return $instance;
    }

    /**
     * @param $mode
     * @return int
     */
    private function getEnvironment($mode)
    {
        switch ($mode) {
            case 0:
                $environment = self::LIVE_MODE;
                break;
            case 1:
                $environment = self::SANDBOX_MODE;
                break;
        } // End switch().

        return $environment;
    }

    /**
     * @param $mode
     */
    private function setMode($mode)
    {
        $this->_mode = $this->getEnvironment($mode);
    }

    /**
     * @param $client_id
     */
    private function setClientId($client_id)
    {
        $this->_client_id = $client_id;
    }

    /**
     * @param $client_secret
     */
    private function setClientSecret($client_secret)
    {
        $this->_client_secret = $client_secret;
    }

    /**
     * @param $slug
     */
    private function setSlug($slug)
    {
        $this->_slug = $slug;
    }

    /**
     * Gets base api url
     * @return string
     */
    public function getBaseURL()
    {

        switch ($this->_mode) {
            case 0:
                return $this->getSandboxUrl();
            case 1:
                return self::API_URL_LIVE;
        }
    }

    /**
     * @return string
     */
    private function getSandboxUrl()
    {
        return !empty(get_option(self::SANDBOX_URL_CONFIG_KEY)) ? get_option(self::SANDBOX_URL_CONFIG_KEY) . '/' : self::API_URL_SANDBOX;
    }

    /**
     * @return string
     */
    public function getAuthenticationURL()
    {
        return $this->getBaseURL() . self::API_SUB_URL_AUTH;
    }

    /**
     * @return string
     */
    public function getCreatePaymentURL()
    {
        return $this->getBaseURL() . self::API_SUB_CREATE_PAYMENT;
    }

    /**
     * @param $paymentId
     * @return string
     */
    public function getRetrievePaymentURL($paymentId)
    {
        return $this->getBaseURL() . self::API_SUB_RETRIEVE_PAYMENT . '/' . $paymentId;
    }

    /**
     * @param $paymentId
     * @return string
     */
    public function getCancelPaymentURL($paymentId)
    {
        return $this->getBaseURL() . self::API_SUB_CANCEL_PAYMENT . '/' . $paymentId;
    }

    /**
     * @param $paymentId
     * @return string
     */
    public function getShippingPaymentURL($paymentId)
    {
        return $this->getBaseURL() . self::API_SUB_SHIPPING_PAYMENT . '/' . $paymentId;
    }

    /**
     * @param $paymentId
     * @return string
     */
    public function getRefundPaymentURL($paymentId)
    {
        return $this->getBaseURL() . self::API_SUB_REFUND_PAYMENT . '/' . $paymentId;
    }

    /**
     * @param $channel
     * @param string $params
     * @return string
     */
    public function getListPaymentOptionsURL($channel, $params = '')
    {
        return $this->getBaseURL() . self::API_SUB_LIST_PAYMENT_OPTIONS . '/' . $this->_slug . '/' . 'payment-options' . '/' . $channel . $params;
    }

    /**
     * @param string $lang
     * @return string
     */
    public function getCurrenciesURL($lang = '')
    {
        return $this->getBaseURL() . self::API_SUB_CURRENCY . (empty($lang) ? '' : '?_locale=' . $lang);
    }

    /**
     * @param $stringJson
     * @return bool|mixed
     */
    public function jsonSaveDecode($stringJson)
    {
        $ret = json_decode($stringJson);

        if (function_exists('json_last_error')) {
            if (json_last_error() != JSON_ERROR_NONE) {
                $this->addError(self::ERROR_FAILED_JSON_DECODE . ' ' . json_last_error());
            }
        }

        if (!empty($ret)) {
            return $ret;
        } else {
            return false;
        }
    }

    /**
     * @return array
     */
    public function getErrors()
    {
        return $this->_errors;
    }

    /**
     * @param $error
     * @return $this
     */
    public function addError($error)
    {
        $this->_errors[] = $error;
        return $this;
    }

    /**
     * @param bool|true $debug_mode
     * @return $this
     */
    public function setDebug($debug_mode = true)
    {
        $this->_debug = $debug_mode;

        return $this;
    }

    /**
     * @param $request
     * @param $key
     * @return $this
     */
    public function addRequest($request, $key)
    {
        if ($this->_debug) {
            $this->_requests[$key] = $request;
        }

        return $this;
    }

    /**
     * @return mixed
     */
    public function getRequests()
    {
        return $this->_requests;
    }

    /**
     * @param $message
     */
    protected function addApiLog($message)
    {
        $this->_logContainer[] = $message;
    }

    /**
     * @return array
     */
    public function getApiLogs()
    {
        return $this->_logContainer;
    }

    /**
     * @param $url
     * @param array $postData
     * @param null $scope
     * @param bool|true $validate
     * @return bool|mixed
     */
    public function execCurl($url, $postData = array(), $scope = null, $validate = true)
    {
        $ch = curl_init();
        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        curl_setopt($ch, CURLOPT_URL, $url);

        $headers = array();
        if ($scope) {
            $headers[] = 'Authorization: Bearer ' . $this->getAuthToken($scope)->getAccessToken();
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        curl_setopt($ch, CURLOPT_HEADER, 0);
        if (count($postData)) {
            curl_setopt($ch, CURLOPT_POST, count($postData));
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, 1.1);

        $responseJSON = curl_exec($ch);

        if (curl_getinfo($ch, CURLINFO_HTTP_CODE) >= 400) {
            /**
             * Delete current token in case it caused this error
             */
            $this->loadOauthToken($scope)->delete();
        }

        if (curl_errno($ch)) {
            $this->addError(curl_error($ch));
        }

        curl_close($ch);

        $response = $this->jsonSaveDecode($responseJSON);
        if ($validate) {
            return $this->validateCurlResponse($response) ? $response : false;
        } else {
            return $response;
        }

    }

    /**
     * @param $response
     * @return bool
     */
    protected function validateCurlResponse($response)
    {
        if (is_object($response)) {
            if (!empty($response->call->status) && $response->call->status == self::CALL_STATUS_FAILED) {
                $this->addError($response->call->message);
                return false;
            } elseif (!empty($response->error)) {
                $this->addError($response->error . ' : ' . $response->error_description);
                return false;
            } else {
                return true;
            }
        } else {
            return false;
        }
    }

    /**
     * @param $scope
     * @param array $postData
     * @return OauthToken
     */
    protected function loadOauthToken($scope, $postData = array())
    {
        if (empty($postData)) {
            $postData = $this->getAuthenticationParams($scope);
        }

        $token = new OauthToken();
        $hash = $token->getParamsHash($postData);
        if ($token->getHash() !== $hash) {
            $token->load($hash);
        }

        return $token;
    }

    /**
     * @param $scope
     * @return array
     */
    protected function getAuthenticationParams($scope)
    {
        return array(
            'client_id' => $this->_client_id,
            'client_secret' => $this->_client_secret,
            'grant_type' => "http://www.payever.de/api/payment",
            'scope' => $scope
        );
    }

    /**
     * @param $scope
     * @return OauthToken
     */
    public function getAuthToken($scope = self::API_CREATE_PAYMENT)
    {
        $url = $this->getAuthenticationURL();
        $postData = $this->getAuthenticationParams($scope);

        $token = $this->loadOauthToken($scope, $postData);
        $hash = $token->getParamsHash($postData);
        $needRequest = !$token->getHash() || $token->isExpired();
        if ($needRequest) {
            if ($token->isExpired() && $token->canRefresh()) {
                $postData = array_merge(
                    $postData,
                    array(
                        'grant_type' => self::API_GRAND_TYPE_REFRESH_TOKEN,
                        'refresh_token' => $token->getRefreshToken(),
                    )
                );
            }

            $this->addApiLog('Authentication request: ' . print_r($postData, true));
            $response = $this->execCurl($url, $postData);

            if ($response) {
                $this->addApiLog('Authentication response: ' . print_r($response, true));
                $token->setData($response)
                    ->setHash($hash)
                    ->save();

            } elseif (empty($this->_errors)) {
                $this->addError('Authentication failed');
            }
        }

        return $token;
    }

    /**
     * @param $orderData
     * @return bool|mixed
     */
    public function createPaymentRequest($orderData)
    {
        $url = $this->getCreatePaymentURL();
        $orderData['cart'] = json_encode($orderData['cart']);

        $this->addApiLog('Create payment api url: ' . $url);
        $this->addApiLog('Create payment request: ' . print_r($orderData, true));

        $response = $this->execCurl($url, $orderData, static::API_SCOPE_CREATE_PAYMENT);
        $this->addApiLog('Create payment response: ' . print_r($response, true));
        return $response;
    }

    /**
     * @param $paymentId
     * @return bool|mixed
     */
    public function retrievePayment($paymentId)
    {
        $url = $this->getRetrievePaymentURL($paymentId);

        $this->addApiLog('The retrieve payment url:' . $url);
        $response = $this->execCurl($url, array(), self::API_SCOPE_PAYMENT_INFO);
        $this->addApiLog('The retrieve payment response: ' . print_r($response, true));
        return $response;
    }

    /**
     * @param $paymentId
     * @param $amountArray
     * @return bool|mixed
     */
    public function refundPayment($paymentId, $amountArray)
    {
        $url = $this->getRefundPaymentURL($paymentId);

        $this->addApiLog('The refund payment url:' . $url);
        $this->addApiLog('The refund payment amount: ' . print_r($amountArray, true));
        $response = $this->execCurl($url, $amountArray, static::API_SCOPE_CREATE_PAYMENT);
        $this->addApiLog('The refund payment response: ' . print_r($response, true));
        return $response;
    }

    /**
     * @param $channel
     * @param string $lang
     * @return bool|mixed
     */
    public function getListPaymentOptions($channel, $lang = '')
    {
        $url = $this->getListPaymentOptionsURL($channel, $lang);
        $this->addApiLog('List Payment Options url:' . $url);
        $response = $this->execCurl($url);
        $this->addApiLog('List Payment Options response: ' . print_r($response, true));

        return $response;
    }

    /**
     * @param string $lang
     * @return bool|mixed
     */
    public function getCurrencies($lang = '')
    {
        $url = $this->getCurrenciesURL($lang);

        $this->addApiLog('getCurrencies url: ' . $url);
        $response = $this->execCurl($url, array(), null, false);
        $this->addApiLog('getCurrencies response: ' . print_r($response, true));
        return $response;
    }

    /**
     * @param $response_status
     * @return bool|int|string
     */
    public function getPayeverStatus($response_status)
    {
        $statuses_array = self::$statuses;

        foreach ($statuses_array as $key => $status) {
            if ($key === $response_status || (is_array($status) && in_array($response_status, $status))) {
                return $key;
            }
        }

        return false;
    }

    /**
     * @param $paymentId
     * @return bool|mixed
     */
    public function cancelPaymentRequest($paymentId)
    {
        $url = $this->getCancelPaymentURL($paymentId);
        $cancelData['access_token'] = $this->_lastAuthenticationAccessToken;
        $this->addApiLog('Cancel payment url:' . $url);
        $response = $this->execCurl($url, $cancelData, self::API_SCOPE_PAYMENT_ACTIONS);
        $this->addApiLog('Cancel payment response: ' . print_r($response, true));
        return $response;
    }

    /**
     * @param $params
     * @return bool|mixed
     */
    public function shippingPaymentRequest($params)
    {
        $url = $this->getShippingPaymentURL($params['paymentId']);
        $this->addApiLog('Shipping goods payment url:' . $url);
        $this->addApiLog('Shipping goods payment request: ' . print_r($params['shipping'], true));
        $response = $this->execCurl($url, $params['shipping'], self::API_SCOPE_PAYMENT_ACTIONS);
        $this->addApiLog('Shipping goods payment response: ' . print_r($response, true));
        return $response;
    }
}