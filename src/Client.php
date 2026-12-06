<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The bridge between the official Binance SDK and the shared response
 * shape. The SDK owns the transport, the signing and the models; this class
 * builds its configuration (proxy included), calls it, and turns whatever
 * comes back - an ApiResponse, an ApiException or a transport error - into
 * the one shape every connector in this family answers with.
 */

namespace iAmirNet\Binance;

use Binance\Common\ApiException;
use Binance\Common\HttpClient;
use Binance\Common\Configuration\ClientConfiguration;
use Binance\Common\Configuration\ConfigurationBuilder;
use Binance\Common\Dtos\ApiResponse;
use iAmirNet\Binance\Exceptions\BinanceException;
use iAmirNet\Exchange\Connector;
use iAmirNet\Exchange\Proxy;
use iAmirNet\Exchange\Response;

abstract class Client extends Connector
{
    const EXCHANGE = 'binance';
    const EXCEPTION = BinanceException::class;

    /**
     * The base urls of the section: the one it uses, its testnet, the
     * market-data-only one Binance publishes for public data, and the
     * alternates it offers for the same data.
     */
    const URL = '';
    const URL_TEST = '';
    const URL_DATA = '';
    const URL_ALTERNATES = [];

    /**
     * @var string|null The base url requests go to; the section's own when null.
     */
    public $url = null;

    /**
     * @var bool Whether to talk to the testnet instead of the live exchange.
     */
    public $testnet = false;

    /**
     * @var bool Whether to use the market-data-only base url, where the
     *           section has one. Those hosts serve public data and nothing
     *           else, so a signed call is refused before it is sent.
     */
    public $public = false;

    /**
     * @var int How many times the SDK retries a request that failed on the
     *          way out. Binance answers are never retried by it.
     */
    public $retries = 0;

    /**
     * @var int How long the SDK waits between retries, in milliseconds.
     */
    public $backoff = 1000;

    /**
     * @var bool Whether responses are asked for compressed.
     */
    public $compression = true;

    /**
     * @var array Extra headers on every request.
     */
    public $headers = [];

    /**
     * @var bool|string Whether the TLS peer is verified: true to verify with
     *                  the system store, a path to a CA bundle to verify
     *                  against that, or false to skip verification, which is
     *                  what a TLS-inspecting proxy on the way out needs.
     */
    public $verify = true;

    /**
     * @var string The User-Agent of every request, where the SDK allows one.
     */
    public $agent = 'iAmirNet/Binance-PHP-SDK';

    /**
     * @var object|null The SDK api object, built once and kept.
     */
    protected $api = null;

    /**
     * @var ApiResponse|null The SDK answer of the last call, for debugging.
     */
    public $last = null;

    /**
     * The SDK api classes of this section, searched in this order for the
     * method a call names.
     *
     * @return array
     */
    abstract public static function api_classes(): array;

    /**
     * The base url of this section, honouring $url and $testnet.
     *
     * @return string
     */
    public function url(): string
    {
        if ($this->url)
            return $this->url;
        if ($this->testnet && static::URL_TEST)
            return static::URL_TEST;
        if ($this->public && static::URL_DATA)
            return static::URL_DATA;
        return static::URL;
    }

    /**
     * The base urls this section can be reached at, the market-data-only one
     * included. Binance answers the same public data on all of them and
     * suggests trying another when one is slow.
     *
     * @return array
     */
    public static function urls(): array
    {
        $urls = array_merge([static::URL], static::URL_ALTERNATES);
        if (static::URL_DATA)
            $urls[] = static::URL_DATA;
        return array_values(array_unique(array_filter($urls)));
    }

    /**
     * Moves to the next base url of the section, wrapping round at the end.
     * Useful when one host answers slowly: the data is the same.
     *
     * @return $this
     */
    public function on_alternate()
    {
        $urls = static::urls();
        if (count($urls) < 2)
            return $this;
        $current = array_search($this->url(), $urls, true);
        $this->url = $urls[(($current === false ? 0 : $current) + 1) % count($urls)];
        return $this->reset();
    }

