<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\System\Library\Tools;

use Ngenius\NgeniusCommon\Formatter\ValueFormatter;
use Ngenius\NgeniusCommon\NgeniusUtilities;

require_once __DIR__ . '/aft_name_parser.php';

use Opencart\System\Library\Tools\AftNameParser;

/**
 * Request class
 */
class Request
{
    /**
     *
     * @var \Opencart\System\Library\Ngenius library class
     */
    private \Opencart\System\Library\Ngenius $library;
    public const REDIRECT_EXTENSION_LITERAL = "extension/ngenius/payment/ngenius";
    public const CANCEL_EXTENSION_LITERAL   = "extension/ngenius/payment/ngenius|cancel";

    /**
     *
     * @param \Opencart\System\Library\Ngenius $library
     */
    public function __construct(\Opencart\System\Library\Ngenius $library)
    {
        $this->library = $library;
    }

    /**
     * Request array for token
     *
     * @return array
     */
    public function tokenRequest(): array
    {
        return [
            'method' => 'POST',
            'uri'    => $this->library->getTokenRequestURL()
        ];
    }

    /**
     * Request array for sale
     *
     * @param array $order
     *
     * @return array
     */
    public function saleRequest(array $order, array $aftData = []): array
    {
        return $this->actionRequest($order, 'SALE', $aftData);
    }

    /**
     * Request array for purchase
     *
     * @param array $order
     *
     * @return array
     */
    public function purchaseRequest(array $order, array $aftData = []): array
    {
        return $this->actionRequest($order, 'PURCHASE', $aftData);
    }

    /**
     * Request array for authorize
     *
     * @param array $order
     *
     * @return array
     */
    public function authRequest(array $order, array $aftData = [])
    {
        return $this->actionRequest($order, 'AUTH', $aftData);
    }

    /**
     * Sanitizes a URL by stripping characters that are not valid within a
     * URL. Replacement for the PHP 8.1-deprecated / PHP 8.4-removed
     * FILTER_SANITIZE_URL filter.
     *
     * @param string $url
     *
     * @return string
     */
    private static function sanitizeUrl(string $url): string
    {
        return preg_replace('/[^-a-zA-Z0-9:\/?#\[\]@!$&\'()*+,;=%._~]/', '', $url) ?? '';
    }

    /**
     * @param array $order
     * @param string $action
     *
     * @return array
     */
    private function actionRequest(array $order, string $action, array $aftData = []): array
    {
        $outletReferenceId = $this->library->getOutletReferenceId();

        $currencyCode = $order['currency_code'];
        $amount       = ValueFormatter::floatToIntRepresentation($currencyCode, $order['total']);
        $countryCode  = !empty($order['shipping_iso_code_2'])
            ? $order['shipping_iso_code_2'] : ($order['payment_iso_code_2'] ?? '');
        $utilities    = new NgeniusUtilities();

        $request = [
            'data'   => [
                'action'                 => $action,
                'amount'                 => [
                    'currencyCode' => $currencyCode,
                    'value'        => $amount,
                ],
                'merchantAttributes'     => [
                    'redirectUrl'          => self::sanitizeUrl(
                        $this->library->url->link(self::REDIRECT_EXTENSION_LITERAL, '', true)
                    ),
                    'skipConfirmationPage' => true,
                    'cancelUrl'            => self::sanitizeUrl(
                        str_replace('|', '%7C', $this->library->url->link(
                            self::CANCEL_EXTENSION_LITERAL,
                            'order_id=' . (int)$order['order_id'] . '&token='
                            . $this->library->getCancelToken((int)$order['order_id']),
                            true
                        ))
                    ),
                    'cancelText'           => 'Continue Shopping',
                ],
                'outletId'               => $outletReferenceId,
                'billingAddress'         => [
                    'firstName'   => $order['firstname'],
                    'lastName'    => $order['lastname'],
                    'address1'    => !empty($order['shipping_address_1'])
                        ? $order['shipping_address_1'] : $order['payment_address_1'],
                    'address2'    => !empty($order['shipping_address_2'])
                        ? $order['shipping_address_2'] : $order['payment_address_2'],
                    'city'        => !empty($order['shipping_city']) ? $order['shipping_city'] : $order['payment_city'],
                    'stateCode'   => !empty($order['shipping_zone']) ? $order['shipping_zone'] : ($order['payment_zone'] ?? ''),
                    'postalCode'  => !empty($order['shipping_postcode']) ? $order['shipping_postcode'] : ($order['payment_postcode'] ?? ''),
                    'countryCode' => $countryCode
                ],
                'merchantOrderReference' => $order['order_id'],
                'emailAddress'           => $order['email'],
                'phoneNumber'            => [
                    'countryCode' => (!empty($countryCode) ? $utilities->getCountryTelephonePrefix($countryCode) : ''),
                    'subscriber'  => $order['telephone'],
                ],
                'merchantDefinedData'    => [
                    'pluginName'    => 'opencart',
                    'pluginVersion' => $this->getPluginVersion(),
                ]
            ],
            'method' => 'POST',
            'uri'    => $this->library->getOrderRequestUrl(),
        ];

        $aftInternationalData = $this->buildAftInternationalData($order, $aftData, $countryCode);

        if (!empty($aftInternationalData)) {
            $request['data']['aftInternationalData'] = $aftInternationalData;
        }

        return $request;
    }

