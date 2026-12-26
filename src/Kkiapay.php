<?php

namespace Kkiapay;

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * Created by PhpStorm.
 * User: shadai.ali
 * Date: 2019-02-24
 * Time: 02:23
 *
 * kkiapay API client
 */

class Kkiapay
{
    // Publishable Api key
    private $public_key;

    // Account Private Key
    private $private_key;

    // Account Secret
    private $secret;

    private $curl;

    private $sandbox;

    const MAX_ATTEMPTS = 3;

    /**
     * Kkiapay constructor.
     */
    public function __construct($public_key, $private_key, $secret = null, $sandbox = false, $client = null)
    {
        $this->private_key = $private_key;
        $this->public_key = $public_key;
        $this->secret = $secret;
        $this->sandbox = $sandbox;
        $this->curl = $client ?: new \GuzzleHttp\Client([
            'verify' => __DIR__ . '/../data/cacert.pem',
            'connect_timeout' => 10,
            'timeout' => 30
        ]);
    }


    public function hash($str)
    {
        if ($this->getSecret() == null) throw new \Exception("Secret key is not set");
        return urlencode(base64_encode(hash_hmac('SHA256', $str, $this->getSecret(), TRUE)));
    }

    /**
     * Status of a transaction, as known by kkiapay.
     *
     * Before delivering, always check on your server: status === "SUCCESS", the amount, that the
     * transaction belongs to your order, and that it has not already been used.
     *
     * @return object
     * @throws GuzzleException when the API cannot be reached or fails: the outcome is unknown, try again later
     */
    public function verifyTransaction($transactionId)
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->post('/api/v1/transactions/status', array("transactionId" => $transactionId));
            } catch (GuzzleException $e) {
                $response = $e instanceof RequestException ? $e->getResponse() : null;
                $clientError = $response && $response->getStatusCode() < 500;
                if ($clientError || $attempt >= self::MAX_ATTEMPTS) {
                    return $this->errorBody($e);
                }
            }
        }
    }

    /**
     * @return object
     * @throws GuzzleException when the API cannot be reached: the refund may or may not have been done
     */
    public function refundTransaction($transactionId)
    {
        try {
            return $this->post('/api/v1/transactions/revert', array("transactionId" => $transactionId));
        } catch (GuzzleException $e) {
            return $this->errorBody($e);
        }
    }

    /**
     * @return object
     * @throws GuzzleException when the API cannot be reached: the payout may or may not have been scheduled
     */
    public function setupPayout(array $options)
    {
        try {
            return $this->post('/merchant/payouts/schedule', $options, array(
                'X-PRIVATE-API-KEY' => $this->private_key,
                'X-SECRET-API-KEY' => $this->secret,
            ));
        } catch (GuzzleException $e) {
            return $this->errorBody($e);
        }
    }

    private function post($path, array $body, array $headers = array())
    {
        $response = $this->curl->request('POST', ($this->sandbox ? Constants::SANDBOX_URL : Constants::BASE_URL) . $path, array(
            'json' => $body,
            'headers' => $headers + array(
                'Accept' => 'application/json',
                'X-API-KEY' => $this->public_key,
                'X-PRIVATE-KEY' => $this->private_key,
                'X-SECRET-KEY' => $this->secret,
            )
        ));

        return json_decode((string) $response->getBody());
    }

    /**
     * The JSON error sent by the API, or the original exception if there is none.
     */
    private function errorBody(GuzzleException $e)
    {
        $response = $e instanceof RequestException ? $e->getResponse() : null;
        $body = $response ? json_decode((string) $response->getBody()) : null;
        if (is_object($body)) {
            return $body;
        }

        throw $e;
    }

    /**
     * @return mixed
     */
    public function getPublicKey()
    {
        return $this->public_key;
    }

    /**
     * @return mixed
     */
    public function getPrivateKey()
    {
        return $this->private_key;
    }

    /**
     * @return null
     */
    public function getSecret()
    {
        return $this->secret;
    }
}
