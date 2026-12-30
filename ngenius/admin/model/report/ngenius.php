<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\Admin\Model\Extension\Ngenius\Report;

use Opencart\System\Engine\Model;

require_once DIR_EXTENSION . 'ngenius/system/library/ngenius.php';

class Ngenius extends Model
{
    public function getQuery(array $data = []): string
    {
        $sql = "";
        $sql .= " WHERE nid > 0";

        if (!empty($data['filter_order_id'])) {
            $sql .= " and order_id LIKE '%" . (int)$data['filter_order_id'] . "%'";
        }

        if (!empty($data['filter_amount'])) {
            $sql .= " and amount LIKE '%" . (int)$data['filter_amount'] . "%'";
        }

        if (!empty($data['filter_action'])) {
            $sql .= " and action = '" . $this->escapeFilter($data['filter_action']) . "'";
        }

        if (!empty($data['filter_status'])) {
            $sql .= " and status = '" . $this->escapeFilter($data['filter_status']) . "'";
        }

        if (!empty($data['filter_state'])) {
            $sql .= " and state = '" . $this->escapeFilter($data['filter_state']) . "'";
        }

        if (!empty($data['filter_payment_id'])) {
            $sql .= " and payment_id LIKE '%" . $this->escapeFilter($data['filter_payment_id']) . "%'";
        }

        if (!empty($data['filter_reference'])) {
            $sql .= " and reference LIKE '%" . $this->escapeFilter($data['filter_reference']) . "%'";
        }

        if (!empty($data['filter_captured_amt'])) {
            $sql .= " and captured_amt LIKE '%" . (int)$data['filter_captured_amt'] . "%'";
        }

        return $sql . " ORDER BY nid DESC";
    }

    /**
     * Escapes a text filter value for use inside a quoted SQL string.
     *
     * @param mixed $value
     *
     * @return string
     */
    private function escapeFilter(mixed $value): string
    {
        return is_scalar($value) ? $this->db->escape((string)$value) : '';
    }

    public function getOrders(array $data = []): array
    {
        $sql = "SELECT * FROM " . DB_PREFIX . "ngenius_networkinternational";
        $sql .= $this->getQuery($data);
        if (isset($data['start']) || isset($data['limit'])) {
            if ($data['start'] < 0) {
                $data['start'] = 0;
            }

            if ($data['limit'] < 1) {
                $data['limit'] = 2;
            }
            $sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
        }
        $query = $this->db->query($sql);

        return $query->rows;
    }

    public function getTotalOrders(array $data = []): int
    {
        $sql   = "SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "ngenius_networkinternational`";
        $sql   .= $this->getQuery($data);
        $query = $this->db->query($sql);

        return (int)$query->row['total'];
    }

    public function getNgeniusOrderSatuts(): array
    {
        $ngenius = new \Opencart\System\Library\Ngenius($this->registry);

        return array(
            $ngenius::NG_PENDING     => $ngenius::NG_PENDING,
            $ngenius::NG_PROCESSING  => $ngenius::NG_PROCESSING,
            $ngenius::NG_FAILED      => $ngenius::NG_FAILED,
            $ngenius::NG_COMPLETE    => $ngenius::NG_COMPLETE,
            $ngenius::NG_AUTHORISED  => $ngenius::NG_AUTHORISED,
            $ngenius::NG_F_CAPTURED  => $ngenius::NG_F_CAPTURED,
            $ngenius::NG_P_CAPTURED  => $ngenius::NG_P_CAPTURED,
            $ngenius::NG_AUTH_REV    => $ngenius::NG_AUTH_REV,
            $ngenius::NG_F_REFUNDED  => $ngenius::NG_F_REFUNDED,
            $ngenius::NG_P_REFUNDED  => $ngenius::NG_P_REFUNDED,
            $ngenius::NG_PBL_PENDING => $ngenius::NG_PBL_PENDING,
            $ngenius::NG_REVIEW      => $ngenius::NG_REVIEW
        );
    }
}
