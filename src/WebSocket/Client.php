<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * What the two Binance market streams share. The official SDK is REST only,
 * so the stream runs on the shared websocket client; this class speaks
 * Binance's own subscription protocol on top of it:
 *
 *     {"method": "SUBSCRIBE", "params": ["btcusdt@trade"], "id": 1}
 *
 * The server pings every few minutes and expects a pong, which the shared
 * socket answers by itself, so no application heartbeat is needed.
 */

namespace iAmirNet\Binance\WebSocket;

use iAmirNet\Exchange\WebSocket\Socket;
use iAmirNet\Exchange\WebSocket\Stream;

abstract class Client extends Stream
{
    const PACKED = false;

    /**
     * @var int The heartbeat is the protocol's own ping frame, which the
     *          socket answers; nothing is sent unless the stream goes quiet.
     */
    public $heartbeat = 150;

    /**
     * @var bool Whether to talk to the testnet instead of the live exchange.
     */
    public $testnet = false;

    /**
     * @var int The id of the next command, which the answer carries back.
     */
    public $id = 0;

    /**
     * The endpoints of the section: its testnet, and the market-data-only
     * one where the section has one.
     */
    const URL_TEST = '';
    const URL_DATA = '';

    /**
     * @var bool Whether to use the market-data-only endpoint, where the
     *           section has one. No user data stream is served there.
     */
    public $public = false;

    /**
     * @param array $config Any public property of the stream, by name.
     */
    public function __construct(array $config = [])
    {
        parent::__construct($config);
        if ($this->testnet && static::URL_TEST && $this->url === static::URL) {
            $this->url = static::URL_TEST;
            $this->backup = '';
        } elseif ($this->public && static::URL_DATA && $this->url === static::URL) {
            $this->url = static::URL_DATA;
            $this->backup = static::URL;
        }
    }

