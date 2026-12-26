<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\System\Library\Tools;

use Ngenius\NgeniusCommon\Formatter\ValueFormatter;
use Ngenius\NgeniusCommon\Processor\ApiProcessor;

/**
 * Validate class
 */
class Validate
{
    public const LINKS_LITERAL    = "_links";
    public const EMBEDDED_LITERAL = "_embedded";
    public const CAPTURE_LITERAL  = "cnp:capture";
    public const REFUND_LITERAL   = "cnp:refund";
    public const REVERSAL_STATES  = ['REVERSED', 'REFUNDED'];

    public const INVALID_RESPONSE_LITERAL = 'Invalid response from payment gateway.';
    public const CHECK_PORTAL_LITERAL     = 'Please check the transaction in the N-Genius portal before retrying.';
    public const UNREADABLE_LITERAL       = self::INVALID_RESPONSE_LITERAL . ' ' . self::CHECK_PORTAL_LITERAL;

    /**
     * Extracts KSA payment wallet metadata (Samsung Pay / MADA) from an
     * N-Genius API response.
     *
     * N-Genius returns `isSaudiPaymentEnabled` / `isSamsungPayV2` at the
     * *order root* level, while `maskedVirtualPan` can additionally appear
     * nested under `_embedded.payment[0]` or `_embedded.payment[0].paymentMethod`
     * depending on the endpoint (order creation, order status, capture...).
     *
     * This performs a waterfall lookup, checking the order root first and
     * only falling back to the nested payment/paymentMethod objects when the
     * root value is absent:
     *   1. $response[<field>]                                   (order root)
     *   2. $response._embedded.payment[0][<field>]              (nested payment)
     *   3. $response.paymentMethod[<field>]                     (root paymentMethod)
     *   4. $response._embedded.payment[0].paymentMethod[<field>] (nested paymentMethod)
     *
     * Uses isset()/null coalescing throughout so no "Undefined array key"
     * warnings are ever thrown when the fields are absent (standard UAE
     * orders or non-wallet KSA payments).
     *
     * @param array $response
     *
     * @return array{is_saudi_payment_enabled: ?int, is_samsung_pay_v2: ?int, masked_virtual_pan: ?string}
     */
    public static function extractWalletMetadata(array $response): array
    {
        $payment             = $response[self::EMBEDDED_LITERAL]['payment'][0] ?? [];
        $rootPaymentMethod   = $response['paymentMethod'] ?? [];
        $nestedPaymentMethod = $payment['paymentMethod'] ?? [];

        $rawIsSaudi = $response['isSaudiPaymentEnabled']
            ?? $payment['isSaudiPaymentEnabled']
            ?? $rootPaymentMethod['isSaudiPaymentEnabled']
            ?? $nestedPaymentMethod['isSaudiPaymentEnabled']
            ?? null;

        $rawIsSamsung = $response['isSamsungPayV2']
            ?? $payment['isSamsungPayV2']
            ?? $rootPaymentMethod['isSamsungPayV2']
            ?? $nestedPaymentMethod['isSamsungPayV2']
            ?? null;

        $rawMaskedPan = $response['maskedVirtualPan']
            ?? $payment['maskedVirtualPan']
            ?? $rootPaymentMethod['maskedVirtualPan']
            ?? $nestedPaymentMethod['maskedVirtualPan']
            ?? null;

        return [
            'is_saudi_payment_enabled' => isset($rawIsSaudi) ? (int)(bool)$rawIsSaudi : null,
            'is_samsung_pay_v2'        => isset($rawIsSamsung) ? (int)(bool)$rawIsSamsung : null,
            'masked_virtual_pan'       => ($rawMaskedPan !== null && $rawMaskedPan !== '') ? (string)$rawMaskedPan : null,
        ];
    }


