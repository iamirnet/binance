<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The Binance USD-M futures market stream. It carries the streams the spot
 * one has, plus the mark price.
 */

namespace iAmirNet\Binance\WebSocket;

class Futures extends Client
{
    const URL = 'wss://fstream.binance.com/ws';
    const URL_BACKUP = '';
    const URL_TEST = 'wss://stream.binancefuture.com/ws';

    /**
     * The futures section has one market endpoint: Binance publishes no
     * market-data-only url for it.
     */
    const URL_DATA = '';

    /**
     * Subscribes to the mark price and the funding rate of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param string|null $speed '1s' for the faster feed, null for every
     *                           three seconds.
     * @return bool Whether the frame was written.
     */
    public function mark_price(string $symbol, $speed = null): bool
    {
        return $this->subscribe(static::channel($symbol, 'markPrice' . ($speed ? '@' . $speed : '')));
    }

    /**
     * Subscribes to the liquidation orders of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @return bool Whether the frame was written.
     */
    public function liquidations(string $symbol): bool
    {
        return $this->subscribe(static::channel($symbol, 'forceOrder'));
    }
}
