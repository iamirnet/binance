<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The Binance return codes this connector names and classifies. The server
 * sends them negative; every lookup is done on the absolute value, so both
 * forms work. A code outside the table still reaches the caller untouched
 * in the response, only without a tag.
 */

namespace iAmirNet\Binance;

use iAmirNet\Exchange\Contracts\Codes as Contract;

class Codes implements Contract
{
    /**
     * @var array code => [tag, message, cause]
     */
    const CODES = [
        1000 => ['UNKNOWN', 'An unknown error occurred while processing the request', 'An unknown error occurred while processing the request'],
        1001 => ['DISCONNECTED', 'Internal error; unable to process your request', 'The connection to the matching engine was lost'],
        1002 => ['UNAUTHORIZED', 'You are not authorized to execute this request', 'The API key is missing or has no permission for it'],
        1003 => ['TOO_MANY_REQUESTS', 'Too many requests queued', 'The request weight or the request rate limit was exceeded'],
        1004 => ['DUPLICATE_IP', 'This IP is already on the white list', 'The IP is already allowed'],
        1006 => ['UNEXPECTED_RESP', 'An unexpected response was received from the message bus', 'The execution status is unknown'],
        1007 => ['TIMEOUT', 'Timeout waiting for response from backend server', 'The send status is unknown and the execution status is unknown'],
        1008 => ['SERVER_BUSY', 'Server is currently overloaded with other requests', 'The spot server is busy; retry in a few minutes'],
        1013 => ['INVALID_MESSAGE', 'The request is rejected by a filter', 'A symbol filter such as price, lot size or notional refused it'],
        1014 => ['UNKNOWN_ORDER_COMPOSITION', 'Unsupported order combination', 'The combination of order fields is not allowed'],
        1015 => ['TOO_MANY_ORDERS', 'Too many new orders', 'The order rate limit of the symbol or the account was exceeded'],
        1016 => ['SERVICE_SHUTTING_DOWN', 'This service is no longer available', 'The service is shutting down'],
        1020 => ['UNSUPPORTED_OPERATION', 'This operation is not supported', 'The endpoint does not support the operation'],
        1021 => ['INVALID_TIMESTAMP', 'Timestamp for this request is outside of the recvWindow', 'The local clock is off, or the request took too long'],
        1022 => ['INVALID_SIGNATURE', 'Signature for this request is not valid', 'The signature or the secret is wrong'],
        1099 => ['NOT_FOUND', 'Not found, authenticated or authorized', 'The resource or the user was not found'],
        1100 => ['ILLEGAL_CHARS', 'Illegal characters found in a parameter', 'A parameter carries characters the endpoint refuses'],
        1101 => ['TOO_MANY_PARAMETERS', 'Too many parameters sent for this endpoint', 'A parameter was sent twice, or too many were sent'],
        1102 => ['MANDATORY_PARAM_EMPTY_OR_MALFORMED', 'A mandatory parameter was not sent, was empty or malformed', 'A required parameter is missing'],
        1103 => ['UNKNOWN_PARAM', 'An unknown parameter was sent', 'The endpoint does not know one of the parameters'],
        1104 => ['UNREAD_PARAMETERS', 'Not all sent parameters were read', 'A parameter that was sent is not used by the endpoint'],
        1105 => ['PARAM_EMPTY', 'A parameter was empty', 'A parameter was sent with no value'],
        1106 => ['PARAM_NOT_REQUIRED', 'A parameter was sent when not required', 'The endpoint does not accept that parameter'],
        1111 => ['BAD_PRECISION', 'Precision is over the maximum defined for this asset', 'The price or the quantity has too many decimals'],
        1112 => ['NO_DEPTH', 'No orders on book for symbol', 'The order book of the symbol is empty'],
        1114 => ['TIF_NOT_REQUIRED', 'TimeInForce parameter sent when not required', 'The order type does not take a time in force'],
        1115 => ['INVALID_TIF', 'Invalid timeInForce', 'The time in force is not one the endpoint accepts'],
        1116 => ['INVALID_ORDER_TYPE', 'Invalid orderType', 'The order type is not one the endpoint accepts'],
        1117 => ['INVALID_SIDE', 'Invalid side', 'The side is neither BUY nor SELL'],
        1118 => ['EMPTY_NEW_CL_ORD_ID', 'New client order ID was empty', 'newClientOrderId was sent empty'],
        1119 => ['EMPTY_ORG_CL_ORD_ID', 'Original client order ID was empty', 'origClientOrderId was sent empty'],
        1120 => ['BAD_INTERVAL', 'Invalid interval', 'The candle interval is not one the endpoint accepts'],
        1121 => ['BAD_SYMBOL', 'Invalid symbol', 'The symbol does not exist or is spelled wrong'],
        1125 => ['INVALID_LISTEN_KEY', 'This listenKey does not exist', 'The user data stream key expired or was closed'],
        1127 => ['MORE_THAN_XX_HOURS', 'Lookup interval is too big', 'The time range asked for is wider than the endpoint allows'],
        1128 => ['OPTIONAL_PARAMS_BAD_COMBO', 'Combination of optional parameters invalid', 'Two optional parameters cannot be used together'],
        1130 => ['INVALID_PARAMETER', 'Invalid data sent for a parameter', 'A parameter value is not valid for the endpoint'],
        1131 => ['BAD_RECV_WINDOW', 'recvWindow must be less than 60000', 'The receive window asked for is too wide'],
        2010 => ['NEW_ORDER_REJECTED', 'New order rejected', 'The matching engine refused the new order'],
        2011 => ['CANCEL_REJECTED', 'Cancel order rejected', 'The matching engine refused the cancellation'],
        2013 => ['NO_SUCH_ORDER', 'Order does not exist', 'The order id or the client order id matches nothing'],
        2014 => ['BAD_API_KEY_FMT', 'API-key format invalid', 'The API key is malformed'],
        2015 => ['REJECTED_MBX_KEY', 'Invalid API-key, IP, or permissions for action', 'The key, the IP allow list or the key permissions refused it'],
        2016 => ['NO_TRADING_WINDOW', 'No trading window could be found for the symbol', 'Try ticker/24hrs instead'],
        2018 => ['BALANCE_NOT_SUFFICIENT', 'Balance is insufficient', 'The account does not have enough free balance'],
        2019 => ['MARGIN_NOT_SUFFICIENT', 'Margin is insufficient', 'The position does not have enough margin'],
        2020 => ['UNABLE_TO_FILL', 'Unable to fill', 'The order could not be filled under its own conditions'],
        2021 => ['ORDER_WOULD_IMMEDIATELY_TRIGGER', 'Order would immediately trigger', 'The trigger price is on the wrong side of the mark price'],
        2022 => ['REDUCE_ONLY_REJECT', 'ReduceOnly Order is rejected', 'A reduce-only order cannot be placed here'],
        2024 => ['POSITION_NOT_SUFFICIENT', 'Position is not sufficient', 'The position is smaller than the order'],
        2025 => ['MAX_OPEN_ORDER_EXCEEDED', 'Reach max open order limit', 'The account has too many open orders'],
        2026 => ['REDUCE_ONLY_ORDER_TYPE_NOT_SUPPORTED', 'This OrderType is not supported when reduceOnly', 'The order type cannot be reduce-only'],
        2027 => ['MAX_LEVERAGE_RATIO', 'Exceeded the maximum allowable position at current leverage', 'Lower the leverage or the size'],
        2028 => ['MIN_LEVERAGE_RATIO', 'Leverage is smaller than permitted', 'Raise the leverage'],
        4028 => ['INVALID_LEVERAGE', 'Leverage is not valid', 'The leverage is outside the brackets of the symbol'],
        4046 => ['NO_NEED_TO_CHANGE_MARGIN_TYPE', 'No need to change margin type', 'The margin type is already the one asked for'],
        4059 => ['NO_NEED_TO_CHANGE_POSITION_SIDE', 'No need to change position side', 'The position mode is already the one asked for'],
        4061 => ['ORDER_SIDE_NOT_MATCH', "Order's position side does not match user's setting", 'The position side conflicts with the account mode'],
        4131 => ['MARKET_ORDER_REJECT', 'The counterparty best price does not meet the PERCENT_PRICE filter limit', 'The book is too thin for a market order'],
    ];

