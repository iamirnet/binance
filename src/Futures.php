<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * Binance USD-M futures, through the official SDK's
 * DerivativesTradingUsdsFuturesRestApi, answered in the shared response
 * shape. Symbols are uppercase, e.g. 'BTCUSDT'.
 */

namespace iAmirNet\Binance;

use Binance\Client\DerivativesTradingUsdsFutures\Api\AccountApi;
use Binance\Client\DerivativesTradingUsdsFutures\Api\MarketDataApi;
use Binance\Client\DerivativesTradingUsdsFutures\Api\TradeApi;
use Binance\Client\DerivativesTradingUsdsFutures\Model\ChangeInitialLeverageRequest;
use Binance\Client\DerivativesTradingUsdsFutures\Model\ChangeMarginTypeRequest;
use Binance\Client\DerivativesTradingUsdsFutures\Model\ChangePositionModeRequest;
use Binance\Client\DerivativesTradingUsdsFutures\Model\NewOrderRequest;
use iAmirNet\Exchange\Contracts\Market;
use iAmirNet\Exchange\Contracts\Trader;

class Futures extends Client implements Market, Trader
{
    const SECTION = 'futures';

    const URL = 'https://fapi.binance.com';
    const URL_TEST = 'https://testnet.binancefuture.com';

    /**
     * The futures section has one host: Binance publishes no market-data-only
     * url and no alternates for it.
     */
    const URL_DATA = '';
    const URL_ALTERNATES = [];

    /**
     * The futures section names both of these differently from the spot one.
     */
    const PING_METHOD = 'testConnectivity';
    const TIME_METHOD = 'checkServerTime';

    /**
     * The SDK api classes that serve this section.
     *
     * @return array
     */
    public static function api_classes(): array
    {
        return [MarketDataApi::class, TradeApi::class, AccountApi::class];
    }

    /**
     * The contracts of the exchange, with their filters and precision.
     *
     * @return array
     */
    public function symbols(): array
    {
        return $this->call('exchangeInformation');
    }

    /**
     * The order book of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param int|null $limit 5, 10, 20, 50, 100, 500 or 1000.
     * @return array
     */
    public function depth(string $symbol, $limit = null): array
    {
        return $this->call('orderBook', [strtoupper($symbol), $limit]);
    }

    /**
     * The 24 hour price change, of one contract or of every contract.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @return array
     */
    public function ticker($symbol = null): array
    {
        return $this->call('ticker24hrPriceChangeStatistics', [$symbol === null ? null : strtoupper($symbol)]);
    }

    /**
     * The latest price, of one contract or of every contract.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @return array
     */
    public function price($symbol = null): array
    {
        return $this->call('symbolPriceTicker', [$symbol === null ? null : strtoupper($symbol)]);
    }

    /**
     * The best bid and ask, of one contract or of every contract.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @return array
     */
    public function book_ticker($symbol = null): array
    {
        return $this->call('symbolOrderBookTicker', [$symbol === null ? null : strtoupper($symbol)]);
    }

    /**
     * The mark price, the index price and the funding rate.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @return array
     */
    public function mark_price($symbol = null): array
    {
        return $this->call('markPrice', [$symbol === null ? null : strtoupper($symbol)]);
    }

    /**
     * The funding rate that was paid in the past.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @param int|null $limit Default 100, maximum 1000.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function funding($symbol = null, $limit = null, $start = null, $end = null): array
    {
        return $this->call('getFundingRateHistory', [$symbol === null ? null : strtoupper($symbol), $start, $end, $limit]);
    }

    /**
     * The most recent trades of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 500, maximum 1000.
     * @return array
     */
    public function trades(string $symbol, $limit = null): array
    {
        return $this->call('recentTradesList', [strtoupper($symbol), $limit]);
    }

