<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\Admin\Model\Extension\Ngenius\Payment;

use Ngenius\NgeniusCommon\NgeniusHTTPCommon;
use Ngenius\NgeniusCommon\NgeniusHTTPTransfer;
use Opencart\System\Engine\Model;
use Opencart\System\Library\Ngenius as NgeniusTools;
use Opencart\System\Library\Tools\Request;
use Opencart\System\Library\Tools\Validate;

/**
 * ModelExtensionPaymentNgenius class
 */
class Ngenius extends Model
{
    public const UPDATE_LITERAL = "UPDATE ";
    private NgeniusTools $ngenius;

    /**
     * Table Installation
     */
    public function install(): void
    {
        $this->db->query(
            "
                CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ngenius_networkinternational` (
                    `nid` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'n-genius Id',
                    `order_id` varchar(55) NOT NULL COMMENT 'Order Id',
                    `amount` decimal(12,4) UNSIGNED NOT NULL COMMENT 'Amount',
                    `currency` varchar(3) NOT NULL COMMENT 'Currency',
                    `reference` text NOT NULL COMMENT 'Reference',
                    `action` varchar(20) NOT NULL COMMENT 'Action',
                    `state` varchar(20) NOT NULL COMMENT 'State',
                    `status` varchar(50) NOT NULL COMMENT 'Status',
                    `payment_id` text NOT NULL COMMENT 'Payment Id',
                    `captured_amt` decimal(12,4) UNSIGNED NOT NULL COMMENT 'Captured Amount',
                    `expiry_date` DATETIME NOT NULL DEFAULT 0 COMMENT 'Invoice Expiry Days',
                    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                     COMMENT 'Created At',
                    PRIMARY KEY (`nid`),
                    UNIQUE KEY `NGENIUS_ONLINE_ORDER_ID` (`order_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='n-genius order table';"
        );

        $this->upgrade();
        $this->enablePermission();
    }

    public function upgrade(): void
    {
        // Check and add expiry_days if missing
        $query = $this->db->query(
            "SHOW COLUMNS FROM `" . DB_PREFIX . "ngenius_networkinternational` LIKE 'expiry_date'"
        );
        if (!$query->num_rows) {
            $this->db->query(
                "ALTER TABLE `" . DB_PREFIX . "ngenius_networkinternational`
                 ADD COLUMN `expiry_date` DATETIME NOT NULL DEFAULT 0 COMMENT 'Invoice Expiry Days' AFTER `captured_amt`"
            );
        }

        // Add KSA wallet metadata columns (Samsung Pay / MADA) if missing.
        $this->addColumnIfNotExists(
            'ngenius_networkinternational',
            'is_saudi_payment_enabled',
            "TINYINT(1) NULL DEFAULT NULL COMMENT 'KSA - Saudi Payment Enabled Flag'",
            'expiry_date'
        );

        $this->addColumnIfNotExists(
            'ngenius_networkinternational',
            'is_samsung_pay_v2',
            "TINYINT(1) NULL DEFAULT NULL COMMENT 'KSA - Samsung Pay V2 Flag'",
            'is_saudi_payment_enabled'
        );

        $this->addColumnIfNotExists(
            'ngenius_networkinternational',
            'masked_virtual_pan',
            "VARCHAR(64) NULL DEFAULT NULL COMMENT 'KSA - Masked Virtual PAN (MADA/Samsung Pay)'",
            'is_samsung_pay_v2'
        );
    }

    /**
     * Safely adds a column to a table if it does not already exist, preventing
     * duplicate column SQL errors on repeated install/upgrade calls.
     *
     * @param string $table      Table name without prefix.
     * @param string $column     Column name to add.
     * @param string $definition Column definition (type, null, default, comment).
     * @param string $after      Column to place the new column after.
     *
     * @return void
     */
    private function addColumnIfNotExists(string $table, string $column, string $definition, string $after): void
    {
        $query = $this->db->query(
            "SHOW COLUMNS FROM `" . DB_PREFIX . $table . "` LIKE '" . $this->db->escape($column) . "'"
        );

        if (!$query->num_rows) {
            $this->db->query(
                "ALTER TABLE `" . DB_PREFIX . $table . "`
                 ADD COLUMN `" . $column . "` " . $definition . " AFTER `" . $after . "`"
            );
        }
    }


    /**
     * uninstall
     */
    public function uninstall(): void
    {
        // No uninstall actions
    }

    /**
     * Get order details from table
     *
     * @param int $orderId
     *
     * @return mixed
     */
    public function getOrder(int $orderId): mixed
    {
        $sql   = "SELECT * FROM " . DB_PREFIX . "ngenius_networkinternational" . " WHERE order_id = '" . $orderId . "'";
        $query = $this->db->query($sql);

        return $query->row;
    }

