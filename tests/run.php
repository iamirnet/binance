<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The self-check of the connector: configuration, the standard response and
 * the stream's protocol, without touching the network.
 *
 *     php tests/run.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Binance\Common\ApiException;
use Binance\Common\Dtos\ApiResponse;
use iAmirNet\Binance\Codes;
use iAmirNet\Binance\Futures;
use iAmirNet\Binance\Spot;
use iAmirNet\Binance\WebSocket\Futures as FuturesStream;
use iAmirNet\Binance\WebSocket\Spot as SpotStream;
use iAmirNet\Exchange\Response;

$checks = 0;
$check = function ($condition, $name) use (&$checks) {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAILED: {$name}" . PHP_EOL);
        exit(1);
    }
};

/**
 * A connector with the protected pieces opened up, and no SDK behind it.
 */
class SpotProbe extends Spot
{
    public $calls = [];
    public $answer = null;

    public function api()
    {
        $probe = $this;
        return new class($probe) {
            public $probe;
            public function __construct($probe) { $this->probe = $probe; }
            public function __call($method, $arguments)
            {
                $this->probe->calls[] = [$method, $arguments];
                $answer = $this->probe->answer;
                if ($answer instanceof \Throwable)
                    throw $answer;
                return $answer;
            }
        };
    }

    public function read_response($answer, float $time): array
    {
        return $this->read($answer, $time);
    }

    public function read_failure(ApiException $exception): array
    {
        return $this->failed($exception, 0.1);
    }
}

// ---- the sections
$spot = new Spot();
$futures = new Futures();
$check($spot->url() === 'https://api.binance.com', 'the spot url is the live one');
$check($futures->url() === 'https://fapi.binance.com', 'the futures url is the live one');
$check((new Spot(null, null, ['testnet' => true]))->url() === 'https://testnet.binance.vision', 'the testnet url is used when asked for');
$check((new Spot(null, null, ['url' => 'https://api1.binance.com']))->url() === 'https://api1.binance.com', 'an explicit url wins');
$check($spot::EXCHANGE === 'binance' && $spot::SECTION === 'spot' && $futures::SECTION === 'futures', 'the sections name themselves');
$check(in_array('Binance\Client\Spot\Api\MarketApi', Spot::api_classes(), true), 'the spot section uses the SDK market api');
$check(count(Futures::api_classes()) === 3 && Futures::PING_METHOD === 'testConnectivity', 'the futures section lists its own apis and connectivity method');
$check($futures::TIME_METHOD === 'checkServerTime', 'the futures clock has its own SDK method');

// ---- the configuration handed to the SDK, proxy included
$configuration = (new Spot('key', 'secret', ['timeout' => 7, 'connect_timeout' => 3, 'retries' => 2]))->configuration();
$check($configuration->getUrl() === 'https://api.binance.com', 'the SDK gets the url');
$check($configuration->getReadTimeout() === 7 && $configuration->getConnectTimeout() === 3, 'the SDK gets the timeouts');
$check($configuration->getRetries() === 2, 'the SDK gets the retry count');
$check(!$configuration->getProxy(), 'no proxy is set when none is configured');
$proxied = (new Spot('key', 'secret', ['proxy' => 'socks5://user:pass@127.0.0.1:1080']))->configuration();
$check($proxied->getProxy() === ['http' => 'socks5://user:pass@127.0.0.1:1080', 'https' => 'socks5://user:pass@127.0.0.1:1080'], 'a configured proxy reaches the SDK for both schemes');
$check((new Spot('key', 'secret', ['proxy' => '127.0.0.1:8080']))->configuration()->getProxy()['http'] === 'http://127.0.0.1:8080', 'a bare host and port becomes an HTTP proxy');
$headers = $configuration->getCustomHeaders();
$check(isset($headers['User-Agent']) && strpos($headers['User-Agent'], 'FameEX') === false, 'the connector names itself in the User-Agent');

$client = new Spot();
$threw = false;
try { $client->through('ftp://nope'); } catch (\Throwable $e) { $threw = true; }
$check($threw === true, 'an unusable proxy url is refused');
$client->through('http://127.0.0.1:8080');
$check($client->proxy === 'http://127.0.0.1:8080', 'the proxy can be set after the fact');

// ---- a signed call without credentials never leaves the process
$refused = (new Spot())->balance();
$check($refused['status'] === false && (int)$refused['code'] === -2015 && $refused['auth_failed'] === true, 'a signed call without a key is refused locally');
$check((new Spot('key'))->my_trades('BTCUSDT')['code'] === -1022, 'a signed call without a secret is refused locally');