    /**
     * Tries every base url of the section and keeps the one that answered
     * fastest, so later calls go to it.
     *
     * @return array ['url' => string|null, 'times' => array] the url chosen
     *               and how long each one took, in seconds; a url that
     *               failed is left out of the times.
     */
    public function fastest(): array
    {
        $times = [];
        $keep = $this->url;
        foreach (static::urls() as $url) {
            $this->url = $url;
            $this->reset();
            $started = microtime(true);
            $response = $this->ping();
            if ($response['status'])
                $times[$url] = round(microtime(true) - $started, 3);
        }
        $this->url = $keep;
        $this->reset();
        if (!$times)
            return ['url' => null, 'times' => []];
        asort($times);
        $this->url = (string)array_key_first($times);
        $this->reset();
        return ['url' => $this->url, 'times' => $times];
    }

    /**
     * Builds the SDK configuration out of this connector's settings.
     *
     * The timeouts go to the SDK as they are and reach Guzzle unchanged, so
     * they are read as seconds however the SDK names them. The proxy goes
     * as the per-scheme array Guzzle takes.
     *
     * @return ClientConfiguration
     */
    public function configuration(): ClientConfiguration
    {
        $builder = (new ConfigurationBuilder())
            ->url($this->url())
            ->connectTimeout((int)$this->connect_timeout)
            ->readTimeout((int)$this->timeout)
            ->retries((int)$this->retries)
            ->backOff((int)$this->backoff)
            ->compression((bool)$this->compression)
            ->customHeaders(array_merge(['User-Agent' => $this->agent], $this->headers));
        if ($this->key)
            $builder->apiKey($this->key);
        if ($this->secret)
            $builder->secretKey($this->secret);
        $proxy = Proxy::guzzle($this->proxy);
        if ($proxy)
            $builder->proxy(['http' => $proxy, 'https' => $proxy]);
        return $builder->build();
    }

    /**
     * The SDK api object of this section.
     *
     * It is built on first use, so changing the key, the proxy or a timeout
     * before the first call is enough; afterwards call reset() to rebuild it.
     *
     * @return object
     */
    public function api()
    {
        if ($this->api === null) {
            $configuration = $this->configuration();
            $transport = $this->transport($configuration);
            $apis = [];
            foreach (static::api_classes() as $class)
                $apis[] = new $class($configuration, $transport);
            $this->api = new Api($apis);
        }
        return $this->api;
    }

    /**
     * The HTTP client the SDK api classes are given.
     *
     * Null lets each of them build the SDK's own client, which is what
     * happens unless $verify asks for something the SDK cannot express; in
     * that case the SDK's client is built once, its configuration is read
     * off it - handler stack, timeouts, proxy and headers included - and a
     * client is rebuilt from it with the verification setting added.
     *
     * @param ClientConfiguration $configuration The SDK configuration.
     * @return \GuzzleHttp\ClientInterface|null
     */
    protected function transport(ClientConfiguration $configuration)
    {
        if ($this->verify === true)
            return null;
        $client = new HttpClient($configuration);
        $config = method_exists($client, 'getConfig') ? (array)@$client->getConfig() : [];
        return new \GuzzleHttp\Client(array_merge($config, ['verify' => $this->verify]));
    }

    /**
     * Drops the SDK api object, so that the next call builds a new one with
     * the current settings.
     *
     * @return $this
     */
    public function reset()
    {
        $this->api = null;
        return $this;
    }

    /**
     * Sets the proxy and rebuilds the SDK configuration around it.
     *
     * @param string|null $proxy A proxy url, or null to stop using one.
     * @return $this
     */
    public function through($proxy)
    {
        parent::through($proxy);
        return $this->reset();
    }

    /**
     * Calls a method of the SDK api and reads the answer into the shared
     * response shape.
     *
     * @param string $method The SDK method.
     * @param array $arguments Its arguments, in order.
     * @param string $auth AUTH_NONE for a public endpoint, AUTH_SIGNED for
     *                     one that needs the key and the secret.
     * @return array
     */
    public function call(string $method, array $arguments = [], string $auth = self::AUTH_NONE): array
    {
        $refusal = $this->missing($auth);
        if ($refusal)
            return $this->refuse($refusal[0], $refusal[1]);

        $started = microtime(true);
        try {
            $answer = $this->api()->{$method}(...$arguments);
            $this->last = $answer;
            return $this->read($answer, round(microtime(true) - $started, 3));
        } catch (ApiException $exception) {
            return $this->failed($exception, round(microtime(true) - $started, 3));
        } catch (\Throwable $exception) {
            return $this->broke($exception, round(microtime(true) - $started, 3));
        }
    }