    /**
     * Codes that leave the request in an unknown state: the caller must
     * confirm the outcome instead of resending.
     */
    const UNKNOWN_STATE = [1001, 1006, 1007, 1008];

    /**
     * Codes that mean a limit on requests or orders was hit.
     */
    const RATE_LIMITED = [1003, 1015];

    /**
     * Codes that mean the key, the signature, the timestamp or the IP were
     * refused.
     */
    const AUTH_FAILED = [1002, 1021, 1022, 2014, 2015];

    /**
     * Codes that mean the account cannot cover the order.
     */
    const NOT_ENOUGH = [2018, 2019, 2024];

    /**
     * Returns the tag of a return code, e.g. 'INVALID_SIGNATURE'.
     *
     * @param int|string $code The code as the server sent it.
     * @return string|null The tag, or null for a code outside the table.
     */
    public static function tag($code)
    {
        $row = static::row($code);
        return $row ? $row[0] : null;
    }

    /**
     * Returns the message of a return code.
     *
     * @param int|string $code The code as the server sent it.
     * @return string|null The message, or null for a code outside the table.
     */
    public static function message($code)
    {
        $row = static::row($code);
        return $row ? $row[1] : null;
    }

    /**
     * Returns the cause of a return code.
     *
     * @param int|string $code The code as the server sent it.
     * @return string|null The cause, or null for a code outside the table.
     */
    public static function cause($code)
    {
        $row = static::row($code);
        return $row ? $row[2] : null;
    }

    /**
     * Returns the whole row of a return code.
     *
     * @param int|string $code The code as the server sent it.
     * @return array|null [tag, message, cause] or null when unknown.
     */
    public static function row($code)
    {
        $key = abs((int)$code);
        return isset(static::CODES[$key]) ? static::CODES[$key] : null;
    }

    /**
     * Tells whether a code leaves the request in an unknown state.
     *
     * @param int|string $code The code as the server sent it.
     * @return bool
     */
    public static function is_unknown_state($code): bool
    {
        return in_array(abs((int)$code), static::UNKNOWN_STATE, true);
    }

    /**
     * Tells whether a code means a request or order limit was hit.
     *
     * @param int|string $code The code as the server sent it.
     * @return bool
     */
    public static function is_rate_limited($code): bool
    {
        return in_array(abs((int)$code), static::RATE_LIMITED, true);
    }

    /**
     * Tells whether a code means authentication itself was refused.
     *
     * @param int|string $code The code as the server sent it.
     * @return bool
     */
    public static function is_auth_failed($code): bool
    {
        return in_array(abs((int)$code), static::AUTH_FAILED, true);
    }

    /**
     * Tells whether a code means the balance or the margin was not enough.
     *
     * @param int|string $code The code as the server sent it.
     * @return bool
     */
    public static function is_not_enough($code): bool
    {
        return in_array(abs((int)$code), static::NOT_ENOUGH, true);
    }
}