// ---- what the SDK is actually called with
$probe = new SpotProbe('key', 'secret');
$probe->answer = new ApiResponse(200, ['x-mbx-used-weight-1m' => ['12']], ['ok' => true], null);
$probe->depth('btcusdt', 50);
$check($probe->calls[0] === ['depth', ['BTCUSDT', 50]], 'depth passes an uppercase symbol and the limit');
$probe->klines('btcusdt', '1h', 300);
$check($probe->calls[1] === ['klines', ['BTCUSDT', '1h', null, null, null, 300]], 'klines fills the SDK argument order');
$probe->ticker();
$check($probe->calls[2] === ['ticker24hr', [null]], 'the ticker of every symbol passes no symbol');
$probe->order('btcusdt', 'buy', 'limit', 0.01, 47000, 'ref-1');
$request = $probe->calls[3][1][0];
$check($probe->calls[3][0] === 'newOrder' && $request instanceof Binance\Client\Spot\Model\NewOrderRequest, 'an order is sent as the SDK model');
$check($request->getSymbol() === 'BTCUSDT' && $request->getSide() === 'BUY' && $request->getType() === 'LIMIT', 'the order model is filled');
$check($request->getQuantity() === 0.01 && $request->getPrice() === 47000.0, 'the quantity and the price reach the model');
$check($request->getTimeInForce() === 'GTC', 'a limit order gets a time in force');
$check($request->getNewClientOrderId() === 'ref-1', 'a client order id reaches the model');
$probe->order('BTCUSDT', 'SELL', 'MARKET', 1);
$check($probe->calls[4][1][0]->getTimeInForce() === null, 'a market order gets no time in force');
$check($probe->calls[4][1][0]->getPrice() === null, 'a market order carries no price');

// ---- the standard response
$read = $probe->read_response(new ApiResponse(200, [], ['serverTime' => 1], [['rateLimitType' => 'REQUEST_WEIGHT']]), 0.2);
$check(array_keys($read) === array_keys(Response::SHAPE), 'a success carries the shared shape');
$check($read['status'] === true && $read['exchange'] === 'binance' && $read['section'] === 'spot', 'a success names the exchange and the section');
$check($read['data']['serverTime'] === 1 && $read['limits'][0]['rateLimitType'] === 'REQUEST_WEIGHT', 'the payload and the rate limits are read');

$failed = $probe->read_failure(new ApiException('refused', 400, ['X-MBX-USED-WEIGHT-1M' => ['99']], '{"code":-2015,"msg":"Invalid API-key, IP, or permissions for action"}'));
$check($failed['status'] === false && $failed['code'] === -2015, 'an error payload keeps its code');
$check($failed['tag'] === 'REJECTED_MBX_KEY' && $failed['auth_failed'] === true, 'an error code is named and classified');
$check($failed['limits']['x-mbx-used-weight-1m'] === '99', 'the used weight is read off a refused answer');

$limited = $probe->read_failure(new ApiException('too many', 429, [], '{"code":-1003,"msg":"Too many requests"}'));
$check($limited['rate_limited'] === true, 'a 429 is a rate limit');
$unknown = $probe->read_failure(new ApiException('gateway', 504, [], ''));
$check($unknown['unknown'] === true, 'a 504 is an unknown outcome, not a failure');
$engine = $probe->read_failure(new ApiException('timeout', 400, [], '{"code":-1007,"msg":"Timeout"}'));
$check($engine['unknown'] === true, 'a -1007 leaves the order in an unknown state');

$probe->answer = new \RuntimeException('could not resolve host');
$broken = $probe->time();
$check($broken['status'] === false && $broken['http'] === 0 && $broken['unknown'] === true, 'a transport failure is reported as unknown');
$check($broken['code'] === -1001 && $broken['message'] === 'could not resolve host', 'a transport failure keeps its reason');

// ---- return codes
$check(Codes::tag(-1021) === 'INVALID_TIMESTAMP' && Codes::tag(1021) === 'INVALID_TIMESTAMP', 'codes are read with either sign');
$check(Codes::is_unknown_state(-1008) === true && Codes::is_rate_limited(-1015) === true, 'codes are classified');
$check(Codes::is_not_enough(-2019) === true, 'an insufficient margin is recognized');
$check(Codes::tag(-9999) === null, 'an unlisted code has no tag');
$check(i_binance_code(-2010)['tag'] === 'NEW_ORDER_REJECTED', 'the helper reads a code');

// ---- the stream protocol
$stream = new SpotStream();
$check($stream->url === 'wss://stream.binance.com:443/ws', 'the spot stream leads with port 443');
$check($stream->backup === 'wss://stream.binance.com:9443/ws', 'port 9443 is the backup');
$check((new SpotStream(['testnet' => true]))->url === 'wss://stream.testnet.binance.vision/ws', 'the testnet stream url is used when asked for');
$check((new FuturesStream())->url === 'wss://fstream.binance.com/ws', 'the futures stream url is the live one');
$check(SpotStream::channel('BTCUSDT', 'kline_1m') === 'btcusdt@kline_1m', 'a stream name is lowercase');

class StreamProbe extends SpotStream
{
    public $sent = [];