    /**
     * Says what a call needs and does not have.
     *
     * @param string $auth One of the AUTH_* types.
     * @return array|null [code, message] or null when the call can be made.
     */
    protected function missing(string $auth)
    {
        if ($auth === static::AUTH_NONE)
            return null;
        if ($this->public && static::URL_DATA && $this->url() === static::URL_DATA)
            return [-1002, 'The market data base url serves public data only; use the main one for a signed call.'];
        if (!$this->key)
            return [-2015, Codes::message(-2015) ?: 'The request requires an API key.'];
        if ($auth === static::AUTH_SIGNED && !$this->secret)
            return [-1022, 'The request requires an API secret to sign with.'];
        return null;
    }

    /**
     * Reads a successful SDK answer.
     *
     * @param mixed $answer What the SDK returned.
     * @param float $time How long the call took, in seconds.
     * @return array
     */
    protected function read($answer, float $time): array
    {
        $http = 200;
        $limits = null;
        $data = $answer;
        if ($answer instanceof ApiResponse) {
            $http = (int)$answer->getStatusCode();
            $limits = static::rate_limits($answer->getRateLimits());
            $data = $answer->getData();
        }
        return Response::make([
            'status' => true,
            'exchange' => static::EXCHANGE,
            'section' => static::SECTION,
            'http' => $http,
            'data' => static::plain($data),
            'limits' => $limits,
            'time' => $time,
            'raw' => $answer,
        ]);
    }

    /**
     * Reads an answer the exchange itself refused, which carries a Binance
     * code and message in its body.
     *
     * @param ApiException $exception What the SDK threw.
     * @param float $time How long the call took, in seconds.
     * @return array
     */
    protected function failed(ApiException $exception, float $time): array
    {
        $http = (int)$exception->getCode();
        $body = $exception->getResponseBody();
        $payload = is_string($body) ? json_decode($body, true) : $body;
        if (is_object($payload))
            $payload = json_decode((string)json_encode($payload), true);
        $code = is_array($payload) && isset($payload['code']) ? $payload['code'] : null;
        $message = is_array($payload) && !empty($payload['msg']) ? $payload['msg'] : $exception->getMessage();

        $response = Response::make([
            'status' => false,
            'exchange' => static::EXCHANGE,
            'section' => static::SECTION,
            'http' => $http,
            'code' => $code,
            'tag' => $code === null ? null : Codes::tag($code),
            'cause' => $code === null ? null : Codes::cause($code),
            'message' => $message ?: ($code === null ? null : Codes::message($code)),
            'error' => $payload ?: $body,
            'limits' => static::limits_of($exception->getResponseHeaders()),
            'rate_limited' => Response::is_rate_limited($http) || ($code !== null && Codes::is_rate_limited($code)),
            'banned' => $http === 418,
            'unknown' => Response::is_unknown($http) || ($code !== null && Codes::is_unknown_state($code)),
            'auth_failed' => $code !== null && Codes::is_auth_failed($code),
            'time' => $time,
            'raw' => $exception,
        ]);
        if ($this->throw)
            throw $this->exception($response);
        return $response;
    }

    /**
     * Reads a failure that never reached the exchange: a connection that was
     * refused, a timeout, a proxy that did not answer.
     *
     * @param \Throwable $exception What was thrown.
     * @param float $time How long the call took, in seconds.
     * @return array
     */
    protected function broke(\Throwable $exception, float $time): array
    {
        $response = Response::make([
            'status' => false,
            'exchange' => static::EXCHANGE,
            'section' => static::SECTION,
            'http' => 0,
            'code' => -1001,
            'tag' => Codes::tag(-1001),
            'cause' => Codes::cause(-1001),
            'message' => $exception->getMessage(),
            'unknown' => true,
            'time' => $time,
            'raw' => $exception,
        ]);
        if ($this->throw)
            throw $this->exception($response);
        return $response;
    }

