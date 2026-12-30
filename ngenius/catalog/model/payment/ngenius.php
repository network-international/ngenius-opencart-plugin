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
                    in_array(
                        $order_item->row['status'],
                        [NgeniusTools::NG_FAILED, NgeniusTools::NG_REVIEW, 'Canceled'],
                        true
                    )
                        ? 'checkout/failure'
                        : 'checkout/success'
                );
            }

            if ($apiProcessor->isPaymentConfirmed()) {
                $mismatch = $this->findPaymentMismatch(
                    $order,
                    $order_item->num_rows ? $order_item->row : [],
                    $apiProcessor
                );

                if ($mismatch !== null) {
                    // The payment is not the one created for this order: the order is not
                    // settled, and it is marked for the merchant to check.
                    $this->flagForReview(
                        $order,
                        $order_item->num_rows ? $order_item->row : [],
                        'N-Genius: the gateway confirmed a payment that does not match this order on: '
                        . $mismatch . '. The payment was not recorded. Check it in the N-Genius portal.'
                    );

                    return $this->url->link('checkout/failure');
                }
            }

            // Only one request records the outcome. One that arrives while another is recording
            // it (a second tab, a repeated return, the cron) adds nothing.
            if ($order_item->num_rows && !$this->claimRow(
                    (int)$order_item->row['nid'],
                    (string)$order_item->row['status'],
                    $apiProcessor->isPaymentConfirmed() ? NgeniusTools::NG_PROCESSING : NgeniusTools::NG_FAILED
                )) {
                return $this->url->link(
                    $apiProcessor->isPaymentConfirmed() ? 'checkout/success' : 'checkout/failure'
                );
            }

            $orderTotals = $this->model_checkout_order->getTotals($order['order_id']);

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
     * Moves a row from one status to another in a single statement.
     *
     * @param int $nid
     * @param string $from status the row was read with
     * @param string $to
     *
     * @return bool true when this request made the change, false when another one got there first
     */
    private function claimRow(int $nid, string $from, string $to): bool
    {
        $this->db->query(
            self::UPDATE_LITERAL . DB_PREFIX . "ngenius_networkinternational
             SET status = '" . $this->db->escape($to) . "'
             WHERE nid = " . $nid . " AND status = '" . $this->db->escape($from) . "'"
        );

        return $this->db->countAffected() === 1;
    }

    /**
     * Records that the gateway confirmed a payment which was not recorded against the order:
     * a log entry that does not depend on the debug setting, the row marked for review and a
     * note in the order history. The order keeps its status and the customer is not notified.
     *
     * @param array $order OpenCart order
     * @param array $ngeniusOrder row from the module's order table
     * @param string $note
     *
     * @return void
     */
    private function flagForReview(array $order, array $ngeniusOrder, string $note): void
    {
        $this->ngenius->log('N-GENIUS: Order #' . (int)($order['order_id'] ?? 0) . ' - ' . $note);

        // The note is added once, by the request that marks the row.
        if (!empty($ngeniusOrder['nid']) && !empty($order['order_id']) && $this->claimRow(
                (int)$ngeniusOrder['nid'],
                (string)($ngeniusOrder['status'] ?? ''),
                NgeniusTools::NG_REVIEW
            )) {
            $this->model_checkout_order->addHistory(
                (int)$order['order_id'],
                (int)($order['order_status_id'] ?? 0),
                $note,
                false
            );
        }
    }

    /**
     * A confirmed payment came back on a reference with no row, which happens when the shopper
     * started the payment again and then paid on the earlier payment page. The payment is not
     * recorded. If the gateway names an order that is still awaiting its payment, that order is
     * marked for the merchant to check, so that the cron does not decline it.
     *
     * @param string $order_ref
     * @param array $order_info gateway order
     *
     * @return void
     */
    private function flagUnrecordedPayment(string $order_ref, array $order_info): void
    {
        $merchantReference = $order_info['merchantOrderReference'] ?? null;
        $merchantReference = is_scalar($merchantReference) ? trim((string)$merchantReference) : '';

        if (!ctype_digit($merchantReference)) {
            return;
        }

        $ngeniusOrder = $this->getOrder((int)$merchantReference)->row;
        $order        = $this->model_checkout_order->getOrder((int)$merchantReference);

        if (empty($ngeniusOrder) || !$order
            || !in_array($ngeniusOrder['status'] ?? '', [NgeniusTools::NG_PENDING, NgeniusTools::NG_FAILED, 'n-genius-Cron'], true)) {
            return;
        }

        $this->flagForReview(
            $order,
            $ngeniusOrder,
            'N-Genius: the gateway confirmed a payment on an earlier payment reference for this order ('
            . $order_ref . '). The payment was not recorded. Check it in the N-Genius portal.'
        );
    }

    /**
     * Checks that a confirmed gateway order is the payment the module created for the order,
     * before the order is settled.
     *
     * @param array $order OpenCart order
     * @param array $ngeniusOrder row from the module's order table
     * @param ApiProcessor $apiProcessor
     *
     * @return string|null what did not match, or null when the payment belongs to the order
     */
    private function findPaymentMismatch(array $order, array $ngeniusOrder, ApiProcessor $apiProcessor): ?string
    {
        $response = $apiProcessor->getResponse();
        $orderId  = (int)($order['order_id'] ?? 0);

        if ($orderId === 0 || $orderId !== (int)($ngeniusOrder['order_id'] ?? 0)) {
            return 'order id';
        }

        // Fields the gateway reply does not carry are not compared.
        $reference = $response['reference'] ?? null;

        if (is_string($reference) && $reference !== ''
            && strcasecmp($reference, (string)($ngeniusOrder['reference'] ?? '')) !== 0) {
            return 'payment reference';
        }

        $merchantReference = $response['merchantOrderReference'] ?? null;

        if (is_scalar($merchantReference) && trim((string)$merchantReference) !== ''
            && trim((string)$merchantReference) !== (string)$orderId) {
            return 'merchant order reference';
        }

        $gatewayAmount = $response['amount'] ?? ($apiProcessor->getPaymentResult()['amount'] ?? null);
        $gatewayAmount = is_array($gatewayAmount) ? $gatewayAmount : [];
        $currency      = strtoupper(trim((string)($ngeniusOrder['currency'] ?? '')));

        if ($currency === '') {
            return null;
        }

        $gatewayCurrency = $gatewayAmount['currencyCode'] ?? null;

        if (is_string($gatewayCurrency) && $gatewayCurrency !== '' && strtoupper($gatewayCurrency) !== $currency) {
            return 'currency';
        }

        // A Pay by Link is sent for an amount the admin enters, which the module does not store,
        // and an amount at the limit of the column may have been cut: neither is compared.
        if ($this->isPayByLinkRow($ngeniusOrder) || (float)($ngeniusOrder['amount'] ?? 0) >= 99999999.9999) {
            return null;
        }

        // Minor units, built exactly as the create-order request builds them.
        $recorded = ValueFormatter::floatToIntRepresentation($currency, (float)$ngeniusOrder['amount']);

        // The order must still be the one the payment was created for.
        if (strtoupper(trim((string)($order['currency_code'] ?? ''))) !== $currency) {
            return 'order currency';
        }

        if (ValueFormatter::floatToIntRepresentation($currency, (float)($order['total'] ?? 0)) !== $recorded) {
            return 'order total';
        }

        // The gateway amount is compared for two-decimal currencies only. For the others the
        // scale of the amount in the status reply is not certain, so it is not compared.
        $gatewayValue = $gatewayAmount['value'] ?? null;

        if (ValueFormatter::getCurrencyDecimals($currency) === 2
            && is_numeric($gatewayValue)
            && (float)$gatewayValue == floor((float)$gatewayValue)
            && (int)$gatewayValue !== $recorded) {
            return 'amount';
        }

        return null;
    }

    /**
     * @param array $ngeniusOrder row from the module's order table
     *
     * @return bool true when the row was created by sending a Pay by Link
     */
    private function isPayByLinkRow(array $ngeniusOrder): bool
    {
        $status = (string)($ngeniusOrder['status'] ?? '');

        if ($status === NgeniusTools::NG_PBL_PENDING || $status === 'n-genius-PBL-Cron') {
            return true;
        }

        $expiryDate = (string)($ngeniusOrder['expiry_date'] ?? '');

        return $expiryDate !== '' && !str_starts_with($expiryDate, '0000-00-00');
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

        // The order is always the one the module recorded against this reference,
        // whatever order the shopper's session holds.
        $ngeniusOrders = $this->fetchOrder("reference = '" . $this->db->escape($order_ref) . "'");
        $ngeniusOrder  = end($ngeniusOrders);
        $order_id      = is_array($ngeniusOrder) ? (int)($ngeniusOrder['order_id'] ?? 0) : 0;

        if ($order_id === 0) {
            $this->ngenius->debug('N-GENIUS: No order is recorded for the returned payment reference, nothing recorded');

            if ($apiProcessor->isPaymentConfirmed()) {
                $this->ngenius->log(
                    'N-GENIUS: The gateway confirmed a payment on reference ' . $order_ref
                    . ', which no order is recorded against. Nothing was recorded.'
                );
                $this->flagUnrecordedPayment($order_ref, $order_info);
            }

            return ['redirect_url' => $this->url->link('checkout/failure')];
        }

        // The order of the reference is never put into the shopper's session: the reference
        // alone does not show that the order is theirs.
        $session_order_id = (int)($this->session->data['order_id'] ?? 0);

        $order = $this->model_checkout_order->getOrder($order_id);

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

                    if ($session_order_id !== 0 && $session_order_id !== $order_id
                        && $data['redirect_url'] === $this->url->link('checkout/success')) {
                        // The session holds another, unpaid order. The success page empties the
                        // cart of the order in the session, so that order is taken out of the
                        // session and its cart is kept.
                        unset($this->session->data['order_id']);
                    }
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
                $pendingStatus = $ngeniusOrder['status'];

                if (!$this->claimRow((int)$ngeniusOrder['nid'], (string)$pendingStatus, $statusLabel)) {
                    // Settled by the shopper's return, or taken by another cron run, since the
                    // list was read.
                    $this->ngenius->debug("N-GENIUS: {$logPrefix} order already handled, skipped");
                    continue;
                }

                $ngeniusOrder['status'] = $statusLabel;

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
