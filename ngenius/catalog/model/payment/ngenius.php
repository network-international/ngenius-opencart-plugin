<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\Catalog\Model\Extension\Ngenius\Payment;

use Ngenius\NgeniusCommon\Formatter\ValueFormatter;
use Ngenius\NgeniusCommon\NgeniusHTTPCommon;
use Ngenius\NgeniusCommon\NgeniusHTTPTransfer;
use Opencart\System\Engine\Model;
use Opencart\System\Library\Tools\Request;
use Opencart\System\Library\Tools\Validate;
use Opencart\System\Library\Ngenius as NgeniusTools;
use Ngenius\NgeniusCommon\Processor\ApiProcessor;

require_once DIR_EXTENSION . 'ngenius/system/library/vendor/autoload.php';

/**
 * ModelExtensionPaymentNgenius class
 */
class Ngenius extends Model
{
    public const NGENIUS_STARTED    = 'STARTED';
    public const NGENIUS_AUTHORISED = 'AUTHORISED';
    public const NGENIUS_CAPTURED   = 'CAPTURED';
    public const NGENIUS_PURCHASED  = 'PURCHASED';
    public const NGENIUS_FAILED     = 'FAILED';
    public const NGENIUS_STATES_IN_PROGRESS = ['STARTED', 'AWAIT_3DS', 'AWAIT3DS', 'PENDING'];
    public const EXTENSION_LITERAL  = "extension/ngenius/payment/ngenius";
    public const CHECKOUT_LITERAL   = "checkout/order";
    public const CAPTURE_LITERAL    = "cnp:capture";
    public const LINKS_LITERAL      = "_links";
    public const EMBEDDED_LITERAL   = "_embedded";
    public const UPDATE_LITERAL     = "UPDATE ";
    public const SELECT_LITERAL     = "SELECT ";
    /**
     * @var mixed|string
     */
    private string $ngeniusState;
    private string $orderStatus;
    private NgeniusTools $ngenius;

    /**
     *
     * @param array $address
     * @param float|int|null $total
     *
     * @return array
     */
    public function getMethods(array $address = [], float|int|null $total = null): array
    {
        $this->load->language('extension/ngenius/payment/ngenius');

        if ($this->config->get('payment_ngenius_title') == "") {
            $title = $this->language->get('text_title');
        } else {
            $title = $this->config->get('payment_ngenius_title');
        }
        $option_data['ngenius'] = [
            'code' => 'ngenius.ngenius',
            'name' => $this->language->get('text_title'),
        ];

        return array(
            'code'       => 'ngenius',
            'name'       => $title,
            'option'     => $option_data,
            'sort_order' => $this->config->get('payment_ngenius_sort_order')
        );
    }

    /**
     * Insert data to the ngenius table
     *
     * @param array $data
     *
     * @return int last inserted id
     */
    public function insertOrderInfo(array $data): int
    {
        $walletColumns = $this->buildWalletMetadataSet($data);

        $this->db->query(
            "INSERT INTO `" . DB_PREFIX . "ngenius_networkinternational`
             SET order_id = " . (int)$data['order_id'] . ", amount = " . (float)$data['amount'] . ",
              currency = '" . $this->db->escape((string)$data['currency']) . "',
              reference = '" . $this->db->escape((string)$data['reference']) . "',
              action = '" . $this->db->escape((string)$data['action']) . "',
              state = '" . $this->db->escape((string)$data['state']) . "',
              status = '" . $this->db->escape((string)$data['status']) . "' {$walletColumns}"
        );

        return $this->db->getLastId();
    }