    public function send(string $event, array $params = []): bool
    {
        $this->sent[] = [$event, $params];
        return true;
    }

    public function read(array $message): string
    {
        return (string)$this->kind_of($this->channel_of($message));
    }

    public function name_of(array $message): string
    {
        return $this->channel_of($message);
    }
}

$probe = new StreamProbe();
$probe->trade('BTCUSDT');
$probe->kline('BTCUSDT', '5m');
$probe->ticker('BTCUSDT');
$probe->depth('BTCUSDT', '100ms');
$probe->depth_levels('BTCUSDT', 20);
$check(array_keys($probe->channels) === ['btcusdt@trade', 'btcusdt@kline_5m', 'btcusdt@ticker', 'btcusdt@depth@100ms', 'btcusdt@depth20'], 'every subscription is remembered for a reconnect');
$check($probe->sent[0] === ['sub', ['channel' => 'btcusdt@trade']], 'a subscription goes out as a sub event');
$probe->off('BTCUSDT', 'trade');
$check(!isset($probe->channels['btcusdt@trade']), 'unsubscribing forgets the stream');

$check($probe->name_of(['e' => 'depthUpdate', 's' => 'BTCUSDT']) === 'btcusdt@depth', 'a raw event is named after its stream');
$check($probe->name_of(['e' => 'kline', 's' => 'BTCUSDT', 'k' => ['i' => '1m']]) === 'btcusdt@kline_1m', 'a candle event carries its interval');
$check($probe->name_of(['stream' => 'btcusdt@aggTrade', 'data' => []]) === 'btcusdt@aggTrade', 'a combined stream names itself');
$check($probe->read(['e' => 'aggTrade', 's' => 'BTCUSDT']) === 'trade', 'an aggregated trade is a trade');
$check($probe->read(['e' => '24hrTicker', 's' => 'BTCUSDT']) === 'ticker', 'a 24 hour event is a ticker');
$check($probe->read(['e' => 'markPriceUpdate', 's' => 'BTCUSDT']) === 'ticker', 'a mark price event is a ticker');

$translate = SpotStream::depth_translator();
$event = $translate(['e' => 'depthUpdate', 'U' => 10, 'u' => 12, 'b' => [['1', '2']], 'a' => [['3', '4']]]);
$check($event['pre_update_id'] === '10' && $event['last_update_id'] === '12', 'a depth event is translated for the shared book');
$check($event['bids'] === [['1', '2']] && $event['asks'] === [['3', '4']], 'the sides are translated too');
$check($translate(['lastUpdateId' => 99, 'bids' => [], 'asks' => []])['update_id'] === '99', 'a snapshot is translated too');

// ---- the public market data endpoints
$check(Spot::URL_DATA === 'https://data-api.binance.vision', 'the spot section knows the market data url');
$check(SpotStream::URL_DATA === 'wss://data-stream.binance.vision/ws', 'the spot stream knows the market data url');
$check(Futures::URL_DATA === '' && FuturesStream::URL_DATA === '', 'the futures section has no market data url of its own');
$check((new Spot(null, null, ['public' => true]))->url() === 'https://data-api.binance.vision', 'public mode uses the market data url');
$check((new Spot(null, null, ['public' => true, 'testnet' => true]))->url() === 'https://testnet.binance.vision', 'the testnet wins over public mode');
$check((new Futures(null, null, ['public' => true]))->url() === 'https://fapi.binance.com', 'public mode changes nothing where there is no such url');

$stream = new SpotStream(['public' => true]);
$check($stream->url === 'wss://data-stream.binance.vision/ws', 'the stream in public mode uses the market data endpoint');
$check($stream->backup === 'wss://stream.binance.com:443/ws', 'its backup is the main stream');

$urls = Spot::urls();
$check($urls[0] === 'https://api.binance.com' && in_array('https://api4.binance.com', $urls, true), 'the spot alternates are listed');
$check(in_array('https://data-api.binance.vision', $urls, true) && count($urls) === 7, 'the market data url is one of the alternates');
$check(Futures::urls() === ['https://fapi.binance.com'], 'the futures section has one url');
$rotating = new Spot();
$rotating->on_alternate();
$check($rotating->url === 'https://api-gcp.binance.com', 'on_alternate moves to the next url');
$rotating->url = 'https://data-api.binance.vision';
$rotating->on_alternate();
$check($rotating->url === 'https://api.binance.com', 'on_alternate wraps round');

$refused = (new Spot('key', 'secret', ['public' => true]))->balance();
$check($refused['status'] === false && (int)$refused['code'] === -1002, 'a signed call on the market data url is refused');
$check(strpos($refused['message'], 'public data only') !== false, 'and it says why');
$check((new Spot('key', 'secret', ['public' => true]))->price('BTCUSDT')['code'] !== -1002, 'a public call in public mode is allowed');

echo "ok: {$checks} checks passed" . PHP_EOL;