    /**
     * Sends a command in Binance's protocol.
     *
     * The shared stream speaks in events ('sub', 'unsub', 'req'), so that
     * its subscription book and its reconnect work for every exchange; this
     * is where those events become SUBSCRIBE and UNSUBSCRIBE.
     *
     * @param string $event 'sub', 'unsub' or 'req'.
     * @param array $params The params of the event, with 'channel' in it.
     * @return bool Whether the frame was written.
     */
    public function send(string $event, array $params = []): bool
    {
        if (!$this->socket || !$this->socket->connected())
            $this->connect();
        $channel = isset($params['channel']) ? $params['channel'] : null;
        $methods = ['sub' => 'SUBSCRIBE', 'unsub' => 'UNSUBSCRIBE', 'req' => 'LIST_SUBSCRIPTIONS'];
        $method = isset($methods[$event]) ? $methods[$event] : strtoupper($event);
        $command = ['method' => $method, 'id' => ++$this->id];
        if ($channel !== null && $method !== 'LIST_SUBSCRIPTIONS')
            $command['params'] = is_array($channel) ? array_values($channel) : [$channel];
        return $this->socket->text((string)json_encode($command, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Sends a websocket ping frame, which is the heartbeat this protocol has.
     *
     * @return bool Whether the frame was written.
     */
    public function ping(): bool
    {
        if (!$this->socket || !$this->socket->connected())
            $this->connect();
        return $this->socket->frame(Socket::OP_PING, '');
    }

    /**
     * Asks the server which streams this connection is subscribed to; the
     * answer arrives on the 'system' handler.
     *
     * @return bool Whether the frame was written.
     */
    public function subscriptions(): bool
    {
        return $this->send('req');
    }

    /**
     * Reads the stream name out of a message, whether it came raw or inside
     * the combined-stream envelope.
     *
     * @param array $message The decoded message.
     * @return string The stream name, or an empty string.
     */
    protected function channel_of(array $message): string
    {
        if (!empty($message['stream']) && is_string($message['stream']))
            return $message['stream'];
        $event = isset($message['e']) ? (string)$message['e'] : '';
        $symbol = isset($message['s']) ? strtolower((string)$message['s']) : '';
        if ($event === '')
            return '';
        $names = ['aggTrade' => 'aggTrade', 'trade' => 'trade', 'kline' => 'kline', 'depthUpdate' => 'depth',
                  '24hrTicker' => 'ticker', '24hrMiniTicker' => 'miniTicker', 'bookTicker' => 'bookTicker',
                  'markPriceUpdate' => 'markPrice'];
        $suffix = isset($names[$event]) ? $names[$event] : $event;
        if ($event === 'kline' && isset($message['k']['i']))
            $suffix .= '_' . $message['k']['i'];
        return $symbol === '' ? $suffix : $symbol . '@' . $suffix;
    }

    /**
     * Names the handler a stream belongs to.
     *
     * @param string $channel The stream name.
     * @return string|null The handler name, or null when nothing matches.
     */
    protected function kind_of(string $channel)
    {
        if ($channel === '')
            return null;
        $name = strtolower($channel);
        if (strpos($name, 'kline') !== false)
            return 'kline';
        if (strpos($name, 'depth') !== false)
            return 'depth';
        if (strpos($name, 'trade') !== false)
            return 'trade';
        if (strpos($name, 'ticker') !== false || strpos($name, 'markprice') !== false)
            return 'ticker';
        return null;
    }

    /**
     * Dispatches one payload, unwrapping the combined-stream envelope first
     * and answering the acknowledgement of a command as a system notice.
     *
     * @param string $payload The bytes of the frame.
     * @return void
     */
    protected function dispatch(string $payload)
    {
        $message = $this->decode($payload);
        if (!is_array($message)) {
            parent::dispatch($payload);
            return;
        }
        if (array_key_exists('result', $message) || isset($message['error'])) {
            $this->fire('message', $message);
            $this->fire(isset($message['error']) ? 'error' : 'system', $message);
            return;
        }
        if (isset($message['stream']) && isset($message['data']) && is_array($message['data'])) {
            $inner = $message['data'];
            $inner['stream'] = $message['stream'];
            $message = $inner;
        }
        $this->fire('message', $message);
        $kind = $this->kind_of($this->channel_of($message));
        if ($kind)
            $this->fire($kind, $message);
    }

    /**
     * Builds a stream name.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string $suffix The stream suffix, e.g. 'trade' or 'kline_1m'.
     * @return string
     */
    public static function channel(string $symbol, string $suffix): string
    {
        return strtolower($symbol) . '@' . $suffix;
    }

    /**
     * Subscribes to the trades of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param bool $aggregated Whether to take the aggregated trades instead.
     * @return bool Whether the frame was written.
     */
    public function trade(string $symbol, bool $aggregated = false): bool
    {
        return $this->subscribe(static::channel($symbol, $aggregated ? 'aggTrade' : 'trade'));
    }

    /**
     * Subscribes to the candles of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string $interval e.g. '1m', '1h', '1d'.
     * @return bool Whether the frame was written.
     */
    public function kline(string $symbol, string $interval = '1m'): bool
    {
        return $this->subscribe(static::channel($symbol, 'kline_' . $interval));
    }

    /**
     * Subscribes to the 24 hour ticker of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param bool $mini Whether to take the smaller payload instead.
     * @return bool Whether the frame was written.
     */
    public function ticker(string $symbol, bool $mini = false): bool
    {
        return $this->subscribe(static::channel($symbol, $mini ? 'miniTicker' : 'ticker'));
    }

    /**
     * Subscribes to the best bid and ask of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @return bool Whether the frame was written.
     */
    public function book_ticker(string $symbol): bool
    {
        return $this->subscribe(static::channel($symbol, 'bookTicker'));
    }

    /**
     * Subscribes to the incremental order book of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string|null $speed '100ms' for the faster feed, null for the
     *                           default of the section.
     * @return bool Whether the frame was written.
     */
    public function depth(string $symbol, $speed = null): bool
    {
        return $this->subscribe(static::channel($symbol, 'depth' . ($speed ? '@' . $speed : '')));
    }

    /**
     * Subscribes to a fixed number of order book levels, which arrive whole
     * rather than as differences.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param int $levels 5, 10 or 20.
     * @param string|null $speed '100ms' for the faster feed.
     * @return bool Whether the frame was written.
     */
    public function depth_levels(string $symbol, int $levels = 20, $speed = null): bool
    {
        return $this->subscribe(static::channel($symbol, 'depth' . $levels . ($speed ? '@' . $speed : '')));
    }

    /**
     * Unsubscribes from a stream of a symbol.
     *
     * @param string $symbol The symbol, e.g. 'BTCUSDT'.
     * @param string $suffix The stream suffix, e.g. 'trade'.
     * @return bool Whether the frame was written.
     */
    public function off(string $symbol, string $suffix): bool
    {
        return $this->unsubscribe(static::channel($symbol, $suffix));
    }

    /**
     * Translates a Binance depth event into the shape the shared order book
     * reads: Binance names the sides b and a, and the update ids U and u.
     *
     * @return callable
     */
    public static function depth_translator(): callable
    {
        return function (array $event) {
            $out = [];
            if (isset($event['b'])) $out['bids'] = $event['b'];
            if (isset($event['a'])) $out['asks'] = $event['a'];
            if (isset($event['U'])) $out['pre_update_id'] = (string)$event['U'];
            if (isset($event['u'])) $out['last_update_id'] = (string)$event['u'];
            if (isset($event['lastUpdateId'])) $out['update_id'] = (string)$event['lastUpdateId'];
            return $out ?: $event;
        };
    }
}