    /**
     * Builds a diagnostic debug-log entry summarising the KSA payment wallet
     * metadata fields (Samsung Pay / MADA) found in a raw N-Genius API
     * response (order status checks, webhooks/redirect callbacks, capture,
     * etc.).
     *
     * IMPORTANT: this intentionally NEVER logs the raw payload body. No
     * `_embedded` arrays, payment hrefs, customer PII, or masked PANs are
     * dumped - only explicit sentinel markers indicating whether the API
     * *omitted* a field (`KEY_MISSING`) versus returned an actual (possibly
     * falsy, e.g. `false`/`0`) value for each of the three wallet metadata
     * keys.
     *
     * This is read-only/diagnostic - it never throws, even if $response is
     * empty or malformed, since array key lookups all go through
     * array_key_exists()/null coalescing.
     *
     * @param string $context  Human readable label identifying the call site
     *                         (e.g. "Order Status Check / Webhook").
     * @param array  $response Decoded (associative array) API response payload.
     *
     * @return string
     */
    public static function formatDebugPayload(string $context, array $response): string
    {
        $payment             = $response[self::EMBEDDED_LITERAL]['payment'][0] ?? [];
        $rootPaymentMethod   = $response['paymentMethod'] ?? [];
        $nestedPaymentMethod = $payment['paymentMethod'] ?? [];

        // Checks the same waterfall order as extractWalletMetadata() so the
        // sentinel reflects exactly where (if anywhere) the value was found.
        $sentinel = static function (string $key) use ($response, $payment, $rootPaymentMethod, $nestedPaymentMethod): string {
            foreach ([$response, $payment, $rootPaymentMethod, $nestedPaymentMethod] as $source) {
                if (array_key_exists($key, $source)) {
                    return var_export($source[$key], true);
                }
            }

            return 'KEY_MISSING';
        };

        return sprintf(
            'N-GENIUS DEBUG [%s]' . PHP_EOL
            . 'isSaudiPaymentEnabled: %s | isSamsungPayV2: %s | maskedVirtualPan: %s',
            $context,
            $sentinel('isSaudiPaymentEnabled'),
            $sentinel('isSamsungPayV2'),
            $sentinel('maskedVirtualPan')
        );
    }

    /**
     * Validation for token
     *
     * @param string $response_enc
     *
     * @return string|array
     */
    public static function tokenValidate(string $response_enc): string|array
    {
        $response = json_decode($response_enc);

        if (!($response instanceof \stdClass)) {
            return ['error' => self::INVALID_RESPONSE_LITERAL];
        }

        if (isset($response->access_token) && is_string($response->access_token) && $response->access_token !== '') {
            return $response->access_token;
        }

        $message = $response->errors[0]->message ?? null;

        return ['error' => is_string($message) && $message !== '' ? $message : self::INVALID_RESPONSE_LITERAL];
    }

    /**
     * Validation for sale and authorize
     *
     * @param string $response_enc
     *
     * @return bool|array|string
     */

    public static function paymentUrlValidate(string $response_enc): bool|array|string
    {
        if ($response_enc) {
            $response = json_decode($response_enc, true);
            if (isset($response['errors']) && is_array($response['errors'])) {
                return $response['errors'][0]['message'] ?? 'Failed';
            } elseif (isset($response[self::LINKS_LITERAL]['payment']['href'])) {
                $data              = [];
                $data['reference'] = $response['reference'] ?? '';
                $data['action']    = $response['action'] ?? '';
                $data['state']     = $response[self::EMBEDDED_LITERAL]['payment'][0]['state'] ?? '';
                $data              = array_merge($data, self::extractWalletMetadata($response));

                return ['url' => $response[self::LINKS_LITERAL]['payment']['href'], 'data' => $data];
            }
        }

        return false;
    }

