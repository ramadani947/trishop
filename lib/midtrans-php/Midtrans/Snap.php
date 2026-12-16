<?php

namespace Midtrans;

/**
 * Methods for creating and retrieving Snap transactions.
 */
class Snap
{
    /**
     * Create a Snap transaction and return the API response object.
     *
     * @param mixed[] $params Transaction options
     * @return mixed
     * @throws \Exception
     */
    public static function createTransaction($params)
    {
        if (Config::$isSanitized) {
            Sanitizer::jsonRequest($params);
        }

        return ApiRequestor::post(
            Config::getSnapBaseUrl() . '/transactions',
            Config::$serverKey,
            $params
        );
    }

    /**
     * Create a Snap transaction and return only its redirect URL.
     *
     * @param mixed[] $params Transaction options
     * @return string
     * @throws \Exception
     */
    public static function createTransactionRedirectUrl($params)
    {
        $response = self::createTransaction($params);
        return $response->redirect_url;
    }

    /**
     * Retrieve a Snap transaction.
     *
     * @param string $orderId Order ID
     * @return mixed
     * @throws \Exception
     */
    public static function getTransaction($orderId)
    {
        return ApiRequestor::get(
            Config::getSnapBaseUrl() . '/transactions/' . rawurlencode($orderId),
            Config::$serverKey,
            false
        );
    }
}
