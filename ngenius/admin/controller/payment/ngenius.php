<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

/**
 * ControllerExtensionPaymentNgenius class
 */

namespace Opencart\Admin\Controller\Extension\Ngenius\Payment;

use Ngenius\NgeniusCommon\Formatter\ValueFormatter;
use Ngenius\NgeniusCommon\NgeniusHTTPCommon;
use Ngenius\NgeniusCommon\NgeniusHTTPTransfer;
use Ngenius\NgeniusCommon\Processor\ApiProcessor;
use Ngenius\NgeniusCommon\Processor\RefundProcessor;
use NumberFormatter;
use Opencart\System\Engine\Controller;
use Opencart\System\Library\Log;
use Opencart\System\Library\Tools\Request;
use Opencart\System\Library\Tools\Validate;
use Opencart\Catalog\Model\Extension\Ngenius\Payment\Ngenius as NgeniusOrder;

require_once DIR_EXTENSION . 'ngenius/system/library/vendor/autoload.php';
require_once DIR_EXTENSION . 'ngenius/system/library/ngenius.php';
require_once DIR_EXTENSION . 'ngenius/system/library/tools/request.php';
require_once DIR_EXTENSION . 'ngenius/system/library/tools/validate.php';

class Ngenius extends Controller
{
    /**
     *
     * @var array
     */
    private array $error = array();
    public const EXTENSION_DIR              = "extension/ngenius/payment/ngenius";
    public const USER_TOKEN                 = "user_token=";
    public const PAYMENT_TYPE               = "&type=payment";
    public const AMOUNT_LITERAL             = "An amount ";
    public const REDIRECT_EXTENSION_LITERAL = "extension/ngenius/payment/ngenius";
    public const REFUND_PENDING_LITERAL     = ' refund requested, awaiting confirmation from the payment gateway.';

    /**
     * Index function
     */
    public function index()
    {
        $this->load->language(self::EXTENSION_DIR);

        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/setting');
        $this->load->model(self::EXTENSION_DIR);

        if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
            // The saved API key is never sent to the page: an empty field keeps it.
            if (trim((string)($this->request->post['payment_ngenius_api_key'] ?? '')) === '') {
                $this->request->post['payment_ngenius_api_key'] = (string)$this->config->get('payment_ngenius_api_key');
            }

            $this->model_setting_setting->editSetting('payment_ngenius', $this->request->post);
            $this->session->data['success'] = $this->language->get('text_success');
            $this->response->redirect(
                $this->url->link(
                    self::EXTENSION_DIR,
                    self::USER_TOKEN . $this->session->data['user_token'] . self::PAYMENT_TYPE,
                    true
                )
            );
        }

        if (isset($this->error['warning'])) {
            $data['error_warning'] = $this->error['warning'];
        } else {
            $data['error_warning'] = '';
        }

        if (isset($this->session->data['success'])) {
            $data['success'] = $this->session->data['success'];

            unset($this->session->data['success']);
        } else {
            $data['success'] = '';
        }

        $data['breadcrumbs']   = array();
        $data['breadcrumbs'][] = array(
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', self::USER_TOKEN . $this->session->data['user_token'], true)
        );

        $data['breadcrumbs'][] = array(
            'text' => $this->language->get('text_extension'),
            'href' => $this->url->link(
                'marketplace/extension',
                self::USER_TOKEN . $this->session->data['user_token'] . self::PAYMENT_TYPE,
                true
            )
        );

        $data['breadcrumbs'][] = array(
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link(
                self::EXTENSION_DIR,
                self::USER_TOKEN . $this->session->data['user_token'],
                true
            )
        );

        $data['action'] = $this->url->link(
            self::EXTENSION_DIR,
            self::USER_TOKEN . $this->session->data['user_token'],
            true
        );
        $data['cancel'] = $this->url->link(
            'marketplace/extension',
            self::USER_TOKEN . $this->session->data['user_token'] . self::PAYMENT_TYPE,
            true
        );

        $parsedUrl = parse_url(HTTP_SERVER);

        $data['cron_url'] = $parsedUrl['scheme'] . '://' . $parsedUrl['host']
                            . '/index.php?route=extension/ngenius/payment/ngenius|cronTask';

        if (isset($this->request->post['payment_ngenius_title'])) {
            $data['payment_ngenius_title'] = $this->request->post['payment_ngenius_title'];
        } else {
            $data['payment_ngenius_title'] = $this->config->get('payment_ngenius_title');
        }

        if (isset($this->request->post['payment_ngenius_environment'])) {
            $data['payment_ngenius_environment'] = $this->request->post['payment_ngenius_environment'];
        } else {
            $data['payment_ngenius_environment'] = $this->config->get('payment_ngenius_environment');
        }

        $data['payment_environment'] = $this->config->get('payment_ngenius_environment');

        if (isset($this->request->post['payment_ngenius_tenant'])) {
            $data['payment_ngenius_tenant'] = $this->request->post['payment_ngenius_tenant'];
        } else {
            $data['payment_ngenius_tenant'] = $this->config->get('payment_ngenius_tenant');
        }

        if (isset($this->request->post['payment_ngenius_payment_action'])) {
            $data['payment_ngenius_payment_action'] = $this->request->post['payment_ngenius_payment_action'];
        } else {
            $data['payment_ngenius_payment_action'] = $this->config->get('payment_ngenius_payment_action');
        }

        $data['payment_actions'] = $this->config->get('payment_ngenius_payment_action');


        $data['http_versions'] = $this->config->get('payment_ngenius_http_version');

        if (isset($this->request->post['payment_ngenius_outlet_ref'])) {
            $data['payment_ngenius_outlet_ref'] = $this->request->post['payment_ngenius_outlet_ref'];
        } else {
            $data['payment_ngenius_outlet_ref'] = $this->config->get('payment_ngenius_outlet_ref');
        }
        // Only whether a key is saved reaches the page, never the key itself.
        $data['payment_ngenius_api_key_saved'] = !empty($this->config->get('payment_ngenius_api_key'));

        if (isset($this->request->post['payment_ngenius_uat_api_url'])) {
            $data['payment_ngenius_uat_api_url'] = $this->request->post['payment_ngenius_uat_api_url'];
        } else {
            $data['payment_ngenius_uat_api_url'] = $this->config->get('payment_ngenius_uat_api_url');
        }