    /**
     * Validation for order details
     *
     * Returns the decoded order, the gateway's error message, or false when
     * the reply is empty or is not a JSON object (unreadable).
     *
     * @param string $response_enc
     *
     * @return array|false|string
     */
    public static function orderValidate(string $response_enc): array|false|string
    {
        if ($response_enc) {
            $response = json_decode($response_enc, true);
            if (!is_array($response)) {
                return false;
            }
            if (isset($response['errors']) && is_array($response['errors'])) {
                return $response['errors'][0]['message'] ?? 'Failed';
            } else {
                return $response;
            }
        } else {
            return false;
        }
    }

    /**
     * Validation for void
     *
     * @param string $response_enc
     *
     * @return mixed|string|string[]
     */
    public static function voidValidate(string $response_enc): mixed
    {
        if ($response_enc) {
            $response = json_decode($response_enc, true);

            if (!is_array($response)) {
                return self::UNREADABLE_LITERAL;
            }

            if (isset($response['errors']) && is_array($response['errors'])) {
                return $response['errors'][0]['message'] ?? 'Failed';
            } else {
                return [
                    'state' => $response['state'] ?? ''
                ];
            }
        } else {
            return self::UNREADABLE_LITERAL;
        }
    }

    /**
     * Validation for capture
     *
     * @param string $response_enc
     *
     * @return array|mixed|string
     */
    public static function captureValidate(string $response_enc): mixed
    {
        if (!$response_enc) {
            return self::UNREADABLE_LITERAL;
        }
        $response = json_decode($response_enc, true);
        if (isset($response['errors']) && is_array($response['errors'])) {
            return $response['errors'][0]['message'] ?? 'Failed';
        }

        if (
            !is_array($response)
            || !isset($response['amount']['currencyCode'])
            || !is_string($response['amount']['currencyCode'])
        ) {
            return self::UNREADABLE_LITERAL;
        }

        $currencyCode = $response['amount']['currencyCode'];

        $amount = 0;
        if (isset($response[self::EMBEDDED_LITERAL][self::CAPTURE_LITERAL])
            && is_array($response[self::EMBEDDED_LITERAL][self::CAPTURE_LITERAL])
        ) {
            foreach ($response[self::EMBEDDED_LITERAL][self::CAPTURE_LITERAL] as $capture) {
                $last_transaction = end($response[self::EMBEDDED_LITERAL][self::CAPTURE_LITERAL]);
                if (isset($capture['state']) && ('SUCCESS' === $capture['state'])
                    && isset($capture['amount']['value'])
                ) {
                    $amount += $capture['amount']['value'];
                }
            }
        }

        $captured_amt = 0.00;
        if (isset($last_transaction['state']) && ('SUCCESS' === $last_transaction['state'])
            && isset($last_transaction['amount']['value'])
        ) {
            $captured_amt = ValueFormatter::intToFloatRepresentation(
                $currencyCode,
                $last_transaction['amount']['value']
            );
        }

        $transaction_id = '';
        if (isset($last_transaction[self::LINKS_LITERAL]['self']['href'])) {
            $transaction_arr = explode('/', $last_transaction[self::LINKS_LITERAL]['self']['href']);
            $transaction_id  = end($transaction_arr);
        }
        $amount = ($amount > 0) ? ValueFormatter::intToFloatRepresentation($currencyCode, $amount) : 0;
        $state  = $response['state'] ?? '';

        // The newest capture must be accepted by the gateway, or the payment
        // must report a captured state, before anything is recorded.
        if (
            !(isset($last_transaction['state']) && 'SUCCESS' === $last_transaction['state'])
            && !in_array($state, ['CAPTURED', 'PARTIALLY_CAPTURED'], true)
        ) {
            return 'Capture was not confirmed by the payment gateway (state: '
                   . (is_string($state) && $state !== '' ? $state : 'unknown')
                   . '). ' . self::CHECK_PORTAL_LITERAL;
        }

        return array_merge(
            [
                'total_captured' => $amount,
                'captured_amt'   => $captured_amt,
                'state'          => $state,
                'transaction_id' => $transaction_id,
            ],
            self::extractWalletMetadata($response)
        );
    }

