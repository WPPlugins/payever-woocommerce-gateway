<?php

/**
 * Class OauthToken
 */
class OauthToken
{
    /**
     * How long refresh_token should be considered valid
     */
    const REFRESH_TOKEN_LIFETIME = 1209000;

    /**
     * Treat access_token as already expired if it will expire in less than N seconds.
     * This will save us from errors caused by heavy network latency and other delay factors.
     */
    const EXPIRES_IN_THRESHOLD = 30;

    /** @var string */
    protected $access_token;

    /** @var int timestamp */
    protected $expires_in;

    /** @var string */
    protected $token_type;

    /** @var string */
    protected $scope;

    /** @var string */
    protected $refresh_token;

    /** @var string */
    protected $hash;

    /** @var int timestamp */
    protected $created_at;

    /** @var int timestamp */
    protected $updated_at;

    /**
     * @param $data
     * @return $this
     */
    public function setData($data)
    {
        foreach ($data as $key => $value) {
            $this->{$key} = $value;
        }

        return $this;
    }

    /**
     * @return $this
     */
    private function unsetData()
    {
        foreach ($this as $key => $value) {
            $this->{$key} = null;
        }

        return $this;
    }

    /**
     * @param $params
     * @return string
     */
    public function getParamsHash($params)
    {
        return md5(json_encode($params));
    }

    /**
     * @return string
     */
    public function getHash()
    {
        return $this->hash;
    }

    /**
     * @param string $hash
     * @return self
     */
    public function setHash($hash)
    {
        $this->hash = $hash;
        return $this;
    }

    /**
     * @return string
     */
    public function getAccessToken()
    {
        return $this->access_token;
    }

    /**
     * @param string $access_token
     * @return self
     */
    public function setAccessToken($access_token)
    {
        $this->access_token = $access_token;
        return $this;
    }

    /**
     * @return string
     */
    public function getRefreshToken()
    {
        return $this->refresh_token;
    }

    /**
     * @param string $refreshToken
     * @return self
     */
    public function setRefreshToken($refreshToken)
    {
        $this->refresh_token = $refreshToken;
        return $this;
    }

    /**
     * @return int
     */
    public function getExpiresIn()
    {
        return $this->expires_in;
    }

    /**
     * @param int $expiresIn
     * @return self
     */
    public function setExpiresIn($expiresIn)
    {
        $this->expires_in = (int) $expiresIn;
        return $this;
    }


    /**
     * @param $created_at
     * @return $this
     */
    private function setCreatedAt($created_at)
    {
        $this->created_at = $created_at;
        return $this;
    }

    /**
     * @return int
     */
    private function getCreatedAt()
    {
        return $this->created_at;
    }

    /**
     * @param $updated_at
     * @return $this
     */
    private function setUpdatedAt($updated_at)
    {
        $this->updated_at = $updated_at;
        return $this;
    }

    /**
     * @return int
     */
    private function getUpdatedAt()
    {
        return $this->updated_at;
    }

    /**
     * @return bool
     */
    public function isExpired()
    {
        /**
         * Prevent attempts to refresh empty token
         */
        if (!$this->getHash()) {
            return false;
        }

        $updatedAt = $this->getUpdatedAt();
        $expiresIn = $this->getExpiresIn();
        $current = current_time('timestamp', 1);

        if ($updatedAt && $expiresIn) {
            $expiresIn -= static::EXPIRES_IN_THRESHOLD;
            return ($current - $updatedAt) >= $expiresIn;
        }

        return true;
    }

    /**
     * Check if refresh_token is still valid
     *
     * @return bool
     */
    public function canRefresh()
    {
        $updatedAt = $this->getUpdatedAt();
        $current = current_time('timestamp', 1);

        if ($updatedAt) {
            return ($current - $updatedAt) < static::REFRESH_TOKEN_LIFETIME;
        }

        return false;
    }

    /**
     * @return void
     */
    protected function _beforeSave()
    {
        /**
         * Set date in Wordpress's timezone to avoid issues when DB timezone is different
         */
        $dateVal = current_time('timestamp',1);

        if (!$this->getCreatedAt()) {
            $this->setCreatedAt($dateVal);
        }

        $this->setUpdatedAt($dateVal);
    }

    /**
     * @return void
     */
    public function save()
    {
        $this->_beforeSave();
        $config = $this->getTokenStorage();
        $config[$this->getHash()] = $this->toArray();

        update_option( 'payever_oauth_token', json_encode($config) );
    }

    /**
     * @param $hash
     * @return self
     */
    public function load($hash)
    {
        $config = $this->getTokenStorage();

        if (isset($config[$hash])) {
            $this->setData($config[$hash]);
            return $this;
        }

        return $this;
    }

    /**
     * Forget this token
     * @return void
     */
    public function delete()
    {
        if ($this->getHash()) {
            $config = $this->getTokenStorage();
            unset($config[$this->getHash()]);
            update_option( 'payever_oauth_token', $config );
            $this->unsetData();
        }
    }

    /**
     * @return array|mixed
     */
    private function getTokenStorage()
    {
        return get_option( 'payever_oauth_token' ) ? (array) json_decode(get_option( 'payever_oauth_token', true)) : array();
}

    /**
     * @return array
     */
    public function toArray()
    {
        return array(
            'hash' => $this->getHash(),
            'access_token' => $this->getAccessToken(),
            'refresh_token' => $this->getRefreshToken(),
            'expires_in' => $this->getExpiresIn(),
            'created_at' => $this->getCreatedAt(),
            'updated_at' => $this->getUpdatedAt(),
        );
    }
}