    /**
     * Get order details from table
     *
     * @param int $orderId
     *
     * @return mixed
     */
    public function getOpencartOrder(int $orderId): mixed
    {
        $sql   = "SELECT * FROM " . DB_PREFIX . "order" . " WHERE order_id = '" . $orderId . "'";
        $query = $this->db->query($sql);

        return $query->row;
    }

    /**
     * Get order details from table by gateway reference
     *
     * @param string $reference
     *
     * @return mixed
     */
    public function getOrderByReference(string $reference): mixed
    {
        $sql   = "SELECT * FROM " . DB_PREFIX . "ngenius_networkinternational"
                 . " WHERE reference = '" . $this->db->escape($reference) . "'";
        $query = $this->db->query($sql);

        return $query->row;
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
        $exists = $this->db->query(
            "SELECT order_id FROM `" . DB_PREFIX . "ngenius_networkinternational` WHERE order_id = " . (int)$data['order_id']
        );

        if ($exists->num_rows > 0) {
            // Optional: Update the existing record
            $this->db->query(
                "UPDATE `" . DB_PREFIX . "ngenius_networkinternational`
				 SET amount = " . (float)$data['amount'] . ",
					 currency = '" . $this->db->escape((string)$data['currency']) . "',
					 reference = '" . $this->db->escape((string)$data['reference']) . "',
					 action = '" . $this->db->escape((string)$data['action']) . "',
					 state = '" . $this->db->escape((string)$data['state']) . "',
					 status = '" . $this->db->escape((string)$data['status']) . "'
				 WHERE order_id = " . (int)$data['order_id']
            );
        } else {
            // Insert new record
            $this->db->query(
                "INSERT INTO `" . DB_PREFIX . "ngenius_networkinternational`
				 SET order_id = " . (int)$data['order_id'] . ", amount = " . (float)$data['amount'] . ",
					 currency = '" . $this->db->escape((string)$data['currency']) . "',
					 reference = '" . $this->db->escape((string)$data['reference']) . "',
					 action = '" . $this->db->escape((string)$data['action']) . "',
					 state = '" . $this->db->escape((string)$data['state']) . "',
					 status = '" . $this->db->escape((string)$data['status']) . "',
					 expiry_date = '" . $this->db->escape((string)$data['expiry_date']) . "'"
            );
        }

        return $this->db->getLastId();
    }

    /**
     * Get customer transaction details
     *
     * @param int $orderId
     *
     * @return mixed
     */
    public function getCustomerTransaction(int $orderId): mixed
    {
        $sql   = "SELECT * FROM " . DB_PREFIX . "customer_transaction"
                 . " WHERE order_id = '" . $orderId . "' ORDER BY customer_transaction_id DESC";
        $query = $this->db->query($sql);

        return $query->rows;
    }

    /**
     * Get the refunded transaction details
     *
     * @param int $orderId
     * @param string $parentCaptureId
     *
     * @return float
     */
    public function getRefundedTransaction(int $orderId, string $parentCaptureId): float
    {
        $customerTransactions = $this->getCustomerTransaction($orderId);
        $refundAmount         = 0;
        foreach ($customerTransactions as $key => $transaction) {
            $jsonData = json_decode($transaction['description'], true);
            if ($jsonData) {
                foreach ($jsonData as $key => $value) {
                    if ($key === 'parentCaptureId' && $jsonData['parentCaptureId'] == $parentCaptureId) {
                        $refundAmount = $refundAmount + $transaction['amount'];
                    }
                }
            }
        }

        return $refundAmount;
    }

