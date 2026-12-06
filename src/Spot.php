<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * Binance spot, through the official SDK's SpotRestApi, answered in the
 * shared response shape. Symbols are uppercase, e.g. 'BTCUSDT'.
 */

namespace iAmirNet\Binance;

use Binance\Client\Spot\Api\AccountApi;
use Binance\Client\Spot\Api\GeneralApi;
use Binance\Client\Spot\Api\MarketApi;
use Binance\Client\Spot\Api\TradeApi;
use Binance\Client\Spot\Model\NewOrderRequest;
use Binance\Client\Spot\Model\OrderTestRequest;
use iAmirNet\Exchange\Contracts\Market;
use iAmirNet\Exchange\Contracts\Trader;

class Spot extends Client implements Market, Trader
{
    const SECTION = 'spot';

    const URL = 'https://api.binance.com';
    const URL_TEST = 'https://testnet.binance.vision';

    /**
     * The base url Binance publishes for public market data alone.
     */
    const URL_DATA = 'https://data-api.binance.vision';

    /**
     * The hosts that answer the same spot data. Binance offers them for
     * performance, and says to try another when one is slow.
     */
    const URL_ALTERNATES = [
        'https://api-gcp.binance.com',
        'https://api1.binance.com',
        'https://api2.binance.com',
        'https://api3.binance.com',
        'https://api4.binance.com',
    ];

    /**
     * The spot section reads the clock with time().
     */
    const TIME_METHOD = 'time';

    /**
     * The SDK api classes that serve this section.
     *
     * @return array
     */
    public static function api_classes(): array
    {
        return [GeneralApi::class, MarketApi::class, TradeApi::class, AccountApi::class];
    }

    /**
     * The instruments of the exchange, with their filters and permissions.
     *
     * @param string|null $symbol One symbol, or null for all of them.
     * @return array
     */
    public function symbols(): array
    {
        return $this->call('exchangeInfo');
    }

    /**
     * One instrument's own definition.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @return array
     */
    public function symbol(string $symbol): array
    {
        return $this->call('exchangeInfo', [strtoupper($symbol)]);
    }

    /**
     * The order book of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param int|null $limit 5, 10, 20, 50, 100, 500, 1000 or 5000.
     * @return array
     */
    public function depth(string $symbol, $limit = null): array
    {
        return $this->call('depth', [strtoupper($symbol), $limit]);
    }

    /**
     * The 24 hour price change, of one symbol or of every symbol.
     *
     * @param string|null $symbol The symbol, or null for all of them.
     * @return array
     */
    public function ticker($symbol = null): array
    {
        return $this->call('ticker24hr', [$symbol === null ? null : strtoupper($symbol)]);
    }

    /**
     * The latest price, of one symbol or of every symbol.
     *
     * @param string|null $symbol The symbol, or null for all of them.
     * @return array
     */
    public function price($symbol = null): array
    {
        return $this->call('tickerPrice', [$symbol === null ? null : strtoupper($symbol)]);
    }

    /**
     * The best bid and ask, of one symbol or of every symbol.
     *
     * @param string|null $symbol The symbol, or null for all of them.
     * @return array
     */
    public function book_ticker($symbol = null): array
    {
        return $this->call('tickerBookTicker', [$symbol === null ? null : strtoupper($symbol)]);
    }

    /**
     * The average price of a symbol over its own window.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @return array
     */
    public function average(string $symbol): array
    {
        return $this->call('avgPrice', [strtoupper($symbol)]);
    }

    /**
     * The most recent trades of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 500, maximum 1000.
     * @return array
     */
    public function trades(string $symbol, $limit = null): array
    {
        return $this->call('getTrades', [strtoupper($symbol), $limit]);
    }

    /**
     * The aggregated trades of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 500, maximum 1000.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @param int|null $from The aggregate trade id to start from.
     * @return array
     */
    public function agg_trades(string $symbol, $limit = null, $start = null, $end = null, $from = null): array
    {
        return $this->call('aggTrades', [strtoupper($symbol), $from, $start, $end, $limit]);
    }

    /**
     * The candles of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string $interval e.g. '1m', '1h', '1d'.
     * @param int|null $limit Default 500, maximum 1000.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function klines(string $symbol, string $interval = '1m', $limit = null, $start = null, $end = null): array
    {
        return $this->call('klines', [strtoupper($symbol), $interval, $start, $end, null, $limit]);
    }

    /**
     * Places an order.
     *
     * A limit order is sent with the time in force the exchange requires;
     * pass another one, or any other field the endpoint accepts, in $extra.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string $side BUY or SELL.
     * @param string $type LIMIT, MARKET, STOP_LOSS_LIMIT, TAKE_PROFIT_LIMIT,
     *                     LIMIT_MAKER.
     * @param string|float $volume The quantity in the base asset.
     * @param string|float|null $price The price, required for a limit order.
     * @param string|null $client_id A client order id of your own.
     * @param array $extra Any further field the endpoint accepts.
     * @return array
     */
    public function order(string $symbol, string $side, string $type, $volume, $price = null, $client_id = null, array $extra = []): array
    {
        return $this->call('newOrder', [new NewOrderRequest($this->order_data($symbol, $side, $type, $volume, $price, $client_id, $extra))], static::AUTH_SIGNED);
    }

