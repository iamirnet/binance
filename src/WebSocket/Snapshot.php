<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * What the shared order book asks for a snapshot: Binance reads depth with
 * a level count, so the count is kept here instead of being threaded
 * through the book.
 */

namespace iAmirNet\Binance\WebSocket;

class Snapshot
{
    /**
     * @var \iAmirNet\Binance\Client The connector that reads the depth.
     */
    public $client;

    /**
     * @var int How many levels per side the snapshot asks for.
     */
    public $levels;

    /**
     * @param \iAmirNet\Binance\Client $client The connector to read with.
     * @param int $levels How many levels per side.
     */
    public function __construct($client, int $levels = 1000)
    {
        $this->client = $client;
        $this->levels = $levels;
    }

    /**
     * Reads the order book snapshot of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @return array The normalized response.
     */
    public function snapshot(string $symbol): array
    {
        return $this->client->depth($symbol, $this->levels);
    }
}