    /**
     * Builds a SQL fragment for the KSA wallet metadata columns
     * (is_saudi_payment_enabled, is_samsung_pay_v2, masked_virtual_pan).
     *
     * Uses array_key_exists()/null coalescing so callers are never required
     * to provide these fields, and no "Undefined array key" warnings are
     * thrown for standard UAE orders or non-wallet KSA payments.
     *
     * @param array $data
     *
     * @return string
     */
    private function buildWalletMetadataSet(array $data): string
    {
        $sql = '';

        if (array_key_exists('is_saudi_payment_enabled', $data)) {
            $value = $data['is_saudi_payment_enabled'];
            $sql   .= ", is_saudi_payment_enabled = " . ($value === null ? 'NULL' : "'" . (int)$value . "'");
        }

        if (array_key_exists('is_samsung_pay_v2', $data)) {
            $value = $data['is_samsung_pay_v2'];
            $sql   .= ", is_samsung_pay_v2 = " . ($value === null ? 'NULL' : "'" . (int)$value . "'");
        }

        if (array_key_exists('masked_virtual_pan', $data)) {
            $value = $data['masked_virtual_pan'];
            $sql   .= ", masked_virtual_pan = " . ($value === null ? 'NULL' : "'" . $this->db->escape($value) . "'");
        }

        return $sql;
    }

    /**
     * Remove data from the ngenius table
     *
     * @param int $orderId
     *
     * @return void
     */
    public function removeOrderInfo(int $orderId)
    {
        $this->db->query(
            "DELETE FROM `" . DB_PREFIX . "ngenius_networkinternational`

             WHERE order_id = '$orderId'"
        );
    }

    /**
     * Get order statues Id
     * @return int
     */
    public function getNgeniusStatusId(string $status): int
    {
        $get_result = $this->db->query(
            "SELECT order_status_id FROM `" . DB_PREFIX . "order_status` WHERE name LIKE '%"
            . $this->db->escape($status) . "%'"
        );

        return (int)$get_result->row['order_status_id'];
    }

