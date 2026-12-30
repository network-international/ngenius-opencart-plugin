<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\System\Library;

/**
 * Ngenius class
 */
class Ngenius
{
    /**
     * Config ngenius statuses
     */
    public const NG_PENDING     = 'n-genius-Pending';
    public const NG_PBL_PENDING = 'n-genius-PBL-Pending';
    public const NG_PROCESSING  = 'n-genius-Processing';
    public const NG_FAILED      = 'n-genius-Failed';
    public const NG_COMPLETE    = 'n-genius-Complete';
    public const NG_AUTHORISED  = 'n-genius-Authorised';
    public const NG_F_CAPTURED  = 'n-genius-Fully-Captured';
    public const NG_F_REFUNDED  = 'n-genius-Fully-Refunded';
    public const NG_P_CAPTURED  = 'n-genius-Partially-Captured';
    public const NG_P_REFUNDED  = 'n-genius-Partially-Refunded';
    public const NG_AUTH_REV    = 'n-genius-Auth-Reversed';
    public const NG_DECLINED    = 'n-genius-Declined';
    /**
     * Row status only (not an OpenCart order status): the gateway confirmed a payment that
     * does not match the order, so nothing was recorded and the merchant has to check it.
     */
    public const NG_REVIEW      = 'n-genius-Review';
    /**
     * Config tags
     */
    public const UAT_IDENTITY_URL         = 'https://identity-uat.ngenius-payments.com';
    public const LIVE_IDENTITY_URL        = 'https://identity.ngenius-payments.com';
    public const UAT_API_URL              = 'https://api-gateway-uat.ngenius-payments.com';
    public const LIVE_API_URL             = 'https://api-gateway.ngenius-payments.com';
    public const TOKEN_ENDPOINT           = '/identity/auth/access-token';
    public const ORDER_ENDPOINT           = '/transactions/outlets/%s/orders';
    public const ORDER_STATUS_ENDPOINT    = '/transactions/outlets/%s/orders/%s';
    public const FETCH_ENDPOINT           = '/transactions/outlets/%s/orders/%s';
    public const CAPTURE_ENDPOINT         = '/transactions/outlets/%s/orders/%s/payments/%s/captures';
    public const REFUND_ENDPOINT          = '/transactions/outlets/%s/orders/%s/payments/%s/captures/%s/refund';
    public const PURCHASE_REFUND_ENDPOINT = '/transactions/outlets/%s/orders/%s/payments/%s/cancel';
    public const VOID_ENDPOINT            = '/transactions/outlets/%s/orders/%s/payments/%s/cancel';
    public const CANCEL_ENDPOINT          = '/transactions/outlets/%s/orders/%s/cancel';
    /**
     * @var \Opencart\System\Library\Session
     */
    public \Opencart\System\Library\Session $session;

    /**
     * @var \Opencart\System\Library\Url
     */
    public \Opencart\System\Library\Url $url;

    /**
     * @var \Opencart\System\Engine\Config
     */
    private \Opencart\System\Engine\Config $config;

    /**
     * constructor
     */
    public function __construct(\Opencart\System\Engine\Registry $registry)
    {
        $this->session = $registry->get('session');
        $this->url     = $registry->get('url');
        $this->config  = $registry->get('config');
    }

    /**
     * Retrieve apikey and outletReferenceId empty or not
     * @return bool
     */
    public function isComplete(): bool
    {
        return !empty($this->getApiKey()) && !empty($this->getOutletReferenceId());
    }

    /**
     * Gets Identity Url
     * @return string
     */
    public function getIdentityUrl(): string
    {
        if ($this->getEnvironment() === 'uat') {
            return self::UAT_IDENTITY_URL;
        }

        return self::LIVE_IDENTITY_URL;
    }

    /**
     * Gets Payment Action
     * @return string
     */
    public function getPaymentAction(): string
    {
        return (string)$this->config->get('payment_ngenius_payment_action');
    }

    /**
     * Gets Environment
     * @return string
     */
    public function getEnvironment(): string
    {
        return (string)$this->config->get('payment_ngenius_environment');
    }

    /**
     * Gets Api Url
     * @return string
     */
    public function getApiUrl(): string
    {
        if ($this->getEnvironment() == "uat") {
            $api_url = $this->config->get('payment_ngenius_uat_api_url');
        } else {
            $api_url = $this->config->get('payment_ngenius_live_api_url');
        }

        return (string)$api_url;
    }

    /**
     * Gets Outlet Reference Id
     * @return string
     */
    public function getOutletReferenceId(): string
    {
        $outletReferenceId = $this->config->get('payment_ngenius_outlet_ref');
        $currency          = $this->session->data['currency'] ?? '';
        $extraCurrencies   = $this->config->get('payment_ngenius_extra_currency');
        if (!empty($extraCurrencies) && (($key = array_search($currency, $extraCurrencies)) !== false)) {
            $extraOutlets      = $this->config->get('payment_ngenius_extra_outlet');
            $outletReferenceId = $extraOutlets[$key];
        }

        return (string)$outletReferenceId;
    }

    /**
     * Gets Api Key
     * @return string
     */
    public function getApiKey(): string
    {
        return $this->config->get('payment_ngenius_api_key');
    }

    /**
     * Signs the order id used in the customer cancel (Continue Shopping) return URL
     */
    public function getCancelToken(int $orderId): string
    {
        return hash_hmac('sha256', 'ngenius-cancel-' . $orderId, $this->getApiKey());
    }