        if (isset($this->request->post['payment_ngenius_live_api_url'])) {
            $data['payment_ngenius_live_api_url'] = $this->request->post['payment_ngenius_live_api_url'];
        } else {
            $data['payment_ngenius_live_api_url'] = $this->config->get('payment_ngenius_live_api_url');
        }

        if (isset($this->request->post['payment_ngenius_order_status_id'])) {
            $data['payment_ngenius_order_status_id'] = $this->request->post['payment_ngenius_order_status_id'];
        } else {
            $data['payment_ngenius_order_status_id'] = $this->config->get('payment_ngenius_order_status_id');
        }

        $data['order_statuses'] = array(['name' => 'N-Genius Pending', 'value' => 'ngenius_pending']);

        if (isset($this->request->post['payment_ngenius_status'])) {
            $data['payment_ngenius_status'] = $this->request->post['payment_ngenius_status'];
        } else {
            $data['payment_ngenius_status'] = $this->config->get('payment_ngenius_status');
        }

        if (isset($this->request->post['payment_ngenius_aft_enabled'])) {
            $data['payment_ngenius_aft_enabled'] = $this->request->post['payment_ngenius_aft_enabled'];
        } else {
            $data['payment_ngenius_aft_enabled'] = $this->config->get('payment_ngenius_aft_enabled');
        }

        if (isset($this->request->post['payment_ngenius_aft_purpose_fallback'])) {
            $data['payment_ngenius_aft_purpose_fallback'] = $this->request->post['payment_ngenius_aft_purpose_fallback'];
        } else {
            $data['payment_ngenius_aft_purpose_fallback'] = $this->config->get('payment_ngenius_aft_purpose_fallback');
        }

        if (isset($this->request->post['payment_ngenius_aft_payfac_name'])) {
            $data['payment_ngenius_aft_payfac_name'] = $this->request->post['payment_ngenius_aft_payfac_name'];
        } else {
            $data['payment_ngenius_aft_payfac_name'] = $this->config->get('payment_ngenius_aft_payfac_name');
        }

        if (isset($this->request->post['payment_ngenius_extra_currency'])) {
            $data['payment_ngenius_extra_currency'] = $this->request->post['payment_ngenius_extra_currency'];
        } else {
            $data['payment_ngenius_extra_currency'] = $this->config->get('payment_ngenius_extra_currency');
        }

        if (isset($this->request->post['payment_ngenius_extra_outlet'])) {
            $data['payment_ngenius_extra_outlet'] = $this->request->post['payment_ngenius_extra_outlet'];
        } else {
            $data['payment_ngenius_extra_outlet'] = $this->config->get('payment_ngenius_extra_outlet');
        }

        if (isset($this->request->post['payment_ngenius_debug'])) {
            $data['payment_ngenius_debug'] = $this->request->post['payment_ngenius_debug'];
        } else {
            $data['payment_ngenius_debug'] = $this->config->get('payment_ngenius_debug');
        }

        if (isset($this->request->post['payment_ngenius_debug_cron'])) {
            $data['payment_ngenius_debug_cron'] = $this->request->post['payment_ngenius_debug_cron'];
        } else {
            $data['payment_ngenius_debug_cron'] = $this->config->get('payment_ngenius_debug_cron');
        }

        if (isset($this->request->post['payment_ngenius_sort_order'])) {
            $data['payment_ngenius_sort_order'] = $this->request->post['payment_ngenius_sort_order'];
        } else {
            $data['payment_ngenius_sort_order'] = $this->config->get('payment_ngenius_sort_order');
        }

