<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 */

// Check if the 'i_binance_spot' function already exists before declaring it
if ( !function_exists('i_binance_spot'))
{
    /**
     * Builds a spot connector.
     *
     * @param string|null $key The API key.
     * @param string|null $secret The API secret.
     * @param array $config Any public property of the connector, by name,
     *                      such as ['proxy' => 'socks5://127.0.0.1:1080'].
     *
     * @return \iAmirNet\Binance\Spot
     */
    function i_binance_spot($key = null, $secret = null, array $config = [])
    {
        return \iAmirNet\Binance\Spot::init($key, $secret, $config);
    }
}

// Check if the 'i_binance_futures' function already exists before declaring it
if ( !function_exists('i_binance_futures'))
{
    /**
     * Builds a USD-M futures connector.
     *
     * @param string|null $key The API key.
     * @param string|null $secret The API secret.
     * @param array $config Any public property of the connector, by name.
     *
     * @return \iAmirNet\Binance\Futures
     */
    function i_binance_futures($key = null, $secret = null, array $config = [])
    {
        return \iAmirNet\Binance\Futures::init($key, $secret, $config);
    }
}

// Check if the 'i_binance_spot_ws' function already exists before declaring it
if ( !function_exists('i_binance_spot_ws'))
{
    /**
     * Builds the spot market stream.
     *
     * @param array $config Any public property of the stream, by name.
     *
     * @return \iAmirNet\Binance\WebSocket\Spot
     */
    function i_binance_spot_ws(array $config = [])
    {
        return \iAmirNet\Binance\WebSocket\Spot::init($config);
    }
}

// Check if the 'i_binance_futures_ws' function already exists before declaring it
if ( !function_exists('i_binance_futures_ws'))
{
    /**
     * Builds the USD-M futures market stream.
     *
     * @param array $config Any public property of the stream, by name.
     *
     * @return \iAmirNet\Binance\WebSocket\Futures
     */
    function i_binance_futures_ws(array $config = [])
    {
        return \iAmirNet\Binance\WebSocket\Futures::init($config);
    }
}

// Check if the 'i_binance_code' function already exists before declaring it
if ( !function_exists('i_binance_code'))
{
    /**
     * Reads a Binance return code, e.g. -2015.
     *
     * @param int|string $code The code the exchange sent.
     *
     * @return array ['tag' => string|null, 'message' => string|null, 'cause' => string|null]
     */
    function i_binance_code($code)
    {
        return [
            'tag' => \iAmirNet\Binance\Codes::tag($code),
            'message' => \iAmirNet\Binance\Codes::message($code),
            'cause' => \iAmirNet\Binance\Codes::cause($code),
        ];
    }
}