    /**
     * The candles of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param string $interval e.g. '1m', '1h', '1d'.
     * @param int|null $limit Default 500, maximum 1500.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function klines(string $symbol, string $interval = '1m', $limit = null, $start = null, $end = null): array
    {
        return $this->call('klineCandlestickData', [strtoupper($symbol), $interval, $start, $end, $limit]);
    }

    /**
     * The mark price candles of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param string $interval e.g. '1m', '1h', '1d'.
     * @param int|null $limit Default 500, maximum 1500.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function mark_klines(string $symbol, string $interval = '1m', $limit = null, $start = null, $end = null): array
    {
        return $this->call('markPriceKlineCandlestickData', [strtoupper($symbol), $interval, $start, $end, $limit]);
    }

    /**
     * Places an order.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param string $side BUY or SELL.
     * @param string $type LIMIT, MARKET, STOP, TAKE_PROFIT, STOP_MARKET,
     *                     TAKE_PROFIT_MARKET or TRAILING_STOP_MARKET.
     * @param string|float $volume The quantity in the base asset.
     * @param string|float|null $price The price, required for a limit order.
     * @param string|null $client_id A client order id of your own.
     * @param array $extra Any further field the endpoint accepts, such as
     *                     positionSide, reduceOnly or stopPrice.
     * @return array
     */
    public function order(string $symbol, string $side, string $type, $volume, $price = null, $client_id = null, array $extra = []): array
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
        if (in_array($type, ['LIMIT', 'STOP', 'TAKE_PROFIT'], true) && !isset($extra['timeInForce']))
            $data['timeInForce'] = 'GTC';
        if ($this->recv_window && !isset($extra['recvWindow']))
            $data['recvWindow'] = (int)$this->recv_window;
        return $this->call('newOrder', [new NewOrderRequest(array_merge($data, $extra))], static::AUTH_SIGNED);
    }

    /**
     * Reads one order, by exchange id or by client id.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param string|int|null $order_id The order id the exchange generated.
     * @param string|null $client_id The client order id, instead of the id.
     * @return array
     */
    public function order_query(string $symbol, $order_id, $client_id = null): array
    {
        return $this->call('queryOrder', [strtoupper($symbol), $order_id === null ? null : (int)$order_id, $client_id, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Cancels one order, by exchange id or by client id.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param string|int|null $order_id The order id the exchange generated.
     * @param string|null $client_id The client order id, instead of the id.
     * @return array
     */
    public function cancel(string $symbol, $order_id, $client_id = null): array
    {
        return $this->call('cancelOrder', [strtoupper($symbol), $order_id === null ? null : (int)$order_id, $client_id, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Cancels every open order of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @return array
     */
    public function cancel_all(string $symbol): array
    {
        return $this->call('cancelAllOpenOrders', [strtoupper($symbol), $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * The orders that are still working, of one contract or of the account.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @return array
     */
    public function open_orders($symbol = null): array
    {
        return $this->call('currentAllOpenOrders', [$symbol === null ? null : strtoupper($symbol), $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Every order, open or done.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @param int|null $limit Default 500, maximum 1000.
     * @param string|int|null $order_id The order id to start from.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function orders($symbol = null, $limit = null, $order_id = null, $start = null, $end = null): array
    {
        return $this->call('allOrders', [$symbol === null ? null : strtoupper($symbol), $order_id === null ? null : (int)$order_id, $start, $end, $limit, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Your own trades on a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 500, maximum 1000.
     * @param string|int|null $order_id Only the trades of one order.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array
     */
    public function my_trades(string $symbol, $limit = null, $order_id = null, $start = null, $end = null): array
    {
        return $this->call('accountTradeList', [strtoupper($symbol), $order_id === null ? null : (int)$order_id, $start, $end, null, $limit, $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * The balances of the futures wallet.
     *
     * @param string|array|null $assets Only these assets, when given.
     * @return array
     */
    public function balance($assets = null): array
    {
        $response = $this->call('futuresAccountBalanceV3', [$this->recv_window], static::AUTH_SIGNED);
        if (!$response['status'] || $assets === null || !is_array($response['data']))
            return $response;
        $wanted = array_map('strtoupper', is_array($assets) ? $assets : preg_split('/\s*,\s*/', trim((string)$assets)));
        $response['data'] = array_values(array_filter($response['data'], function ($row) use ($wanted) {
            return in_array(strtoupper((string)($row['asset'] ?? '')), $wanted, true);
        }));
        return $response;
    }

    /**
     * The account, with its positions and its margin.
     *
     * @return array
     */
    public function account(): array
    {
        return $this->call('accountInformationV3', [$this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * The positions that are open.
     *
     * @param string|null $symbol The contract, or null for all of them.
     * @return array
     */
    public function positions($symbol = null): array
    {
        return $this->call('positionInformationV3', [$symbol === null ? null : strtoupper($symbol), $this->recv_window], static::AUTH_SIGNED);
    }

    /**
     * Changes the leverage of a contract.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param int $leverage The leverage to set.
     * @return array
     */
    public function leverage(string $symbol, int $leverage): array
    {
        return $this->call('changeInitialLeverage', [new ChangeInitialLeverageRequest(array_filter([
            'symbol' => strtoupper($symbol),
            'leverage' => (int)$leverage,
            'recvWindow' => $this->recv_window ? (int)$this->recv_window : null,
        ], function ($value) { return $value !== null; }))], static::AUTH_SIGNED);
    }

    /**
     * Switches a contract between cross and isolated margin.
     *
     * @param string $symbol The contract, e.g. 'BTCUSDT'.
     * @param string $type ISOLATED or CROSSED.
     * @return array
     */
    public function margin_type(string $symbol, string $type): array
    {
        return $this->call('changeMarginType', [new ChangeMarginTypeRequest(array_filter([
            'symbol' => strtoupper($symbol),
            'marginType' => strtoupper($type),
            'recvWindow' => $this->recv_window ? (int)$this->recv_window : null,
        ], function ($value) { return $value !== null; }))], static::AUTH_SIGNED);
    }

    /**
     * Switches the account between one-way and hedge mode.
     *
     * @param bool $hedge True for hedge mode, false for one-way.
     * @return array
     */
    public function position_mode(bool $hedge): array
    {
        return $this->call('changePositionMode', [new ChangePositionModeRequest(array_filter([
            'dualSidePosition' => $hedge ? 'true' : 'false',
            'recvWindow' => $this->recv_window ? (int)$this->recv_window : null,
        ], function ($value) { return $value !== null; }))], static::AUTH_SIGNED);
    }

    /**
     * The position mode the account is in.
     *
     * @return array
     */
    public function current_position_mode(): array
    {
        return $this->call('getCurrentPositionMode', [$this->recv_window], static::AUTH_SIGNED);
    }
}
