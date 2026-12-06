# iAmirNet/Binance

A PHP connector for Binance spot and USD-M futures. The official SDK,
[binance/binance-connector-php](https://github.com/binance/binance-connector-php),
does the transport, the signing and the models; this package gives it one
standard response shape, a proxy setting, a return-code table and the market
websockets the SDK does not cover.

```
composer require iamirnet/binance
```

It needs PHP 8.1, which is what the official SDK requires.

## REST

```php
$spot = i_binance_spot('API-KEY', 'API-SECRET');
$futures = i_binance_futures('API-KEY', 'API-SECRET');

$spot->ping();
$spot->time();
$spot->sync();
$spot->symbols();                 // exchangeInfo
$spot->symbol('BTCUSDT');
$spot->depth('BTCUSDT', 100);
$spot->ticker('BTCUSDT');         // or ticker() for every symbol
$spot->price('BTCUSDT');
$spot->book_ticker('BTCUSDT');
$spot->average('BTCUSDT');
$spot->trades('BTCUSDT', 500);
$spot->agg_trades('BTCUSDT', 500);
$spot->klines('BTCUSDT', '1m', 500, $start, $end);

$spot->order('BTCUSDT', 'BUY', 'LIMIT', '0.01', '47000', 'ref-1');
$spot->test_order('BTCUSDT', 'BUY', 'LIMIT', '0.01', '47000');
$spot->order_query('BTCUSDT', 12345678);
$spot->cancel('BTCUSDT', 12345678);
$spot->cancel_all('BTCUSDT');
$spot->open_orders('BTCUSDT');    // or open_orders() for the account
$spot->orders('BTCUSDT', 500);
$spot->my_trades('BTCUSDT', 500);
$spot->balance();                 // or balance('BTC,USDT') to filter
$spot->order_limits();
```

```php
$futures->symbols();              // exchangeInformation
$futures->depth('BTCUSDT', 100);
$futures->ticker('BTCUSDT');
$futures->price('BTCUSDT');
$futures->mark_price('BTCUSDT');  // mark price, index price, funding rate
$futures->funding('BTCUSDT', 100);
$futures->klines('BTCUSDT', '1m', 500);
$futures->mark_klines('BTCUSDT', '1m', 500);

$futures->order('BTCUSDT', 'BUY', 'LIMIT', '0.01', '47000', 'ref-1', ['positionSide' => 'LONG']);
$futures->order_query('BTCUSDT', 12345678);
$futures->cancel('BTCUSDT', 12345678);
$futures->cancel_all('BTCUSDT');
$futures->open_orders('BTCUSDT');
$futures->orders('BTCUSDT', 500);
$futures->my_trades('BTCUSDT', 500);
$futures->balance();
$futures->account();
$futures->positions('BTCUSDT');
$futures->leverage('BTCUSDT', 20);
$futures->margin_type('BTCUSDT', 'ISOLATED');
$futures->position_mode(true);    // hedge mode
$futures->current_position_mode();
```

A limit order gets `timeInForce = GTC` unless you pass another one in
`$extra`; a market order gets none. Anything the endpoint accepts and this
wrapper does not name goes in `$extra` and reaches the SDK model untouched.

Every call answers in the shared shape of
[iamirnet/exchange-connector](https://github.com/iamirnet/exchange-connector),
with the Binance code named and classified:

```php
$response = $spot->order('BTCUSDT', 'BUY', 'LIMIT', '0.01', '47000');
if (!$response['status']) {
    if ($response['unknown']) { /* confirm with order_query, do not resend */ }
    if ($response['rate_limited']) { /* back off */ }
    $response['tag'];       // e.g. 'BALANCE_NOT_SUFFICIENT'
    $response['code'];      // e.g. -2018
}
$response['limits'];        // [['rateLimitType' => 'REQUEST_WEIGHT', 'interval' => 'M', 'count' => '31']]
```

SDK models - including the oneOf wrappers, the list wrappers and the rate
limit DTOs, none of which serialize on their own - are turned into plain
arrays, so the payload reads the same as any other exchange's.

`Codes::tag()`, `Codes::message()`, `Codes::cause()`,
`Codes::is_unknown_state()`, `Codes::is_rate_limited()`,
`Codes::is_auth_failed()`, `Codes::is_not_enough()` and `i_binance_code()`
read the table. Set `$client->throw = true` to get a `BinanceException`
instead of a failed response.

## Public data has its own addresses

Binance serves public market data from hosts of its own, and the spot
section has several. They are all in the package, so nothing has to be
typed by hand:

| | Spot | USD-M futures |
|---|---|---|
| REST | `https://api.binance.com` | `https://fapi.binance.com` |
| REST, market data only | `https://data-api.binance.vision` | none |
| REST, alternates | `api-gcp`, `api1` ... `api4` | none |
| REST, testnet | `https://testnet.binance.vision` | `https://testnet.binancefuture.com` |
| Stream | `wss://stream.binance.com:443/ws`, and `:9443` as the backup | `wss://fstream.binance.com/ws` |
| Stream, market data only | `wss://data-stream.binance.vision/ws` | none |
| Stream, testnet | `wss://stream.testnet.binance.vision/ws` | `wss://stream.binancefuture.com/ws` |

`'public' => true` moves a connector, or a stream, onto the market-data-only
address:

```php
$prices = i_binance_spot(null, null, ['public' => true]);        // data-api.binance.vision
$feed = i_binance_spot_ws(['public' => true]);                   // data-stream.binance.vision
```

Those hosts carry nothing of the account - no user data stream reaches that
websocket - so a signed call on one is refused before it is sent, with
`-1002` and a message that says why. The stream keeps the main endpoint as
its backup, so a reconnect still finds the data.

The spot alternates answer the same data and exist for performance:

```php
Spot::urls();          // every base url of the section, in order
$spot->on_alternate(); // move to the next one
$spot->fastest();      // ping them all, keep the quickest, report the timings
```

The futures section has one host for each: Binance publishes neither a
market-data-only url nor alternates for it.

## Settings

```php
$spot = i_binance_spot($key, $secret, [
    'testnet' => true,                          // testnet.binance.vision
    'proxy' => 'socks5://127.0.0.1:1080',       // or set it with through()
    'timeout' => 20,
    'connect_timeout' => 10,
    'retries' => 2,
    'recv_window' => 5000,
    'verify' => false,                          // or a path to a CA bundle
    'throw' => false,
]);
```

The proxy reaches Guzzle inside the SDK as the per-scheme array it wants.
`verify` is for a network that inspects TLS: left alone the SDK verifies with
the system store, and because it builds its own HTTP client with no way in,
anything else makes this package rebuild that client from the SDK's own
configuration with the verification setting added. The SDK is handed its leaf
api classes rather than the aggregate for the same reason - the aggregate
accepts no client.

Changing the key, the proxy or a timeout after the first call needs
`reset()`; `through()` does it for you.

## Websockets

The SDK is REST only, so the streams run on the shared websocket client.
Binance's own protocol is spoken on top of it:

```php
$ws = i_binance_spot_ws();
$ws->on('trade',  function ($message) { });     // raw or combined, unwrapped
$ws->on('kline',  function ($message) { });
$ws->on('ticker', function ($message) { });
$ws->on('depth',  function ($message) { });
$ws->trade('BTCUSDT');                           // or trade('BTCUSDT', true) for aggTrade
$ws->kline('BTCUSDT', '1m');
$ws->ticker('BTCUSDT');                          // or ticker('BTCUSDT', true) for miniTicker
$ws->book_ticker('BTCUSDT');
$ws->depth('BTCUSDT', '100ms');                  // incremental
$ws->depth_levels('BTCUSDT', 20);                // whole, 5/10/20 levels
$ws->subscriptions();                            // answers on 'system'
$ws->listen();
```

```php
$fws = i_binance_futures_ws();
$fws->mark_price('BTCUSDT', '1s');
$fws->liquidations('BTCUSDT');
$fws->listen();
```

The spot stream leads with port 443 and keeps 9443 as its backup, because a
network that filters unusual ports still reaches 443. Binance pings the
client every few minutes and the shared socket answers by itself, so no
application heartbeat is needed. A dropped connection is reopened and every
subscription replayed.

### A local order book

```php
$ws = i_binance_spot_ws();
$book = $ws->book('BTCUSDT', $spot);     // snapshot from REST, kept by the depth stream
$book->on_change(function ($book) { $best = $book->best(); });
$ws->listen();
```

The depth events are translated into the shape the shared book reads, so the
synchronization, the gap detection and the resync are the same code as for
every other exchange.

## Notes from the live API

- Verified against the live exchange: spot and futures REST, the spot stream
  (trade, kline, ticker and incremental depth) and the order book kept from
  it.
- `fstream.binance.com` does not deliver every stream from every network.
  From one host its depth stream arrived while `aggTrade`, `kline` and
  `markPrice` stayed silent, through both the raw and the combined path,
  with the subscription acknowledged each time; the same subscriptions on
  the spot stream delivered normally. If a futures stream is quiet while the
  acknowledgement arrives, that is the network, not the connector.
- A network that inspects TLS makes the SDK fail with cURL error 60. Set
  `verify` to false, or to your CA bundle.
- Both stream hosts accept `permessage-deflate`, which the shared websocket
  client offers: the payloads arrive compressed and about a fifth more of
  them get through the same window.
- Measured from one host: every spot REST address answered, `api-gcp` did
  not, and `data-api.binance.vision` did. Try `fastest()` rather than
  assuming.

## Self-check

```
php tests/run.php
```

It configures, calls, reads and subscribes against a stand-in for the SDK,
without touching the network.