    /**
     * Gets Http Version
     * @return string
     */
    public function getHttpVersion(): string
    {
        return $this->config->get('payment_ngenius_http_version');
    }

    /**
     * Gets TokenRequest URL
     * @return string
     */
    public function getTokenRequestUrl(): string
    {
        return $this->getApiUrl() . self::TOKEN_ENDPOINT;
    }

    /**
     * Gets Order Request URL
     * @return string
     */
    public function getOrderRequestUrl(): string
    {
        $endpoint = sprintf(self::ORDER_ENDPOINT, $this->getOutletReferenceId());

        return $this->getApiUrl() . $endpoint;
    }

    /**
     * @return mixed
     */
    public function getConfig(): mixed
    {
        return $this->config;
    }

    /**
     * Gets Fetch Request URL
     *
     * @param string $order_ref
     *
     * @return string
     */
    public function getFetchRequestUrl(string $order_ref): string
    {
        $endpoint = sprintf(self::FETCH_ENDPOINT, $this->getOutletReferenceId(), $order_ref);

        return $this->getApiUrl() . $endpoint;
    }

    /**
     * Gets Order Capture URL.
     *
     * @param string $order_ref
     * @param string $payment_ref
     *
     * @return string
     */
    public function getOrderCaptureUrl($order_ref, $payment_ref): string
    {
        $endpoint = sprintf(self::CAPTURE_ENDPOINT, $this->getOutletReferenceId(), $order_ref, $payment_ref);

        return $this->getApiUrl() . $endpoint;
    }

    public function getOrderStatusUrl(string $orderRef): string
    {
        $endpoint = sprintf(self::ORDER_STATUS_ENDPOINT, $this->getOutletReferenceId(), $orderRef);

        return $this->getApiUrl() . $endpoint;
    }

    public function getOrderCancelUrl(string $orderRef): string
    {
        $endpoint = sprintf(self::CANCEL_ENDPOINT, $this->getOutletReferenceId(), $orderRef);

        return $this->getApiUrl() . $endpoint;
    }

    /**
     * Gets Order Refund URL
     *
     * @param string $order_ref
     * @param string $payment_ref
     * @param string $transaction_id
     *
     * @return string
     */
    public function getOrderRefundUrl(string $order_ref, string $payment_ref, string $transaction_id): string
    {
        $endpoint = sprintf(
            self::REFUND_ENDPOINT,
            $this->getOutletReferenceId(),
            $order_ref,
            $payment_ref,
            $transaction_id
        );

        return $this->getApiUrl() . $endpoint;
    }

    public function getPurchaseRefundUrl(string $order_ref, string $payment_ref, string $transaction_id): string
    {
        // Note: PURCHASE_REFUND_ENDPOINT only has 3 placeholders (outlet, order, payment).
        // $transaction_id is intentionally not interpolated here; the parameter is kept
        // for call-site symmetry with getOrderRefundUrl().
        $endpoint = sprintf(
            self::PURCHASE_REFUND_ENDPOINT,
            $this->getOutletReferenceId(),
            $order_ref,
            $payment_ref
        );

        return $this->getApiUrl() . $endpoint;
    }

    /**
     * Gets Order Void URL
     *
     * @param string $order_ref
     * @param string $payment_ref
     *
     * @return string
     */
    public function getOrderVoidUrl(string $order_ref, string $payment_ref): string
    {
        $endpoint = sprintf(self::VOID_ENDPOINT, $this->getOutletReferenceId(), $order_ref, $payment_ref);

        return $this->getApiUrl() . $endpoint;
    }

    /**
     * Is debug on?
     * @return boolean
     */
    public function isDebugOn(): bool
    {
        return (bool)$this->config->get('payment_ngenius_debug');
    }

    /**
     * Debug log
     *
     * @param string $text
     */
    public function debug(string $text): void
    {
        if ($this->isDebugOn()) {
            $logger = new Log('ngenius.log');
            $logger->write($text);
        }
    }

    /**
     * Log entry that is written whether or not debug logging is on
     *
     * @param string $text
     */
    public function log(string $text): void
    {
        $logger = new Log('ngenius.log');
        $logger->write($text);
    }

    /**
     * Ngenius Order Status
     * @return array
     */
    public function ngeniusOrderStatus(): array
    {
        $lang = (int)$this->config->get('config_language_id');

        return array(
            [$lang => ['name' => self::NG_PENDING]],
            [$lang => ['name' => self::NG_PROCESSING]],
            [$lang => ['name' => self::NG_FAILED]],
            [$lang => ['name' => self::NG_COMPLETE]],
            [$lang => ['name' => self::NG_AUTHORISED]],
            [$lang => ['name' => self::NG_F_CAPTURED]],
            [$lang => ['name' => self::NG_F_REFUNDED]],
            [$lang => ['name' => self::NG_P_CAPTURED]],
            [$lang => ['name' => self::NG_P_REFUNDED]],
            [$lang => ['name' => self::NG_AUTH_REV]],
            [$lang => ['name' => self::NG_DECLINED]],
            [$lang => ['name' => self::NG_PBL_PENDING]]
        );
    }

    /**
     * Get Order status Id
     *
     * @param \Opencart\System\Engine\Controller|\Opencart\System\Engine\Model $controller
     * @param string $status
     *
     * @return int
     */
    public function getOrderStatusId(object $controller, string $status): int
    {
        $controller->load->model('extension/ngenius/payment/ngenius');

        return $controller->model_extension_ngenius_payment_ngenius->getNgeniusStatusId($status);
    }


}