    /**
     * Assemble the aftInternationalData block for cross-border Visa AFT compliance.
     *
     * CT token block:
     *   Tag 5F 03 → senderName        (30 bytes / AN)  — from billing name
     *   Tag 5F 04 → senderAddress     (35 bytes / AN)  — from billing address
     *   Tag 5F 0A → recipientName     (30 bytes / AN)  — customer-provided at checkout
     *
     * SK token block:
     *   Tag 57 82 → purposeOfPayment  (12 bytes / AN)  — customer input / merchant fallback
     *
     * SJ token block (Account Owner — parsed from billing name via AftNameParser):
     *   Tag 05 83 → accountOwnerFirstName  (35 bytes / AN)
     *   Tag 05 84 → accountOwnerMiddleName (35 bytes / AN)
     *   Tag 05 85 → accountOwnerLastName   (35 bytes / AN)
     *
     * @param array  $order       OpenCart order row.
     * @param array  $aftData     AFT checkout data from getAftCheckoutData().
     * @param string $countryCode ISO-3166-1 alpha-2 sender country.
     * @return array              Assembled aftInternationalData array, or [] when AFT is off.
     */
    private function buildAftInternationalData(array $order, array $aftData, string $countryCode): array
    {
        if (empty($aftData)) {
            return [];
        }

        // CT 5F 03 — Sender Name (billing first + last)
        $billingName = trim(($order['payment_firstname'] ?? '') . ' ' . ($order['payment_lastname'] ?? ''));
        $senderName  = $billingName !== ''
            ? $billingName
            : trim(($order['firstname'] ?? '') . ' ' . ($order['lastname'] ?? ''));

        // CT 5F 04 — Sender Address
        $senderAddress = $order['payment_address_1'] ?? '';

        $senderCity = $order['payment_city'] ?? '';

        $senderCountry = $order['payment_iso_code_2'] ?? '';

        // CT 5F 0A — Recipient Name (customer-provided at checkout)
        $recipientName = trim((string) ($aftData['recipientName'] ?? ''));

        // SK 57 82 — Purpose of Payment (customer input, fall back to merchant setting)
        $purposeOfPayment = trim((string) ($aftData['purposeOfPayment'] ?? ''));
        if ($purposeOfPayment === '') {
            $purposeOfPayment = trim((string) ($aftData['purposeOfPaymentFallback'] ?? ''));
        }

        // SJ 05 83 / 05 84 / 05 85 — Account Owner parsed from billing name
        [$accountOwnerFirstName, $accountOwnerMiddleName, $accountOwnerLastName]
            = AftNameParser::splitFullName($senderName);

        $fmt = [AftNameParser::class, 'formatValue'];

        $result = [
            'senderName'             => $fmt($senderName, 30),         // CT 5F 03
            'senderAddress'          => $fmt($senderAddress, 35),      // CT 5F 04
            'senderCity'             => $fmt($senderCity, 35),
            'senderCountry'          => $fmt($senderCountry, 2),
            'recipientName'          => $fmt($recipientName, 30),      // CT 5F 0A
            'purposeOfPayment'       => $fmt($purposeOfPayment, 12),   // SK 57 82
            'accountOwnerFirstName'  => $fmt($accountOwnerFirstName, 35),  // SJ 05 83
            'accountOwnerMiddleName' => $fmt($accountOwnerMiddleName, 35), // SJ 05 84
            'accountOwnerLastName'   => $fmt($accountOwnerLastName, 35),   // SJ 05 85
        ];

        // Optional: PayFac name — omit when empty
        $payFacName = $fmt((string) ($aftData['paymentFacilitatorName'] ?? ''), 25);
        if ($payFacName !== '') {
            $result['paymentFacilitatorName'] = $payFacName;
        }

        return $result;
    }

