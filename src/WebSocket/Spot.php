<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The Binance spot market stream.
 */

namespace iAmirNet\Binance\WebSocket;

use iAmirNet\Exchange\WebSocket\OrderBook;

class Spot extends Client
{
    /**
     * Binance serves the spot stream on both ports; 443 leads because a
     * network that filters anything but the usual ports still reaches it.
     */
    const URL = 'wss://stream.binance.com:443/ws';
    const URL_BACKUP = 'wss://stream.binance.com:9443/ws';
    const URL_TEST = 'wss://stream.testnet.binance.vision/ws';

    /**
     * The endpoint Binance publishes for market data alone. Subscribing to
     * a user data stream there is not possible, which is the point: nothing
     * of the account can leak through a connection that cannot carry it.
     */
    const URL_DATA = 'wss://data-stream.binance.vision/ws';

    /**
     * Opens a local order book for a symbol and keeps it up to date from the
     * incremental depth stream.
     *
     * The snapshot comes from the REST connector, and the depth events are
     * translated into the shape the shared book reads.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param \iAmirNet\Binance\Spot|null $rest The connector that reads the
     *                                          snapshot; a fresh one when null.
     * @param int $levels How many levels the snapshot asks for.
     * @return OrderBook The book, already subscribed.
     */
    public function book(string $symbol, $rest = null, int $levels = 1000): OrderBook
    {
        $client = $rest ?: new \iAmirNet\Binance\Spot(null, null, ['proxy' => $this->proxy, 'testnet' => $this->testnet]);
        $book = new OrderBook($symbol, new Snapshot($client, $levels));
        $book->translate = static::depth_translator();
        $channel = static::channel($symbol, 'depth');
        $this->on('depth', function ($message) use ($book, $channel) {
            if ($this->channel_of($message) === $channel)
                $book->apply($message);
        });
        $this->depth($symbol);
        return $book;
    }
}
