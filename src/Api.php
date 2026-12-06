<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * Routes a call to whichever of the SDK's api classes implements it.
 *
 * The SDK ships one aggregate class per section, but that aggregate builds
 * its own HTTP client and takes no other one, so a connector that has to
 * hand Guzzle an option of its own - a CA bundle, or no verification at all
 * behind a TLS-inspecting proxy - cannot use it. The leaf classes do accept
 * a client, so this object holds them and forwards each call to the one
 * that has the method.
 */

namespace iAmirNet\Binance;

class Api
{
    /**
     * @var array The SDK api objects, in the order they are searched.
     */
    public $apis = [];

    /**
     * @var array method name => the api object that has it.
     */
    protected $found = [];

    /**
     * @param array $apis The SDK api objects.
     */
    public function __construct(array $apis)
    {
        $this->apis = array_values(array_filter($apis));
    }

    /**
     * Forwards a call to the api that implements it.
     *
     * @param string $method The SDK method.
     * @param array $arguments Its arguments.
     * @return mixed What the SDK returned.
     * @throws \BadMethodCallException When no api has the method.
     */
    public function __call(string $method, array $arguments)
    {
        if (!isset($this->found[$method])) {
            foreach ($this->apis as $api)
                if (method_exists($api, $method)) {
                    $this->found[$method] = $api;
                    break;
                }
        }
        if (!isset($this->found[$method]))
            throw new \BadMethodCallException("No Binance api of this section has the method '{$method}'.");
        return $this->found[$method]->{$method}(...$arguments);
    }

    /**
     * Tells whether any of the apis has a method.
     *
     * @param string $method The SDK method.
     * @return bool
     */
    public function has(string $method): bool
    {
        foreach ($this->apis as $api)
            if (method_exists($api, $method))
                return true;
        return false;
    }
}