        $data['header']      = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer']      = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view(self::EXTENSION_DIR, $data));
    }

    /**
     * Install Function for inserting Ngenius NetworkInternational Table
     */
    public function install(): void
    {
        if (!$this->user->hasPermission('modify', 'extension/payment')) {
            return;
        }

        $this->load->model('localisation/order_status');

        $ngenius = new \Opencart\System\Library\Ngenius($this->registry);

        $results                     = $this->model_localisation_order_status->getOrderStatuses();
        $data_result["order_status"] = $ngenius->ngeniusOrderStatus();

        foreach ($data_result["order_status"] as $key => $val) {
            $data["order_status"] = $val;
            if (!in_array($data["order_status"][1]['name'], array_column($results, 'name'))) {
                $this->model_localisation_order_status->addOrderStatus($data);
            }
        }
        $this->load->model(self::EXTENSION_DIR);
        $this->model_extension_ngenius_payment_ngenius->install();
    }

    /**
     * Uninstall the Ngenius NetworkInternational Table
     */
    public function uninstall(): void
    {
        if (!$this->user->hasPermission('modify', 'extension/payment')) {
            return;
        }

        $this->load->model(self::EXTENSION_DIR);
        $this->model_extension_ngenius_payment_ngenius->uninstall();
    }

    /**
     * Adding ngenius tab
     * @return string
     */
    public function order(): string
    {
        $this->load->language(self::EXTENSION_DIR);

        $data['user_token'] = $this->session->data['user_token'];
        $data['order_id']   = $this->request->get['order_id'];

        return $this->load->view('extension/ngenius/payment/ngenius_order', $data);
    }

    /**
     * Get transaction details
     */
    public function getTransaction(): void
    {
        $this->load->language(self::EXTENSION_DIR);
        $this->load->model(self::EXTENSION_DIR);

        $ngenius = new \Opencart\System\Library\Ngenius($this->registry);

        $data = $this->model_extension_ngenius_payment_ngenius->getOrder($this->request->get['order_id']);

        if (!empty($data)) {
            $data['customer_transaction'] = array();
            $customerTransaction          = $this->model_extension_ngenius_payment_ngenius->getCustomerTransaction(
                $this->request->get['order_id']
            );

            ValueFormatter::formatCurrencyDecimals($data['currency'], $data['amount']);

            ValueFormatter::formatCurrencyDecimals($data['currency'], $data['captured_amt']);

            if (
                $data['action'] === 'SALE' && $data['state'] === 'PURCHASED'
                && $this->user->hasPermission('modify', self::EXTENSION_DIR)
            ) {
                $getNgeniusOrder = $this->model_extension_ngenius_payment_ngenius->getNGeniusOrder($data['reference']);
                $apiProcessor    = new ApiProcessor(is_array($getNgeniusOrder) ? $getNgeniusOrder : []);
                $captureId       = $apiProcessor->getTransactionId();
                if (!empty($captureId)) {
                    $dataArray = [
                        'captured_amt' => $data['captured_amt'],
                        'state'        => $apiProcessor->getState(),
                        'status'       => $data['status'],
                    ];
                    $this->model_extension_ngenius_payment_ngenius->updateTable($dataArray, (int)$data['order_id']);

                    $comment = json_encode(array('captureId' => $captureId));

                    $this->model_extension_ngenius_payment_ngenius->addTransaction(
                        $customerTransaction[0]['customer_id'],
                        $comment,
                        (float)$dataArray['captured_amt'],
                        $customerTransaction[0]['order_id']
                    );

                    $customerTransaction = $this->model_extension_ngenius_payment_ngenius->getCustomerTransaction(
                        $this->request->get['order_id']
                    );
                }
            }

            foreach ($customerTransaction as $key => $transaction) {
                $jsonData = json_decode($transaction['description'], true);
                if ($jsonData) {
                    // Newer records keep the amount in the description; older ones in the amount column.
                    if (is_array($jsonData) && array_key_exists('amount', $jsonData)) {
                        $transaction['amount'] = (float)$jsonData['amount'];
                        unset($jsonData['amount']);
                    }

                    foreach ($jsonData as $key => $value) {
                        ValueFormatter::formatCurrencyDecimals($data['currency'], $transaction['amount']);

                        $transaction['amount'] = $data['currency'] . $transaction['amount'];
                        $transaction['id']     = $value;
                        switch ($key) {
                            case 'captureId':
                                $transaction['message'] = 'Transaction: Captured';
                                if (
                                    $data['state'] === 'CAPTURED'
                                    || $data["state"] === 'PARTIALLY_REFUNDED'
                                    || $data["state"] === 'PURCHASED'
                                ) {
                                    $transaction['refund_button'] = true;
                                }
                                break;
                            case 'refundedId':
                                $transaction['message'] = 'Transaction: Refunded';
                                break;
                            case 'AuthId':
                                $transaction['message'] = 'Transaction: Authorised';
                                if (($data["state"] === 'PARTIALLY_REFUNDED'
                                        || $data["state"] === 'PURCHASED') && $data["action"] !== 'SALE'
                                    && $data["action"] !== 'AUTH'
                                ) {
                                    $transaction['refund_button'] = true;
                                }
                                break;
                            case 'voidId':
                                $transaction['message'] = 'Transaction: Auth Reversed';
                                break;
                            default:
                                break;
                        }
                        $data['transactions'][] = $transaction;
                    }
                }
            }

            $data['max_refund_amount']  = $data['captured_amt'];
            $data['max_capture_amount'] = $data['amount'];
            $data['amount']             = $data['currency'] . $data['amount'];
            $data['captured_amt']       = $data['currency'] . $data['captured_amt'];
            $data['is_authorised']      = $ngenius::NG_AUTHORISED === $data['status'];
            $data['user_token']         = $this->session->data['user_token'];
            $data['pbl_cancel_url']     = true;

            if (!$this->isPayByLinkOrder($data) ||
                $data['status'] === $ngenius::NG_COMPLETE || $data['status'] === 'Canceled' ||
                $data['status'] === $ngenius::NG_FAILED) {
                $data['pbl_cancel_url'] = null;
            }

            $this->response->setOutput($this->load->view('extension/ngenius/payment/ngenius_order_ajax', $data));
        } else {
            $opencartOrder                 = $this->model_extension_ngenius_payment_ngenius->getOpencartOrder(
                $this->request->get['order_id']
            );
            $data['amount']                = $opencartOrder['total'];
            $data['expiry_date']           = 3;
            $data['payment_attempt']       = 3;
            $data['order_id']              = $opencartOrder['order_id'];
            $data['currency']              = $opencartOrder['currency_code'];
            $data['order_amount_input_id'] = $opencartOrder['order_id'];
            $data['nonce']                 = bin2hex(random_bytes(16));
            $data['user_token']            = $this->session->data['user_token'];

            $this->response->setOutput($this->load->view('extension/ngenius/order/ngenius_manual_order_ajax', $data));
        }
    }

    public function sendPaybyLink(): void
    {
        if ($this->denyWithoutModify()) {
            return;
        }

        $this->load->language(self::EXTENSION_DIR);
        $this->load->model(self::EXTENSION_DIR);

        $json            = [];
        $invoice         = [];
        $order_id        = $this->request->post['order_id'] ?? 0;
        $amount          = $this->request->post['amount'] ?? '';
        $expiry_date     = $this->request->post['expiry_date'] ?? 3; // Default expiry date is 3 days
        $payment_attempt = $this->request->post['payment_attempt'] ?? 0;
        $logger          = new Log('ngenius.log');

        $opencartOrder = [];
        if ($order_id && is_scalar($order_id) && (int)$order_id > 0) {
            $opencartOrder = $this->model_extension_ngenius_payment_ngenius->getOpencartOrder((int)$order_id);
        }

        if (!$order_id || !$amount) {
            $json['error'] = 'Order ID and amount are required.';
        } elseif (!$this->isPositiveAmount($amount)) {
            $json['error'] = 'Invalid amount.';
        } elseif (!$this->isWholeNumber($expiry_date, 1) || !$this->isWholeNumber($payment_attempt, 0)) {
            $json['error'] = 'Invalid expiry date or payment attempts.';
        } elseif (empty($opencartOrder)) {
            $json['error'] = 'Order not found.';
        } else {
            // Success response
            $invoiceData   = $this->prepareData($opencartOrder, $amount, $expiry_date, $payment_attempt);
            try {
                $invoice = $this->getInvoiceOrder($opencartOrder, $invoiceData);
            } catch (\Exception $e) {
                $logger->write('N-Genius API Error: ' . $e->getMessage());
            }

            if (!$this->isValidResponse($invoice)) {
                $json['error'] = 'Invalid response from Ngenius API.';
                $logger->write('Invalid invoice response: ' . print_r($invoice, true));
            } else {
                $json['success'] = 'Pay by Link sent successfully.';
            }
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function prepareData(array $opencartOrder, float|string $amount, int|string $expiry, int|string $paymentAttempt): array
    {
        $this->load->model('setting/setting');

        $order_id = (int)$opencartOrder['order_id'];
        $query    = $this->db->query(
            "SELECT name, quantity, price FROM `" . DB_PREFIX . "order_product` WHERE order_id = '" . $order_id . "'"
        );

        $items           = [];
        $transactionType = $this->config->get('payment_ngenius_payment_action');
        foreach ($query->rows as $row) {
            $items[] = [
                'description' => $row['quantity'] . ' x ' . $row['name'],
                'totalPrice'  => [
                    'currencyCode' => $opencartOrder['currency_code'],
                    'value'        => (int)($row['price'] * 100)
                ],
                'quantity'    => (int)$row['quantity'],
            ];
        }

        return [
            'firstName'              => $opencartOrder['firstname'],
            'lastName'               => $opencartOrder['lastname'],
            'email'                  => $opencartOrder['email'],
            'emailSubject'           => 'Pay for your order',
            'transactionType'        => strtoupper($transactionType),
            'total'                  => [
                'currencyCode' => $opencartOrder['currency_code'],
                'value'        => ValueFormatter::floatToIntRepresentation(
                    $opencartOrder['currency_code'],
                    $amount
                )
            ],
            'invoiceExpiryDate'      => date('Y-m-d\TH:i:s', strtotime('+' . $expiry . ' days')),
            'paymentAttempts'        => $paymentAttempt,
            'merchantOrderReference' => $opencartOrder['order_id'],
            'message'                => 'Thank you for your order',
            'items'                  => $items,
            'redirectUrl'            => $this->sanitizeUrl(
                HTTP_CATALOG . 'index.php?route=extension/ngenius/payment/ngenius'
            )
        ];
    }

    public function getInvoiceOrder(array $opencartOrder, array $invoiceData): array
    {
        $logger  = new Log('ngenius.log');
        $ngenius = new \Opencart\System\Library\Ngenius($this->registry);
        $request = new Request($ngenius);

        // Get token
        $tokenUrl     = $this->getNgeniusUrl('token');
        $httpTransfer = new NgeniusHTTPTransfer($tokenUrl);
        $httpTransfer->setTokenHeaders($ngenius->getApiKey());
        $httpTransfer->setHttpVersion($ngenius->getHttpVersion());

        $tokenRequestData = $request->tokenRequest();
        $httpTransfer->build($tokenRequestData);

        $token = NgeniusHTTPCommon::placeRequest($httpTransfer);
        $token = is_string($token) ? Validate::tokenValidate($token) : null;

        if (!is_string($token)) {
            // Failed, timed out or unreadable token reply: no invoice request is sent.
            throw new \Exception('Could not retrieve token. No Pay by Link was sent.');
        }

        //Prepare invoice data
        $invoiceUrl   = $this->getNgeniusUrl('invoice');
        $httpTransfer = new NgeniusHTTPTransfer($invoiceUrl);

        $httpTransfer->setInvoiceHeaders($token);
        $httpTransfer->setMethod('POST');
        $httpTransfer->setData($invoiceData);

        // STEP 3: Send invoice request
        $response      = NgeniusHTTPCommon::placeRequest($httpTransfer);
        $responseData  = json_decode($response, true);

        if (!is_array($responseData) || empty($responseData)) {
            $logger->write('N-Genius API Error: Invalid, empty, or non-JSON response received from invoice endpoint.');
            throw new \Exception('Invalid or non-JSON response from payment gateway.');
        }

        $state         = 'STARTED';
        $status        = $ngenius::NG_PBL_PENDING;
        $expiryDateRaw = $responseData['invoiceExpiryDate'] ?? null;
        $expiryDate    = $expiryDateRaw ? date('Y-m-d H:i:s', strtotime($expiryDateRaw)) : null; // Convert to MySQL DATETIME
        $data          = [
            'state'       => $state,
            'status'      => $status,
            'expiry_date' => $expiryDate,
            'action'      => $invoiceData['transactionType'],
        ];

        //Add order to Ngenius table
        if (isset($responseData['orderReference'])) {
            $this->addOrderToNgeniusTable($responseData['orderReference'], $opencartOrder, $data, 'invoice');
        }

        if (isset($responseData['errors'])) {
            $logger->write('N-Genius API Error: ' . $responseData["errors"][0]["message"]);
            throw new \Exception($responseData['message'] ?? 'Unknown error');
        }

        return $responseData;
    }

    public function isValidResponse(array $response): bool
    {
        return isset($response['orderReference']) && isset($response['transactionType']);
    }

    public function getNgeniusUrl(string $type = 'invoice'): string
    {
        $environment = $this->config->get('payment_ngenius_environment') ?? 'sandbox';
        $outletRef   = $this->config->get('payment_ngenius_outlet_ref');

        $baseUrl = ($environment === 'live')
            ? $this->config->get('payment_ngenius_live_api_url')
            : $this->config->get('payment_ngenius_uat_api_url');

        if ($type === 'token') {
            return $baseUrl . '/identity/auth/access-token';
        }

        // Default to invoice endpoint
        return "{$baseUrl}/invoices/outlets/{$outletRef}/invoice";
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
    private function sanitizeUrl(string $url): string
    {
        return preg_replace('/[^-a-zA-Z0-9:\/?#\[\]@!$&\'()*+,;=%._~]/', '', $url) ?? '';
    }

    /**
     * @param string $reference
     * @param array $order
     *
     * @return void
     */
    public function addOrderToNgeniusTable(string $reference, array $order, array $dataArray, string $transactionType = ''): void
    {
        $logger  = new Log('ngenius.log');
        $ngenius = new \Opencart\System\Library\Ngenius($this->registry);

        $data['order_id']  = $order['order_id'];
        $data['currency']  = empty($transactionType) ? $order['currency'] : $order['currency_code'];
        $data['amount']    = empty($transactionType) ? $order['amount'] : $order['total'];
        $data['reference'] = $reference;
        $data['action']    = $dataArray['action'];
        $data['state']     = $dataArray['state'];
        $data['status']    = $dataArray['status'];

        $this->load->model(self::EXTENSION_DIR);

        $status_id = $ngenius->getOrderStatusId($this, $dataArray['status']);
        $msg       = 'PayByLink was sent to customer.';

        if ($transactionType === 'invoice') {
            $data['expiry_date'] = $dataArray['expiry_date'];

            try {
                $this->model_extension_ngenius_payment_ngenius->addOrderHistory(
                    $order['order_id'],
                    $status_id,
                    $msg,
                    false
                );
            } catch (\Exception $ex) {
                echo '<p>Please check your SMTP configuration!</p>';
                echo $ex->getMessage();
                exit;
            }
        }

        try {
            $this->model_extension_ngenius_payment_ngenius->insertOrderInfo($data);
        } catch (\Exception $ex) {
            $logger->write('N-Genius API Error: ' . $ex->getMessage());
            exit;
        }
    }

    public function cancelPBLOrder(): void
    {
        if ($this->denyWithoutModify()) {
            return;
        }

        $json = [];

        $reference   = $this->request->post['reference'] ?? '';
        $storedOrder = [];
        if (is_string($reference) && preg_match('/^[A-Za-z0-9-]{1,64}$/', $reference)) {
            $this->load->model(self::EXTENSION_DIR);
            $storedOrder = $this->model_extension_ngenius_payment_ngenius->getOrderByReference($reference);
        }

        if (!empty($this->request->post['reference']) && empty($storedOrder)) {
            $json['error'] = 'Invalid reference.';
        } elseif (!empty($this->request->post['reference']) && !$this->isPayByLinkOrder($storedOrder)) {
            $json['error'] = 'This order was not sent as a Pay by Link.';
        } elseif (!empty($this->request->post['reference'])) {
            $ngenius   = new \Opencart\System\Library\Ngenius($this->registry);
            $action    = $storedOrder['action'];
            $url       = $ngenius->getOrderCancelUrl($reference);
            $token     = $this->getAccessToken();

            if ($token === '') {
                $this->response->addHeader('Content-Type: application/json');
                $this->response->setOutput(json_encode(['error' => 'Could not retrieve token. No action was taken.']));

                return;
            }

            $httpTransfer = new NgeniusHTTPTransfer($url);
            $httpTransfer->setPaymentHeaders($token);
            $httpTransfer->setHttpVersion($ngenius->getHttpVersion());
            $httpTransfer->setMethod('PUT');

            // Now send the request
            $response     = NgeniusHTTPCommon::placeRequest($httpTransfer);
            $responseData = json_decode($response, true);

            if (!empty($responseData['reference'])) {
                $this->load->model(self::EXTENSION_DIR);
                $order_id = $responseData['merchantOrderReference'];

                $order = $this->model_extension_ngenius_payment_ngenius->getOrder($order_id);

                if ($responseData['_embedded']['payment'][0]['state'] === 'CANCELLED') {
                    $state  = 'Canceled';
                    $status = 'Canceled';
                    $data   = [
                        'state'  => $state,
                        'status' => $status,
                        'action' => $action,
                    ];

                    $this->addOrderToNgeniusTable($reference, $order, $data);
                }

                // Update the order status in the database
                $this->model_extension_ngenius_payment_ngenius->updateOrderStateAndStatus($order_id, $state, $status);

                $status_id = $ngenius->getOrderStatusId($this, $status);
                $msg       = 'PayByLink Order Canceled.';

                try {
                    $this->model_extension_ngenius_payment_ngenius->addOrderHistory(
                        $order_id,
                        $status_id,
                        $msg,
                        false
                    );
                } catch (\Exception $ex) {
                    echo '<p>Please check your SMTP configuration!</p>';
                    echo $ex->getMessage();
                    exit;
                }
                $json['success'] = 'PBL cancelled successfully.';
            } else {
                $json['error'] = 'Failed to cancel PBL order. Response: ' . json_encode($response);
            }
        } else {
            $json['error'] = 'Reference is missing.';
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function getAccessToken(): string
    {
        $ngenius      = new \Opencart\System\Library\Ngenius($this->registry);
        $request      = new Request($ngenius);
        $httpTransfer = new NgeniusHTTPTransfer("");

        $httpTransfer->setTokenHeaders($ngenius->getApiKey());
        $httpTransfer->setHttpVersion($ngenius->getHttpVersion());

        $httpTransfer->build($request->tokenRequest());

        $token = NgeniusHTTPCommon::placeRequest($httpTransfer);

        if (is_string($token)) {
            $token = Validate::tokenValidate($token);
        }

        // An empty string means the token reply failed, timed out or could not be read.
        return is_string($token) ? $token : '';
    }

    /**
     * Transaction command: void,capture and refund
     */
    public function transactionCommand(): void
    {
        if ($this->denyWithoutModify()) {
            return;
        }

        $this->load->language(self::EXTENSION_DIR);
        $this->load->model(self::EXTENSION_DIR);
        $this->load->model('sale/order');

        $ngenius = new \Opencart\System\Library\Ngenius($this->registry);
        $json    = [];

        $request = new Request($ngenius);

        $httpTransfer = new NgeniusHTTPTransfer("");

        $httpTransfer->setHttpVersion($ngenius->getHttpVersion());
        $httpTransfer->setTokenHeaders($ngenius->getApiKey());

        $tokenRequestData = $request->tokenRequest();
        $httpTransfer->build($tokenRequestData);

        try {
            $token = NgeniusHTTPCommon::placeRequest($httpTransfer);
        } catch (\Throwable $error) {
            // Gateway unreachable: answer with the JSON error below, not an error page.
            $ngenius->debug('N-GENIUS: Token request failed: ' . $error->getMessage());
            $token = false;
        }

        if (is_string($token)) {
            $token = Validate::tokenValidate($token);
        }

        if (!is_string($token) || $token === '') {
            $tokenError    = is_array($token) && is_string($token['error'] ?? null)
                ? ' ' . rtrim($token['error'], '. ') . '.'
                : '';
            $json['error'] = 'Could not retrieve token.' . $tokenError . ' No action was taken.';
        }
        $data  = $this->model_extension_ngenius_payment_ngenius->getOrder($this->request->post['order_id']);
        $order = $this->model_sale_order->getOrder($this->request->post['order_id']);

        $amount = null;

        if (isset($this->request->post['amount'])) {
            $amount = (float)str_replace(',', '', $this->request->post['amount']);
        }

        if (!empty($token) && is_string($token)) {
            $httpTransfer->setPaymentHeaders($token);
            try {
                if ($this->request->post['type'] == 'void') {
                    $json = $this->voidOrder($request, $httpTransfer, $data, $order, $ngenius);
                } elseif ($this->request->post['type'] == 'capture' && $amount) {
                    $json = $this->captureOrder($request, $httpTransfer, $data, $amount, $order, $ngenius);
                } elseif (($data['action'] === 'SALE' || $data['action'] === 'AUTH') && $this->request->post['type'] == 'refund'
                    && $amount && $this->request->post['capture_id']) {
                    $json = $this->saleRefund($request, $httpTransfer, $data, $amount, $order, $ngenius);
                } elseif ($data['action'] === 'PURCHASE' && $this->request->post['type'] == 'refund'
                          && $amount && $this->request->post['capture_id']) {
                    $json = $this->purchaseRefund($request, $httpTransfer, $data, $amount, $order, $ngenius);
                } else {
                    $json['error'] = "Your action could not be performed";
                }
            } catch (\GuzzleHttp\Exception\GuzzleException $error) {
                // The gateway could not be reached part-way: the outcome is unknown, nothing is recorded.
                $ngenius->debug('N-GENIUS: Gateway request failed: ' . $error->getMessage());
                $json = ['error' => 'Could not reach the payment gateway. ' . Validate::CHECK_PORTAL_LITERAL];
            }
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    protected function getOrderStatus(array $data, NgeniusHTTPTransfer $httpTransfer, Request $request): ?\stdClass
    {
        $orderRequestData = $request->orderStatus($data);
        $httpTransfer->build($orderRequestData);

        $orderStatusRaw = NgeniusHTTPCommon::placeRequest($httpTransfer);

        $decoded = json_decode($orderStatusRaw);

        if (!($decoded instanceof \stdClass)) {
            return null;
        }

        return $decoded;
    }

    /**
     * Validation
     * @return bool|array
     */
    protected function validate(): bool|array
    {
        $warnings = [];

        if (!$this->user->hasPermission('modify', self::EXTENSION_DIR)) {
            $warnings[] = $this->language->get('error_permission');
        }

        $aftEnabled = isset($this->request->post['payment_ngenius_aft_enabled'])
            && (int)$this->request->post['payment_ngenius_aft_enabled'] === 1;
        $aftPayfacName = trim((string)($this->request->post['payment_ngenius_aft_payfac_name'] ?? ''));
        $aftPurposeFallback = trim((string)($this->request->post['payment_ngenius_aft_purpose_fallback'] ?? ''));

        if ($aftEnabled && $aftPayfacName === '') {
            $warnings[] = $this->language->get('error_aft_payfac_name_required');
        }

        if ($aftEnabled && $aftPurposeFallback === '') {
            $warnings[] = $this->language->get('error_aft_purpose_fallback_required');
        }

        if ($warnings) {
            $this->error['warning'] = implode('<br/>', array_unique($warnings));
        }

        return !$this->error;
    }

    /**
     * Stops a state-changing request when the user may not modify this extension.
     *
     * @return bool true when the request was denied and a JSON error was set
     */
    private function denyWithoutModify(): bool
    {
        if ($this->user->hasPermission('modify', self::EXTENSION_DIR)) {
            return false;
        }

        $this->load->language(self::EXTENSION_DIR);

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode(['error' => $this->language->get('error_permission')]));

        return true;
    }

    /**
     * @param mixed $value
     *
     * @return bool true for a finite numeric value above zero
     */
    private function isPositiveAmount(mixed $value): bool
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return is_numeric($value) && is_finite((float)$value) && (float)$value > 0;
    }

    /**
     * @param mixed $value
     * @param int $min
     *
     * @return bool true for a whole number of at least $min
     */
    private function isWholeNumber(mixed $value, int $min): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) && (int)$value >= $min;
    }

    /**
     * @param array $order row from the order table
     *
     * @return bool false only when the order is known to use another payment method
     */
    private function isNgeniusOrder(array $order): bool
    {
        $code = $order['payment_code'] ?? '';

        if ($code === '' && !empty($order['payment_method'])) {
            $method = json_decode((string)$order['payment_method'], true);
            $code   = is_array($method) ? ($method['code'] ?? '') : '';
        }

        return $code === '' || !is_string($code) || explode('.', $code)[0] === 'ngenius';
    }

    /**
     * @param array $ngeniusOrder row from the module's order table
     *
     * @return bool true when the order was sent as a Pay by Link: it is awaiting payment of a link,
     *              or it has an expiry date, which only a sent Pay by Link gets
     */
    private function isPayByLinkOrder(array $ngeniusOrder): bool
    {
        $status = (string)($ngeniusOrder['status'] ?? '');

        if ($status === \Opencart\System\Library\Ngenius::NG_PBL_PENDING || $status === 'n-genius-PBL-Cron') {
            return true;
        }

        $expiryDate = (string)($ngeniusOrder['expiry_date'] ?? '');

        return $expiryDate !== '' && !str_starts_with($expiryDate, '0000-00-00');
    }

    /**
     * @param Request $request
     * @param NgeniusHTTPTransfer $httpTransfer
     * @param array $data
     * @param array $order
     * @param \Opencart\System\Library\Ngenius $ngenius
     *
     * @return array
     */
    protected function voidOrder(
        Request $request,
        NgeniusHTTPTransfer $httpTransfer,
        array $data,
        array $order,
        \Opencart\System\Library\Ngenius $ngenius
    ): array {
        $json = [];
        //prevent double-void attempt
        if (isset($data['status']) && $data['status'] === $ngenius::NG_AUTH_REV) {
            $json['error'] = 'This order has already been voided.';
            return $json;
        }

        $voidRequestData = $request->voidOrder($data['reference'], $data['payment_id']);
        $currencyCode = $data['currency'];
        $amount = $data['amount'] ?? 0;

        // If currency is SAR, add amount to the payload
        if ($currencyCode === 'SAR') {
            // Convert amount to integer representation (e.g., 200.00 SAR = 20000)
            $intAmount = ValueFormatter::floatToIntRepresentation($currencyCode, $amount);

            $voidRequestData['data'] = [
                'amount' => [
                    'currencyCode' => $currencyCode,
                    'value'        => $intAmount
                ]
            ];
        }

        $httpTransfer->build($voidRequestData);

        $orderInfo = Validate::voidValidate(
            NgeniusHTTPCommon::placeRequest($httpTransfer)
        );

        if (is_array($orderInfo)) {
            if ('REVERSED' === $orderInfo['state']) {
                $data_table['state']  = $orderInfo['state'];
                $data_table['status'] = $ngenius::NG_AUTH_REV;

                $this->model_extension_ngenius_payment_ngenius->updateTable($data_table, $order['order_id']);
                $captureIdArr['voidId'] = 'NA';
                $this->model_extension_ngenius_payment_ngenius->addTransaction(
                    $order['customer_id'],
                    json_encode($captureIdArr),
                    '',
                    $order['order_id']
                );

                //Add to history table
                $order_status_id = $this->model_extension_ngenius_payment_ngenius->getNgeniusStatusId(
                    $data_table['status']
                );
                $json['success'] = 'The void transaction processed successfully.';
                $this->model_extension_ngenius_payment_ngenius->addOrderHistory(
                    $order['order_id'],
                    $order_status_id,
                    $json['success'],
                    false
                );
            } else {
                // Handle cases where state is not REVERSED
                $json['error'] = 'Void failed. Current state: ' . ($orderInfo['state'] ?? 'unknown');
            }
        } else {
            // Check for double-void attempt
            if (is_string($orderInfo) && (
                    strpos(strtolower($orderInfo), 'already') !== false ||
                    strpos(strtolower($orderInfo), 'duplicate') !== false ||
                    strpos(strtolower($orderInfo), 'state') !== false
                )) {
                $json['error'] = 'This order has already been voided.';
            } else {
                $json['error'] = $orderInfo;
            }
        }

        return $json;
    }

    /**
     * @param Request $request
     * @param NgeniusHTTPTransfer $httpTransfer
     * @param array $data
     * @param float $amount
     * @param array $order
     * @param \Opencart\System\Library\Ngenius $ngenius
     *
     * @return array
     */
    protected function captureOrder(
        Request $request,
        NgeniusHTTPTransfer $httpTransfer,
        array $data,
        float $amount,
        array $order,
        \Opencart\System\Library\Ngenius $ngenius
    ): array {
        $captureRequestData = $request->captureOrder($data, $amount);
        $httpTransfer->build($captureRequestData);

        $orderInfo = Validate::captureValidate(
            NgeniusHTTPCommon::placeRequest($httpTransfer)
        );

        if (is_array($orderInfo)) {
            $data_table['state'] = $orderInfo['state'];
            if ('PARTIALLY_CAPTURED' === $orderInfo['state']) {
                $data_table['status'] = $ngenius::NG_P_CAPTURED;
            } else {
                $data_table['status'] = $ngenius::NG_F_CAPTURED;
            }
            $data_table['captured_amt'] = $orderInfo['total_captured'];

            // Only overwrite wallet metadata saved at checkout when the capture
            // response actually supplies it; updateTable() skips absent keys.
            foreach (['is_saudi_payment_enabled', 'is_samsung_pay_v2', 'masked_virtual_pan'] as $walletKey) {
                if (isset($orderInfo[$walletKey])) {
                    $data_table[$walletKey] = $orderInfo[$walletKey];
                }
            }

            $this->model_extension_ngenius_payment_ngenius->updateTable($data_table, $order['order_id']);

            $captureIdArr['captureId'] = $orderInfo['transaction_id'];
            $this->model_extension_ngenius_payment_ngenius->addTransaction(
                $order['customer_id'],
                json_encode($captureIdArr),
                (float)$order['total'],
                $order['order_id']
            );

            $total = $orderInfo['captured_amt'];

            ValueFormatter::formatCurrencyDecimals($order['currency_code'], $total);

            $json['success'] = self::AMOUNT_LITERAL . $order['currency_code']
                               . $total . ' captured successfully.';

            //Add to history table
            $order_status_id = $this->model_extension_ngenius_payment_ngenius->getNgeniusStatusId(
                $data_table['status']
            );
            $this->model_extension_ngenius_payment_ngenius->addOrderHistory(
                $order['order_id'],
                $order_status_id,
                $json['success'],
                false
            );
        } else {
            $json['error'] = $orderInfo;
        }

        return $json;
    }

    /**
     * @param $request
     * @param $httpTransfer
     * @param $data
     * @param $amount
     * @param $order
     * @param $ngenius
     *
     * @return array
     */
    protected function saleRefund(
        Request $request,
        NgeniusHTTPTransfer $httpTransfer,
        array $data,
        float $amount,
        array $order,
        \Opencart\System\Library\Ngenius $ngenius
    ): array {
        $orderStatus = $this->getOrderStatus($data, $httpTransfer, $request);

        if (!$orderStatus || !isset($orderStatus->_embedded->payment[0])) {
            return ['error' => 'Failed to retrieve valid order status from payment gateway.'];
        }

        $payment = $orderStatus->_embedded->payment[0];

        $refundUrl = RefundProcessor::extractUrl($payment);

        $refundRequestData = $request->refundOrder(
            $data,
            $amount,
            $this->request->post['capture_id'],
            $refundUrl
        );

        $httpTransfer->build($refundRequestData);

        $orderInfo = Validate::refundValidate(
            NgeniusHTTPCommon::placeRequest($httpTransfer)
        );

        if (is_array($orderInfo)) {
            $refundPending       = !empty($orderInfo['pending']);
            $data_table['state'] = $orderInfo['state'];
            if (abs((float)$orderInfo['total_refunded'] - (float)$orderInfo['captured_amt']) < 0.00001) {
                if ($orderInfo['state'] === 'PARTIALLY_REFUNDED') {
                    $data_table['state'] = 'REFUNDED';
                }

                $data_table['status'] = $ngenius::NG_F_REFUNDED;

                //Reverse quantity, once the refund is confirmed by the gateway
                if (!$refundPending) {
                    $order_products = $this->model_sale_order->getProducts($order['order_id']);
                    $this->model_extension_ngenius_payment_ngenius->updateProduct($order_products);
                }
            } else {
                $data_table['status'] = $ngenius::NG_P_REFUNDED;
            }

            $data_table['captured_amt'] = $orderInfo['captured_amt'] - $orderInfo['total_refunded'];
            $this->model_extension_ngenius_payment_ngenius->updateTable($data_table, $order['order_id']);

            $captureIdArr['refundedId'] = $orderInfo['transaction_id'];
            ValueFormatter::formatCurrencyDecimals($order['currency_code'], $orderInfo['refunded_amt']);

            $this->model_extension_ngenius_payment_ngenius->addTransaction(
                $order['customer_id'],
                json_encode($captureIdArr),
                $orderInfo['refunded_amt'],
                $order['order_id']
            );

            $json['success'] = self::AMOUNT_LITERAL . $order['currency_code'] . $orderInfo['refunded_amt']
                               . ($refundPending ? self::REFUND_PENDING_LITERAL : ' refunded successfully.');

            //Add to history table
            $order_status_id = $this->model_extension_ngenius_payment_ngenius->getNgeniusStatusId(
                $data_table['status']
            );
            $this->model_extension_ngenius_payment_ngenius->addOrderHistory(
                $order['order_id'],
                $order_status_id,
                $json['success'],
                false
            );
        } else {
            $json['error'] = $orderInfo;
        }

        return $json;
    }

    /**
     * @param $request
     * @param $httpTransfer
     * @param $data
     * @param $amount
     * @param $order
     * @param $ngenius
     *
     * @return array
     */
    protected function purchaseRefund(
        Request $request,
        NgeniusHTTPTransfer $httpTransfer,
        array $data,
        float $amount,
        array $order,
        \Opencart\System\Library\Ngenius $ngenius
    ): array {
        // Get the ngenius order detail
        $orderStatus = $this->getOrderStatus($data, $httpTransfer, $request);

        if (!$orderStatus || !isset($orderStatus->_embedded->payment[0])) {
            return ['error' => 'Failed to retrieve valid order status from payment gateway.'];
        }

        $payment = $orderStatus->_embedded->payment[0];

        $refundLink = RefundProcessor::extractUrl($payment);

        if (!str_contains($refundLink, 'cancel')) {
            $data['uri']       = $refundLink;
            $refundRequestData = $request->refundPurchase($data, $amount);
        } else {
            $refundRequestData = $request->voidPurchase(
                $data,
                $amount,
                $this->request->post['capture_id']
            );
        }

        $httpTransfer->build($refundRequestData);

        $orderInfo = Validate::refundValidate(
            NgeniusHTTPCommon::placeRequest($httpTransfer)
        );

        if (is_array($orderInfo)) {
            $refundPending       = !empty($orderInfo['pending']);
            $data_table['state'] = $orderInfo['state'];
            if (abs((float)$orderInfo['total_refunded'] - (float)$orderInfo['captured_amt']) < 0.00001) {
                if ($orderInfo['state'] === 'PARTIALLY_REFUNDED') {
                    $data_table['state'] = 'REFUNDED';
                }

                $data_table['status'] = $ngenius::NG_F_REFUNDED;

                //Reverse quantity, once the refund is confirmed by the gateway
                if (!$refundPending) {
                    $order_products = $this->model_sale_order->getProducts($order['order_id']);
                    $this->model_extension_ngenius_payment_ngenius->updateProduct($order_products);
                }
            } else {
                $data_table['status'] = $ngenius::NG_P_REFUNDED;
            }

            $data_table['captured_amt'] = $orderInfo['captured_amt'] - $orderInfo['total_refunded'];
            $this->model_extension_ngenius_payment_ngenius->updateTable($data_table, $order['order_id']);

            $captureIdArr['refundedId'] = $orderInfo['transaction_id'];
            $this->model_extension_ngenius_payment_ngenius->addTransaction(
                $order['customer_id'],
                json_encode($captureIdArr),
                $orderInfo['refunded_amt'],
                $order['order_id']
            );
            ValueFormatter::formatCurrencyDecimals($order['currency_code'], $orderInfo['refunded_amt']);
            $json['success'] = self::AMOUNT_LITERAL . $order['currency_code'] . $orderInfo['refunded_amt']
                               . ($refundPending ? self::REFUND_PENDING_LITERAL : ' refunded successfully.');

            //Add to history table
            $order_status_id = $this->model_extension_ngenius_payment_ngenius->getNgeniusStatusId(
                $data_table['status']
            );
            $this->model_extension_ngenius_payment_ngenius->addOrderHistory(
                $order['order_id'],
                $order_status_id,
                $json['success'],
                false
            );
        } else {
            $json['error'] = $orderInfo;
        }

        return $json;
    }

    public function updateTotal(): void
    {
        if ($this->denyWithoutModify()) {
            return;
        }

        $json = [];

        $order_id = $this->request->post['order_id'] ?? 0;
        $order_id = is_scalar($order_id) ? (int)$order_id : 0;
        $rawTotal = $this->request->post['total'] ?? 0;
        $total    = $this->isPositiveAmount($rawTotal) ? round((float)$rawTotal, 4) : 0.0;

        $opencartOrder = [];
        $ngeniusOrder  = [];
        if ($order_id > 0) {
            $this->load->model(self::EXTENSION_DIR);
            $opencartOrder = $this->model_extension_ngenius_payment_ngenius->getOpencartOrder($order_id);
            $ngeniusOrder  = $this->model_extension_ngenius_payment_ngenius->getOrder($order_id);
        }

        if ($order_id > 0 && ($total <= 0 || $total >= 100000000000)) {
            $json['success'] = false;
            $json['error']   = 'Invalid amount.';
        } elseif ($order_id > 0 && empty($opencartOrder)) {
            $json['success'] = false;
            $json['error']   = 'Order not found.';
        } elseif ($order_id > 0 && (!empty($ngeniusOrder) || !$this->isNgeniusOrder($opencartOrder))) {
            $json['success'] = false;
            $json['error']   = 'The amount of this order can no longer be changed.';
        } elseif ($order_id > 0) {
            $this->db->query(
                "UPDATE `" . DB_PREFIX . "order` SET total = '" . $total . "' WHERE order_id = '" . $order_id . "'"
            );
            $json['success'] = true;
        } else {
            $json['success'] = false;
            $json['error']   = 'Missing or invalid order_id.';
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}