    /**
     * Update table
     *
     * @param array $data_table
     * @param int $order_id
     *
     * @return mixed
     */
    public function updateTable(array $data_table, int $order_id): mixed
    {
        $query = '';
        if (isset($data_table['captured_amt'])) {
            $query = ", captured_amt = '" . $this->db->escape((string)$data_table['captured_amt']) . "'";
        }

        // KSA wallet metadata (Samsung Pay / MADA) - only updated when supplied,
        // and safely stored as NULL when absent from the N-Genius API response.
        if (array_key_exists('is_saudi_payment_enabled', $data_table)) {
            $isSaudiPaymentEnabled = $data_table['is_saudi_payment_enabled'];
            $query                .= ", is_saudi_payment_enabled = "
                . ($isSaudiPaymentEnabled === null ? 'NULL' : "'" . (int)$isSaudiPaymentEnabled . "'");
        }

        if (array_key_exists('is_samsung_pay_v2', $data_table)) {
            $isSamsungPayV2 = $data_table['is_samsung_pay_v2'];
            $query          .= ", is_samsung_pay_v2 = "
                . ($isSamsungPayV2 === null ? 'NULL' : "'" . (int)$isSamsungPayV2 . "'");
        }

        if (array_key_exists('masked_virtual_pan', $data_table)) {
            $maskedVirtualPan = $data_table['masked_virtual_pan'];
            $query            .= ", masked_virtual_pan = "
                . ($maskedVirtualPan === null ? 'NULL' : "'" . $this->db->escape($maskedVirtualPan) . "'");
        }

        return $this->db->query(
            self::UPDATE_LITERAL . DB_PREFIX
            . "ngenius_networkinternational SET state = '" . $this->db->escape((string)$data_table['state']) . "',
             status = '" . $this->db->escape((string)$data_table['status']) . "' {$query}
             WHERE order_id = '{$order_id}' "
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
     * Get order statues Id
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
     * Add to Order History
     *
     * @param int $order_id
     * @param int $order_status_id
     * @param string $comment
     * @param bool $notify
     */
    public function addOrderHistory(int $order_id, int $order_status_id, string $comment = '', bool $notify = false): void
    {
        $this->db->query(
            "UPDATE `" . DB_PREFIX . "order` SET order_status_id = '"
            . (int)$order_status_id . "', date_modified = NOW() WHERE order_id = '" . (int)$order_id . "'"
        );
        $this->db->query(
            "INSERT INTO " . DB_PREFIX . "order_history SET order_id = '"
            . (int)$order_id . "', order_status_id = '" . (int)$order_status_id . "', notify = '"
            . (int)$notify . "', comment = '" . $this->db->escape(
                $comment
            ) . "', date_added = NOW()"
        );
    }

    /**
     * @param int|string $order_id
     * @param string $state
     * @param string $status
     *
     * @return void
     */
    public function updateOrderStateAndStatus(int|string $order_id, string $state, string $status): void
    {
        $this->db->query(
            "UPDATE `" . DB_PREFIX . "ngenius_networkinternational`
			 SET state = '" . $this->db->escape($state) . "',
				 status = '" . $this->db->escape($status) . "'
			 WHERE order_id = '" . (int)$order_id . "'"
        );
    }

    /**
     * Give permission to the added plugin files/folders
     */
    public function enablePermission(): void
    {
        $this->load->model('user/user_group');
        $this->model_user_user_group->addPermission($this->user->getId(), 'access', 'extension/report/ngenius');
        $this->model_user_user_group->addPermission($this->user->getId(), 'modify', 'extension/report/ngenius');
    }

    /**
     * Update to product table
     *
     * @param array $order_products
     */
    public function updateProduct(array $order_products): void
    {
        $this->load->model('sale/order');
        foreach ($order_products as $order_product) {
            $this->db->query(
                self::UPDATE_LITERAL . DB_PREFIX . "product SET quantity = (quantity + "
                . (int)$order_product['quantity'] . ") WHERE product_id = '"
                . (int)$order_product['product_id'] . "' AND subtract = '1'"
            );

            $order_options = $this->model_sale_order->getOptions(
                $order_product['order_id'],
                $order_product['order_product_id']
            );

            foreach ($order_options as $order_option) {
                $this->db->query(
                    self::UPDATE_LITERAL . DB_PREFIX . "product_option_value SET quantity = (quantity + "
                    . (int)$order_product['quantity'] . ") WHERE product_option_value_id = '"
                    . (int)$order_option['product_option_value_id'] . "' AND subtract = '1'"
                );
            }
        }
    }

    /**
     * @param string $ngeniusReference
     *
     * @return array|string|bool
     */
    public function getNGeniusOrder(string $ngeniusReference): array|string|bool
    {
        $this->ngenius = new NgeniusTools($this->registry);

        $request = new Request($this->ngenius);

        $httpTransfer = new NgeniusHTTPTransfer("");

        $httpTransfer->setTokenHeaders($this->ngenius->getApiKey());
        $httpTransfer->setHttpVersion($this->ngenius->getHttpVersion());

        $httpTransfer->build($request->tokenRequest());

        try {
            $token = NgeniusHTTPCommon::placeRequest($httpTransfer);

            if (is_string($token)) {
                $token = Validate::tokenValidate($token);

                if (!is_string($token)) {
                    return false;
                }

                $httpTransfer->setPaymentHeaders($token);

                $httpTransfer->build($request->fetchOrder($ngeniusReference));

                $response_enc = NgeniusHTTPCommon::placeRequest($httpTransfer);

                return is_string($response_enc) ? Validate::orderValidate($response_enc) : false;
            }
        } catch (\Throwable $error) {
            $this->ngenius->debug('N-GENIUS: Order status request failed: ' . $error->getMessage());
        }

        return false;
    }
}