    /**
     * Turns an SDK model, or a list of them, into plain arrays, so that a
     * caller reads every exchange's data the same way.
     *
     * The generated models need several ways in, and none of them covers
     * all: a oneOf response only gives its payload through getInstance(), a
     * list response holds its rows in getItems(), a leaf model serializes
     * through json_encode or __toString, and a plain DTO such as a rate
     * limit gives nothing but its getters. They are tried in that order.
     *
     * @param mixed $data What the SDK returned.
     * @return mixed
     */
    public static function plain($data)
    {
        if (is_array($data)) {
            $out = [];
            foreach ($data as $index => $value)
                $out[$index] = static::plain($value);
            return $out;
        }
        if (!is_object($data))
            return $data;
        if ($data instanceof \UnitEnum)
            return $data instanceof \BackedEnum ? $data->value : $data->name;

        if (method_exists($data, 'getInstance')) {
            $instance = @$data->getInstance();
            if ($instance !== null && $instance !== $data)
                return static::plain($instance);
        }
        if ($data instanceof \JsonSerializable)
            return static::plain($data->jsonSerialize());
        if (method_exists($data, 'getItems')) {
            $items = @$data->getItems();
            if (is_array($items))
                return static::plain($items);
        }
        $decoded = json_decode((string)json_encode($data), true);
        if (static::filled($decoded))
            return $decoded;
        if (method_exists($data, '__toString')) {
            $decoded = json_decode((string)$data, true);
            if (static::filled($decoded))
                return $decoded;
        }
        $read = static::getters($data);
        if (static::filled($read))
            return $read;
        return $decoded === null ? $data : $decoded;
    }

    /**
     * Reads an object through its getters, for a model that serializes to
     * nothing.
     *
     * @param object $data The model.
     * @return array name => value, with the getters that say nothing about
     *               the model itself left out.
     */
    protected static function getters($data): array
    {
        $skip = ['getItemType', 'getComposedSchemas', 'getItems', 'getModelName', 'getInstance',
                 'getAllowableEnumValues', 'getOpenAPITypes', 'getOpenAPIFormats', 'getAttributeMap',
                 'getSetters', 'getGetters'];
        $out = [];
        foreach (get_class_methods($data) as $method) {
            if (strpos($method, 'get') !== 0 || in_array($method, $skip, true))
                continue;
            try {
                $reflection = new \ReflectionMethod($data, $method);
                if ($reflection->getNumberOfRequiredParameters() > 0 || !$reflection->isPublic())
                    continue;
                $value = $data->{$method}();
            } catch (\Throwable $exception) {
                continue;
            }
            if ($value === null)
                continue;
            $out[lcfirst(substr($method, 3))] = static::plain($value);
        }
        return $out;
    }

    /**
     * Tells whether a decoded payload carries anything, which is how an
     * empty serialization of a model is told from a real empty answer.
     *
     * @param mixed $decoded The decoded payload.
     * @return bool
     */
    protected static function filled($decoded): bool
    {
        return $decoded !== null && $decoded !== [] && $decoded !== new \stdClass();
    }

    /**
     * Reads the rate limits the SDK parsed out of the answer.
     *
     * @param mixed $limits What getRateLimits() returned.
     * @return array|null
     */
    protected static function rate_limits($limits)
    {
        if (!$limits)
            return null;
        $rows = [];
        foreach ((array)$limits as $limit)
            $rows[] = static::plain($limit);
        return $rows ?: null;
    }

    /**
     * Reads the used-weight headers out of a refused answer, which is what
     * tells a caller how close to the limit it is.
     *
     * @param array|null $headers The response headers.
     * @return array|null
     */
    protected static function limits_of($headers)
    {
        if (!is_array($headers))
            return null;
        $rows = [];
        foreach ($headers as $name => $value)
            if (stripos((string)$name, 'x-mbx-used-weight') === 0 || stripos((string)$name, 'x-mbx-order-count') === 0)
                $rows[strtolower((string)$name)] = is_array($value) ? reset($value) : $value;
        return $rows ?: null;
    }

    /**
     * Tests the connectivity of the section.
     *
     * @return array
     */
    public function ping(): array
    {
        return $this->call(static::PING_METHOD);
    }

    /**
     * Reads the exchange's clock.
     *
     * @return array
     */
    public function time(): array
    {
        return $this->call(static::TIME_METHOD);
    }

    /**
     * The SDK methods that test the connection and read the clock; the
     * futures section names both of them differently.
     */
    const PING_METHOD = 'ping';
    const TIME_METHOD = 'time';
}