    /**
     * Validates an order without placing it.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string $side BUY or SELL.
     * @param string $type The order type.
     * @param string|float $volume The quantity.
     * @param string|float|null $price The price, required for a limit order.
     * @param string|null $client_id A client order id of your own.
     * @param array $extra Any further field the endpoint accepts.
     * @return array
     */
    public function test_order(string $symbol, string $side, string $type, $volume, $price = null, $client_id = null, array $extra = []): array
    {
        return $this->call('orderTest', [new OrderTestRequest($this->order_data($symbol, $side, $type, $volume, $price, $client_id, $extra))], static::AUTH_SIGNED);
    }

    /**
     * Builds the body of an order.
     *
     * @param string $symbol The symbol.
     * @param string $side BUY or SELL.
     * @param string $type The order type.
     * @param string|float $volume The quantity.
     * @param string|float|null $price The price.
     * @param string|null $client_id A client order id of your own.
     * @param array $extra Any further field the endpoint accepts.
     * @return array
     */
    protected function order_data(string $symbol, string $side, string $type, $volume, $price = null, $client_id = null, array $extra = []): array
    {
        $type = strtoupper($type);
        $data = [
            'symbol' => strtoupper($symbol),
            'side' => strtoupper($side),
            'type' => $type,
            'quantity' => (float)$volume,
        ];
        if ($price !== null && $price !== '')
            $data['price'] = (float)$price;
        if ($client_id !== null && $client_id !== '')
            $data['newClientOrderId'] = (string)$client_id;
        if (in_array($type, ['LIMIT', 'STOP_LOSS_LIMIT', 'TAKE_PROFIT_LIMIT'], true) && !isset($extra['timeInForce']))
            $data['timeInForce'] = 'GTC';
        if ($this->recv_window && !isset($extra['recvWindow']))
            $data['recvWindow'] = (int)$this->recv_window;
        return array_merge($data, $extra);
    }

    /**
     * Reads one order, by exchange id or by client id.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string|int|null $order_id The order id the exchange generated.
     * @param string|null $client_id The client order id, instead of the id.
     * @return array
     */
    public function order_query(string $symbol, $order_id, $client_id = null): array
    {
        return $this->call('getOrder', [strtoupper($symbol), $order_id === null ? null : (int)$order_id, $client_id, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Cancels one order, by exchange id or by client id.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string|int|null $order_id The order id the exchange generated.
     * @param string|null $client_id The client order id, instead of the id.
     * @return array
     */
    public function cancel(string $symbol, $order_id, $client_id = null): array
    {
        return $this->call('deleteOrder', [strtoupper($symbol), $order_id === null ? null : (int)$order_id, $client_id, null, null, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Cancels every open order of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @return array
     */
    public function cancel_all(string $symbol): array
    {
        return $this->call('deleteOpenOrders', [strtoupper($symbol), $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * The orders that are still working, of one symbol or of the account.
     *
     * @param string|null $symbol The symbol, or null for all of them.
     * @return array
     */
    public function open_orders($symbol = null): array
    {
        return $this->call('getOpenOrders', [$symbol === null ? null : strtoupper($symbol), $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Every order of a symbol, open or done.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 500, maximum 1000.
     * @param string|int|null $order_id The order id to start from.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function orders(string $symbol, $limit = null, $order_id = null, $start = null, $end = null): array
    {
        return $this->call('allOrders', [strtoupper($symbol), $order_id === null ? null : (int)$order_id, $start, $end, $limit, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Your own trades on a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 500, maximum 1000.
     * @param string|int|null $order_id Only the trades of one order.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function my_trades(string $symbol, $limit = null, $order_id = null, $start = null, $end = null): array
    {
        return $this->call('myTrades', [strtoupper($symbol), $order_id === null ? null : (int)$order_id, $start, $end, null, $limit, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * The account, with its balances and its commission rates.
     *
     * @param string|array|null $assets Kept for the shared contract; Binance
     *                                   answers with every balance, so this
     *                                   only filters what is returned.
     * @return array
     */
    public function balance($assets = null): array
    {
        $response = $this->call('getAccount', [true, $this->recv_window], static::AUTH_SIGNED);
        if (!$response['status'] || $assets === null)
            return $response;
        $wanted = array_map('strtoupper', is_array($assets) ? $assets : preg_split('/\s*,\s*/', trim((string)$assets)));
        $balances = [];
        foreach ((array)($response['data']['balances'] ?? []) as $balance)
            if (in_array(strtoupper((string)($balance['asset'] ?? '')), $wanted, true))
                $balances[] = $balance;
        $response['data']['balances'] = $balances;
        return $response;
    }

    /**
     * The account's current order rate limits.
     *
     * @return array
     */
    public function order_limits(): array
    {
        return $this->call('rateLimitOrder', [$this->recv_window], static::AUTH_SIGNED);
    }
}