    /**
     * Get all Order id
     *
     * @param int $order_id
     *
     * @return mixed
     */
    public function getOrder(int $order_id): mixed
    {
        return $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "ngenius_networkinternational` WHERE order_id = {$order_id}"
        );
    }

    /**
     * Update the table
     *
     * @param array $data
     * @param int $nid
     *
     * @return mixed
     */
    public function updateTable(array $data, int $nid): mixed
    {
        if ($nid == 0) {
            throw new \Exception('Invalid nid provided: ' . $nid);
        }

        $walletColumns = $this->buildWalletMetadataSet($data);

        return $this->db->query(
            self::UPDATE_LITERAL . DB_PREFIX
            . "ngenius_networkinternational SET state = '" . $this->db->escape((string)$data['state']) . "',
             status = '" . $this->db->escape((string)$data['status']) . "',
             payment_id = '" . $this->db->escape((string)$data['payment_id']) . "',
              captured_amt = '" . $this->db->escape((string)$data['captured_amt']) . "' {$walletColumns}
              WHERE nid = '{$nid}' "
        );
    }

    /**
     * Insert data to the table
     *
     * @param int $customer_id
     * @param string $description
     * @param float|string $amount
     * @param int $order_id
     *
     * @return void
     */
    public function addTransaction(int $customer_id, string $description = '', float|string $amount = '', int $order_id = 0): void
    {
        // The amount column of this table is the customer's store credit. The module's own
        // records (a JSON description) keep their amount in the description and add no credit.
        $details = json_decode($description, true);

        if (is_array($details)) {
            $details['amount'] = (float)$amount;
            $description       = (string)json_encode($details);
            $amount            = 0;
        }

        $this->db->query(
            "INSERT INTO " . DB_PREFIX . "customer_transaction SET customer_id = '"
            . (int)$customer_id . "', order_id = '" . (int)$order_id . "', description = '" . $this->db->escape(
                $description
            ) . "', amount = '" . (float)$amount . "', date_added = NOW()"
        );
    }

    /**
     * Fetch data table
     *
     * @param string $where
     *
     * @return array
     */
    public function fetchOrder(string $where): array
    {
        $get_result = $this->db->query("SELECT * FROM `" . DB_PREFIX . "ngenius_networkinternational` WHERE $where");

        return $get_result->rows;
    }

    public function quantityReduce(int $order_id): void
    {
        $this->load->model('checkout/order');
        $order_products = $this->model_checkout_order->getProducts($order_id);

        foreach ($order_products as $order_product) {
            $this->db->query(
                self::UPDATE_LITERAL . DB_PREFIX . "product SET quantity = (quantity - "
                . (int)$order_product['quantity'] . ") WHERE product_id = '"
                . (int)$order_product['product_id'] . "' AND subtract = '1'"
            );

            $order_options = $this->model_checkout_order->getOptions(
                $order_id,
                $order_product['order_product_id']
            );

            foreach ($order_options as $order_option) {
                $this->db->query(
                    self::UPDATE_LITERAL . DB_PREFIX . "product_option_value SET quantity = (quantity - "
                    . (int)$order_product['quantity'] . ") WHERE product_option_value_id = '"
                    . (int)$order_option['product_option_value_id'] . "' AND subtract = '1'"
                );
            }
        }
    }

    /**
     * Order Authorize.
     *
     * @param array $order
     * @param ApiProcessor $apiProcessor
     *
     * @return void
     */
    public function orderAuthorize(array $order, ApiProcessor $apiProcessor): void
    {
        $this->load->model(self::CHECKOUT_LITERAL);
        $payment_result = $apiProcessor->getPaymentResult();
        $this->checkAndUpdatePaymentState($payment_result);

        if (self::NGENIUS_AUTHORISED === $this->ngeniusState) {
            $this->orderStatus = $this->ngenius::NG_AUTHORISED;
            $this->load->model(self::CHECKOUT_LITERAL);

            $total = $order['total'];

            ValueFormatter::formatCurrencyDecimals($order['currency_code'], $total);

            $message   = 'An amount: ' . $order['currency_code'] . $total . ' has been authorised.';
            $status_id = $this->ngenius->getOrderStatusId($this, $this->ngenius::NG_AUTHORISED);

            $this->model_checkout_order->addHistory($order['order_id'], $status_id, $message, true);
        } elseif (isset($payment_result['state']) && $payment_result['state'] === 'FAILED') {
            $this->declineOrder($payment_result, $order);
        }
    }

    /**
     * Order Sale
     *
     * @param array $order
     * @param array $payment_result
     *
     * @return array|string|null
     */
    public function orderSale(array $order, ApiProcessor $apiProcessor): array|string|null
    {
        $payment_result = $apiProcessor->getPaymentResult();
        $this->checkAndUpdatePaymentState($payment_result);

        if (self::NGENIUS_CAPTURED === $this->ngeniusState) {
            $this->orderStatus = $this->ngenius::NG_COMPLETE;
            $this->load->model(self::CHECKOUT_LITERAL);
            $transaction_id = '';
            if (isset($payment_result[self::EMBEDDED_LITERAL][self::CAPTURE_LITERAL][0])) {
                $transaction_id = $apiProcessor->getTransactionId();
            }

            $total = $order['total'];

            ValueFormatter::formatCurrencyDecimals($order['currency_code'], $total);

            $message   = 'Captured Amount: ' . $order['currency_code'] . $total . ' | Transaction ID: ' . $transaction_id;
            $status_id = $this->ngenius->getOrderStatusId($this, $this->ngenius::NG_COMPLETE);

            $this->model_checkout_order->addHistory($order['order_id'], $status_id, $message, true);

            return $transaction_id;
        } elseif ($payment_result['state'] === 'FAILED') {
            $this->declineOrder($payment_result, $order);
        }

        return null;
    }

    /**
     * Order Sale
     *
     * @param array $order
     * @param ApiProcessor $apiProcessor
     *
     * @return array|string|null
     */
    public function orderPurchase(array $order, ApiProcessor $apiProcessor): array|string|null
    {
        $payment_result = $apiProcessor->getPaymentResult();
        $this->checkAndUpdatePaymentState($payment_result);

        if (self::NGENIUS_PURCHASED === $this->ngeniusState) {
            $this->orderStatus = $this->ngenius::NG_COMPLETE;
            $this->load->model(self::CHECKOUT_LITERAL);
            $transaction_id = '';

            if (isset($payment_result[self::EMBEDDED_LITERAL][self::CAPTURE_LITERAL][0])) {
                $transaction_id = $apiProcessor->getTransactionId();
            }

            $total = $order['total'];

            ValueFormatter::formatCurrencyDecimals($order['currency_code'], $total);

            $message   = 'Captured Amount: ' . $order['currency_code']
                         . $total . ' | Transaction ID: ' . $transaction_id;
            $status_id = $this->ngenius->getOrderStatusId($this, $this->ngenius::NG_COMPLETE);

            $this->model_checkout_order->addHistory($order['order_id'], $status_id, $message, true);

            return $transaction_id;
        } elseif ($payment_result['state'] === 'FAILED') {
            $this->declineOrder($payment_result, $order);
        }

        return null;
    }

    /**
     * @param array $payment_result
     * @param array $order
     *
     * @return void
     */
    public function declineOrder(array $payment_result, array $order): void
    {
        $this->orderStatus = $this->ngenius::NG_DECLINED;
        $this->load->model(self::CHECKOUT_LITERAL);
        $message   = $payment_result['authResponse']['resultMessage'] ?? 'Declined';
        $status_id = $this->ngenius->getOrderStatusId($this, $this->ngenius::NG_DECLINED);
        $this->model_checkout_order->addHistory($order['order_id'], $status_id, $message, true);
    }

    /**
     * Process Order
     *
     * @param array $order
     * @param string $action
     *
     * @return bool|string
     */
    public function processOrder(array $order, ApiProcessor $apiProcessor, string $action): bool|string
    {
        $this->load->model(self::EXTENSION_LITERAL);
        $payment_result = $apiProcessor->getPaymentResult();

        if (!empty($order['order_id'])) {
            $order_item   = $this->getOrder($order['order_id']);
            $redirect_url = '';

            if ($order_item->num_rows && $this->isOutcomeRecorded($order_item->row, $apiProcessor)) {
                // The return address was opened again: the outcome is already recorded, nothing is added.
                return $this->url->link(
                    in_array($order_item->row['status'], [NgeniusTools::NG_FAILED, 'Canceled'], true)
                        ? 'checkout/failure'
                        : 'checkout/success'
                );
            }

            $orderTotals = $this->model_checkout_order->getTotals($this->session->data['order_id']);

            $customerStoreCredit = 0.00;

            foreach ($orderTotals as $orderTotal) {
                if ($orderTotal['code'] === 'credit') {
                    $customerStoreCredit = (float)$orderTotal['value'];
                }
            }

            // Only the store credit the customer used is taken off the balance; the payment
            // itself is recorded below without touching it.
            $this->addTransaction(
                $order['customer_id'],
                "Order ID: #" . $order['order_id'],
                $customerStoreCredit,
                $order['order_id']
            );
        } else {
            $order_item = null;
        }

        if ($order_item) {
            $this->orderStatus = $this->ngenius::NG_PROCESSING;
            $data_table        = [];
            $payment_id        = '';
            $capture_id        = '';
            $captured_amt      = 0;
            if (isset($payment_result['_id'])) {
                $payment_id = $apiProcessor->getPaymentId();
            }

            if ($apiProcessor->isPaymentConfirmed()) {
                switch ($action) {
                    case 'AUTH':
                        $this->orderAuthorize($order, $apiProcessor);
                        break;
                    case 'SALE':
                        $capture_id   = $this->orderSale($order, $apiProcessor);
                        $captured_amt = $order['total'];
                        break;
                    case 'PURCHASE':
                        $capture_id   = $this->orderPurchase($order, $apiProcessor);
                        $captured_amt = $order['total'];
                        break;
                    default:
                        break;
                }
                $data_table['status'] = $this->orderStatus;
                $this->quantityReduce($order['order_id']);

                $redirect_url = $this->url->link('checkout/success');
            } elseif (self::NGENIUS_STARTED === $this->ngeniusState) {
                $data_table['status'] = $this->ngenius::NG_PENDING;

                if ($apiProcessor->isPaymentAbandoned()) {
                    $data_table['status'] = NgeniusTools::NG_FAILED;

                    $this->ngeniusState = self::NGENIUS_FAILED;
                    $this->updateOrderStatus($action, $order, $apiProcessor);
                }
            } else {
                $data_table['status'] = $this->ngenius::NG_FAILED;
                $this->updateOrderStatus($action, $order, $apiProcessor);
                $redirect_url = $this->url->link('checkout/failure');
            }
            $data_table['payment_id']   = $payment_id;
            $data_table['captured_amt'] = $captured_amt;
            $data_table['state']        = $this->ngeniusState;

            // Extract KSA payment wallet metadata (Samsung Pay / MADA).
            //
            // IMPORTANT: ApiProcessor::getPaymentResult() only returns the
            // *nested* `_embedded.payment[0]` sub-object. `isSaudiPaymentEnabled`
            // and `isSamsungPayV2` are returned by N-Genius at the *order root*
            // level, so extracting from $payment_result alone always yields
            // null here - silently overwriting the correct values captured
            // during the initial insert with NULL on every callback/redirect.
            // We must extract from the full raw order response instead
            // (ApiProcessor::getResponse()), which Validate::extractWalletMetadata()
            // then waterfalls through (root -> nested payment -> paymentMethod).
            $data_table = array_merge($data_table, Validate::extractWalletMetadata($apiProcessor->getResponse()));

            if (!empty($capture_id)) {
                $comment = json_encode(array('captureId' => $capture_id));
            } else {
                $comment = json_encode(array('AuthId' => $payment_id));
            }

            $this->addTransaction(
                $order['customer_id'],
                $comment,
                (float)end($orderTotals)['value'],
                $order['order_id']
            );
            $this->updateTable($data_table, $order_item->row['nid']);

            return $redirect_url;
        } else {
            $this->ngenius->debug('N-GENIUS: Platform order not found');
        }

        return false;
    }


    /**
     * @param array $ngeniusOrder row from the module's order table
     * @param ApiProcessor $apiProcessor
     *
     * @return bool true when the payment outcome of the order has already been recorded
     */
    private function isOutcomeRecorded(array $ngeniusOrder, ApiProcessor $apiProcessor): bool
    {
        $status   = $ngeniusOrder['status'] ?? '';
        $awaiting = [NgeniusTools::NG_PENDING, NgeniusTools::NG_PBL_PENDING, 'n-genius-Cron', 'n-genius-PBL-Cron'];

        if (in_array($status, $awaiting, true)) {
            return false;
        }

        // A failed attempt can still be followed by a successful one on the same reference.
        return !($status === NgeniusTools::NG_FAILED && $apiProcessor->isPaymentConfirmed());
    }

    /**
     * @param string $action
     * @param array $order
     * @param ApiProcessor $apiProcessor
     *
     * @return void
     */
    public function updateOrderStatus(string $action, array $order, ApiProcessor $apiProcessor): void
    {
        switch ($action) {
            case 'SALE':
                $this->orderSale($order, $apiProcessor);
                break;
            case 'PURCHASE':
                $this->orderPurchase($order, $apiProcessor);
                break;
            case 'AUTH':
                $this->orderAuthorize($order, $apiProcessor);
                break;
            default:
                break;
        }
    }

    /**
     * @param array $payment_result
     *
     * @return void
     */
    public function checkAndUpdatePaymentState(array &$payment_result): void
    {
        if ($payment_result['state'] === 'STARTED') {
            $payment_result['state'] = 'FAILED';
        }
    }

    /**
     * @param string $order_ref
     *
     * @return array
     */
    public function processRedirect(string $order_ref): array
    {
        $data          = [];
        $this->ngenius = new NgeniusTools($this->registry);

        $this->load->model(self::CHECKOUT_LITERAL);

        $order_info = $this->getNGeniusOrder($order_ref);

        // The status could not be read, the gateway does not know the reference,
        // or the payment is still in progress: nothing is recorded, so the
        // order stays pending and the cron settles it once the outcome is known.
        $payment_state = is_array($order_info)
            ? ($order_info[self::EMBEDDED_LITERAL]['payment'][0]['state'] ?? null)
            : null;

        if (!is_string($payment_state) || in_array($payment_state, self::NGENIUS_STATES_IN_PROGRESS, true)) {
            $this->ngenius->debug(
                'N-GENIUS: Payment outcome not confirmed on return'
                . (is_string($payment_state) ? ' (state ' . $payment_state . ')' : '')
                . ', order left pending'
            );

            return ['error' => 'Payment outcome not confirmed', 'unconfirmed' => true];
        }

        $apiProcessor = new ApiProcessor($order_info);

        if (!isset($this->session->data['order_id'])) {
            $order = $this->fetchOrder("reference = '" . $this->db->escape($order_ref) . "'");

            if (empty($order)) {
                $this->response->redirect($this->url->link('checkout/failure'));
            }
            $this->session->data['order_id'] = end(
                                                   $order
                                               )['order_id'] ?? null;
        }

        $order = $this->model_checkout_order->getOrder($this->session->data['order_id']);

        if ($order) {
            if (is_array($order_info)) {
                if (isset($order_info[self::EMBEDDED_LITERAL]['payment'])
                    && is_array($order_info[self::EMBEDDED_LITERAL]['payment'])) {
                    $action         = $order_info['action'] ?? '';
                    $payment_result = $apiProcessor->getPaymentResult();

                    if ($payment_result['state'] === 'FAILED') {
                        $this->orderStatus = $this->ngenius::NG_DECLINED;
                    }

                    $this->ngeniusState = $payment_result['state'] ?? '';

                    $apiProcessor->processPaymentAction($action, $this->ngeniusState);

                    $data['redirect_url'] = $this->processOrder($order, $apiProcessor, $action);
                }
            } else {
                $data['error'] = $order_info;
            }
        } else {
            $data['error'] = 'Error! Order not found';
        }

        return $data;
    }

    /**
     * @param $ngeniusReference
     *
     * @return array|string|bool
     */
    public function getNGeniusOrder($ngeniusReference): array|string|bool
    {
        $request = new Request($this->ngenius);

        $httpTransfer = new NgeniusHTTPTransfer("");

        $httpTransfer->setTokenHeaders($this->ngenius->getApiKey());
        $httpTransfer->setHttpVersion($this->ngenius->getHttpVersion());

        $httpTransfer->build($request->tokenRequest());

        try {
            $token = NgeniusHTTPCommon::placeRequest($httpTransfer);
        } catch (\Throwable $error) {
            $this->ngenius->debug('N-GENIUS: Token request failed: ' . $error->getMessage());

            return false;
        }

        if (is_string($token)) {
            $token = Validate::tokenValidate($token);

            if (!is_string($token)) {
                $this->ngenius->debug('N-GENIUS: Could not retrieve token: ' . ($token['error'] ?? ''));

                return false;
            }

            $httpTransfer->setPaymentHeaders($token);

            $httpTransfer->build($request->fetchOrder($ngeniusReference));

            try {
                $response_enc = NgeniusHTTPCommon::placeRequest($httpTransfer);
            } catch (\Throwable $error) {
                $this->ngenius->debug('N-GENIUS: Order status request failed: ' . $error->getMessage());

                return false;
            }

            if (!is_string($response_enc)) {
                return false;
            }

            // --- DEBUG LOGGING: order-status/webhook payload sentinel from N-Genius ---
            // This method is the shared entry point for order status checks
            // (admin "getTransaction" and cron polling) and the customer
            // redirect/webhook callback (processRedirect). Log sentinel
            // markers for the KSA wallet metadata fields only - no raw
            // payload body is ever logged. Gated by the module's debug
            // setting via $this->ngenius->debug(), and never throws when the
            // fields are absent (standard UAE orders / non-wallet KSA
            // payments).
            $decodedResponse = json_decode($response_enc, true);

            if (is_array($decodedResponse)) {
                $this->ngenius->debug(
                    Validate::formatDebugPayload('Order Status Check / Webhook (getNGeniusOrder)', $decodedResponse)
                );
            } else {
                $this->ngenius->debug('N-Genius Order Status Check Error: Gateway returned non-array payload.');
            }
            // --- END DEBUG LOGGING ---

            return Validate::orderValidate($response_enc);
        }

        return false;
    }

    /**
     * Generic cron processor.
     *
     * @param array $orders
     * @param string $logPrefix
     * @param string $statusLabel
     * @param bool $checkExpiry
     *
     * @return void
     */
    private function processCronOrders(
        array $orders,
        string $logPrefix,
        string $statusLabel,
        bool $checkExpiry = false
    ): void {
        $this->ngenius = new NgeniusTools($this->registry);

        $this->ngenius->debug("N-GENIUS: {$logPrefix} started");
        $this->ngenius->debug("N-GENIUS: Found " . sizeof($orders) . " unprocessed {$logPrefix} order(s)");

        if (empty($orders)) {
            $this->ngenius->debug("N-GENIUS: {$logPrefix} ended");

            return;
        }

        $this->load->model(self::CHECKOUT_LITERAL);

        $counter = 0;
        foreach ($orders as $ngeniusOrder) {
            if ($counter >= 5) {
                $this->ngenius->debug("N-GENIUS: Breaking loop at 5 orders to avoid timeout");
                break;
            }

            try {
                $this->ngenius->debug("N-GENIUS: Processing {$logPrefix} order #" . $ngeniusOrder['order_id']);
                $pendingStatus          = $ngeniusOrder['status'];
                $ngeniusOrder['status'] = $statusLabel;
                $this->updateTable($ngeniusOrder, $ngeniusOrder['nid']);

                $ngeniusReference = $ngeniusOrder['reference'];
                $orderInfo        = $this->getNGeniusOrder($ngeniusReference);

                if (!is_array($orderInfo) || !is_array($orderInfo[self::EMBEDDED_LITERAL]['payment'][0] ?? null)) {
                    // Unreadable, failed or error status reply (no payment result): put the
                    // order back so a later run retries it.
                    $ngeniusOrder['status'] = $pendingStatus;
                    $this->updateTable($ngeniusOrder, $ngeniusOrder['nid']);
                    $this->ngenius->debug(
                        "N-GENIUS: {$logPrefix} could not read the order status for order #"
                        . $ngeniusOrder['order_id'] . ", skipped and left pending"
                        . (is_string($orderInfo) ? ' (gateway message: ' . $orderInfo . ')' : '')
                    );
                } elseif (isset($orderInfo[self::EMBEDDED_LITERAL]['payment']) && is_array(
                        $orderInfo[self::EMBEDDED_LITERAL]['payment']
                    )) {
                    $paymentResult = $orderInfo[self::EMBEDDED_LITERAL]['payment'][0];
                    $action        = $orderInfo['action'] ?? '';

                    $this->ngeniusState = $paymentResult['state'] ?? '';
                    $apiProcessor       = new ApiProcessor($orderInfo);

                    if (!empty($paymentResult['paymentMethod'])) {
                        $apiProcessor->processPaymentAction($action, $this->ngeniusState);
                    }

                    $this->ngenius->debug("N-GENIUS: State is " . $ngeniusOrder['state']);

                    $this->load->model('checkout/order');
                    $order                           = $this->model_checkout_order->getOrder($ngeniusOrder['order_id']);
                    $this->session->data['order_id'] = $ngeniusOrder['order_id'];

                    if ($checkExpiry) {
                        $expiryDate = (new \DateTime($ngeniusOrder['expiry_date']))->format('Y-m-d');
                        $today      = (new \DateTime('now'))->format('Y-m-d');

                        if (
                            $paymentResult['state'] !== 'STARTED' || $today > $expiryDate
                        ) {
                            $this->processOrder($order, $apiProcessor, $action);
                        } else {
                            $ngeniusOrder['status'] = 'n-genius-PBL-Pending';
                            $this->updateTable($ngeniusOrder, $ngeniusOrder['nid']);
                        }
                    } else {
                        $this->processOrder($order, $apiProcessor, $action);
                    }
                } else {
                    $this->ngenius->debug("N-GENIUS: {$logPrefix} Payment result not found");
                }
            } catch (\Throwable $error) {
                $this->ngenius->debug("N-GENIUS: {$logPrefix} Exception " . $error->getMessage());
            }

            $counter++;
        }

        $this->ngenius->debug("N-GENIUS: {$logPrefix} ended");
    }

    /**
     * Wrapper for standard cron processing.
     */
    public function processCron(array $orders): void
    {
        $this->processCronOrders($orders, 'Cron', 'n-genius-Cron');
    }

    /**
     * Wrapper for PBL cron processing with expiry check.
     */
    public function processPBLCron(array $orders): void
    {
        $this->processCronOrders($orders, 'PBL Cron', 'n-genius-PBL-Cron', true);
    }

}