    /**
     * Fetch order details
     *
     * @param string $order_ref
     *
     * @return array
     */
    public function fetchOrder(string $order_ref): array
    {
        return [
            'data'   => [],
            'method' => 'GET',
            'uri'    => $this->library->getFetchRequestUrl($order_ref)
        ];
    }

    /**
     * voidOrder
     *
     * @param string $order_ref
     * @param string $payment_ref
     *
     * @return array
     */
    public function voidOrder(string $order_ref, string $payment_ref): array
    {
        return [
            'data'   => [],
            'method' => 'PUT',
            'uri'    => $this->library->getOrderVoidUrl($order_ref, $payment_ref),
        ];
    }

    /**
     * captureOrder
     *
     * @param array $order_item
     * @param float $amount
     *
     * @return array
     */
    public function captureOrder(array $order_item, float $amount): array
    {
        $currencyCode = $order_item['currency'];
        $amount       = ValueFormatter::floatToIntRepresentation($currencyCode, $amount);

        return [
            'data'   => [
                'amount'              => [
                    'currencyCode' => $currencyCode,
                    'value'        => $amount,
                ],
                'merchantDefinedData' => [
                    'pluginName'    => 'opencart',
                    'pluginVersion' => $this->getPluginVersion(),
                ]
            ],
            'method' => 'POST',
            'uri'    => $this->library->getOrderCaptureUrl($order_item['reference'], $order_item['payment_id']),
        ];
    }

    /**
     * refundOrder
     *
     * @param array $order_item
     * @param float $amount
     * @param string $capture_id
     * @param string|null $url
     *
     * @return array
     */
    public function refundOrder(array $order_item, float $amount, string $capture_id, ?string $url = null): array
    {
        $currencyCode = $order_item['currency'];
        $amount       = ValueFormatter::floatToIntRepresentation($currencyCode, $amount);

        return [
            'data'   => [
                'amount'              => [
                    'currencyCode' => $currencyCode,
                    'value'        => $amount,
                ],
                'merchantDefinedData' => [
                    'pluginName'    => 'opencart',
                    'pluginVersion' => $this->getPluginVersion(),
                ]
            ],
            'method' => 'POST',
            'uri'    => $url ?? $this->library->getOrderRefundUrl(
                    $order_item['reference'],
                    $order_item['payment_id'],
                    $capture_id,
                ),
        ];
    }

    public function refundPurchase(array $order_item, float $amount): array
    {
        $currencyCode = $order_item['currency'];
        $amount       = ValueFormatter::floatToIntRepresentation($currencyCode, $amount);

        return [
            'data'   => [
                'amount'              => [
                    'currencyCode' => $currencyCode,
                    'value'        => $amount,
                ],
                'merchantDefinedData' => [
                    'pluginName'    => 'opencart',
                    'pluginVersion' => $this->getPluginVersion(),
                ]
            ],
            'method' => 'POST',
            'uri'    => $order_item['uri'],
        ];
    }

    public function voidPurchase(array $order_item, float $amount, string $capture_id): array
    {
        $currencyCode = $order_item['currency'];
        $amount       = ValueFormatter::floatToIntRepresentation($currencyCode, $amount);

        return [
            'data'   => [
                'amount'              => [
                    'currencyCode' => $currencyCode,
                    'value'        => $amount,
                ],
                'merchantDefinedData' => [
                    'pluginName'    => 'opencart',
                    'pluginVersion' => $this->getPluginVersion(),
                ]
            ],
            'method' => 'PUT',
            'uri'    => $this->library->getPurchaseRefundUrl(
                $order_item['reference'],
                $order_item['payment_id'],
                $capture_id
            ),
        ];
    }

    public function orderStatus(array $data): array
    {
        return [
            'method' => 'GET',
            'uri'    => $this->library->getOrderStatusUrl(
                $data['reference']
            ),
        ];
    }

    public function cancelOrder(string $orderReference): array
    {
        return [
            'method' => 'PUT',
            'uri'    => $this->library->getOrderCancelUrl(
                $orderReference
            ),
        ];
    }

    public function getPluginVersion(): string
    {
        $extensionPath   = 'extension/ngenius/';
        $installJsonPath = $extensionPath . 'install.json';

        if (file_exists($installJsonPath)) {
            $installJsonContents = file_get_contents($installJsonPath);
            $installData         = json_decode($installJsonContents, true);

            if (isset($installData['version'])) {
                $extensionVersion = $installData['version'];

                return $extensionVersion;
            } else {
                return 'Version information not found in opencart plugin';
            }
        } else {
            return 'install.json not found in opencart plugin';
        }
    }
}