    /**
     * refundValidate
     *
     * @param string $response_enc
     *
     * @return array|mixed|string
     */
    public static function refundValidate(string $response_enc): mixed
    {
        if (!$response_enc) {
            return self::UNREADABLE_LITERAL;
        }
        $response = json_decode($response_enc, true);
        if (isset($response['errors']) && is_array($response['errors'])) {
            return $response['errors'][0]['message'] ?? 'Failed';
        }

        if (
            !is_array($response)
            || !isset($response['amount']['currencyCode'], $response['amount']['value'])
            || !is_string($response['amount']['currencyCode'])
            || !is_numeric($response['amount']['value'])
        ) {
            return self::UNREADABLE_LITERAL;
        }

        $currencyCode = $response['amount']['currencyCode'];

        $capturedAmount = ValueFormatter::intToFloatRepresentation($currencyCode, $response['amount']['value']);

        $pending      = false;
        $refunded_amt = 0;
        if (isset($response[self::EMBEDDED_LITERAL][self::REFUND_LITERAL])
            && is_array($response[self::EMBEDDED_LITERAL][self::REFUND_LITERAL])
        ) {
            $transaction_arr = end($response[self::EMBEDDED_LITERAL][self::REFUND_LITERAL]);
            $lastState       = is_array($transaction_arr) ? ($transaction_arr['state'] ?? '') : '';
            $pending         = 'REQUESTED' === $lastState
                               && isset($transaction_arr[self::LINKS_LITERAL]['cnp:china_union_pay_results']);

            // The newest refund must be accepted by the gateway (or be an
            // asynchronous China UnionPay request) before anything is recorded.
            if ('SUCCESS' !== $lastState && !$pending) {
                return 'Refund was not confirmed by the payment gateway (state: '
                       . (is_string($lastState) && $lastState !== '' ? $lastState : 'unknown')
                       . '). ' . self::CHECK_PORTAL_LITERAL;
            }

            foreach ($response[self::EMBEDDED_LITERAL][self::REFUND_LITERAL] as $refund) {
                if (isset($refund['state']) && ('SUCCESS' === $refund['state'] ||
                                                (isset($refund[self::LINKS_LITERAL]['cnp:china_union_pay_results'])
                                                 && $refund['state'] == 'REQUESTED')) && isset($refund['amount']['value'])
                ) {
                    $refunded_amt += $refund['amount']['value'];
                }
            }
        } elseif (in_array($response['state'] ?? '', self::REVERSAL_STATES, true)) {
            $refunded_amt = $response['amount']['value'];
        } else {
            return 'Refund could not be confirmed by the payment gateway. ' . self::CHECK_PORTAL_LITERAL;
        }

        $refunded_amt = ValueFormatter::intToFloatRepresentation($currencyCode, $refunded_amt);

        if (isset($transaction_arr['state']) && ('SUCCESS' === $transaction_arr['state'] ||
                                                 (isset($transaction_arr[self::LINKS_LITERAL]['cnp:china_union_pay_results'])
                                                  && $transaction_arr['state'] == 'REQUESTED'))
            && isset($transaction_arr['amount']['value'])
        ) {
            $last_refunded_amt = ValueFormatter::intToFloatRepresentation(
                $currencyCode,
                $transaction_arr['amount']['value']
            );
        } else {
            $last_refunded_amt = $refunded_amt;
        }

        if (isset($transaction_arr[self::LINKS_LITERAL]['self']['href'])) {
            $transaction_arr = explode('/', $transaction_arr[self::LINKS_LITERAL]['self']['href']);
            $transaction_id  = end($transaction_arr);
        } else {
            $transaction_id = $response['reference'] ?? '';
        }

        return [
            'captured_amt'   => $capturedAmount,
            'total_refunded' => $refunded_amt,
            'refunded_amt'   => $last_refunded_amt,
            'state'          => $response['state'] ?? '',
            'transaction_id' => $transaction_id,
            'pending'        => $pending,
        ];
    }
}
