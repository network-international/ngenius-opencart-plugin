<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\Catalog\Controller\Extension\Ngenius\Payment;

use Ngenius\NgeniusCommon\Formatter\ValueFormatter;
use NumberFormatter;
use Opencart\System\Engine\Controller;
use Opencart\System\Library\Cart\Customer;
use Opencart\System\Library\Tools\Validate;
use Opencart\System\Library\Tools\Request;
use Ngenius\NgeniusCommon\NgeniusHTTPCommon;
use Ngenius\NgeniusCommon\NgeniusHTTPTransfer;
use Opencart\System\Library\Ngenius as NGeniusTools;

require_once DIR_EXTENSION . 'ngenius/system/library/vendor/autoload.php';
require_once DIR_EXTENSION . 'ngenius/system/library/tools/request.php';
require_once DIR_EXTENSION . 'ngenius/system/library/tools/validate.php';
require_once DIR_EXTENSION . 'ngenius/system/library/ngenius.php';

/**
 * ControllerExtensionPaymentNgenius class
 */
class Ngenius extends Controller
{
    /**
     * N-Genius states
     */
    public const EXTENSION_LITERAL = "extension/ngenius/payment/ngenius";
    public const CHECKOUT_LITERAL  = "checkout/order";
    public const EMBEDDED_LITERAL  = "_embedded";

    private string $order_status;

    /**
     * Index
     * @return string
     */
    public function index(): string
    {
        if (isset($this->request->get['ref'])) {
            $this->redirect();

            return "";
        }
        $this->load->language(self::EXTENSION_LITERAL);

        $ngenius = new \Opencart\System\Library\Ngenius($this->registry);

        if ($ngenius->isComplete()) {
            $this->session->data['payment_initiated'] = true;
            $data['action']                           = $this->url->link(
                'extension/ngenius/payment/ngenius|process',
                '',
                true
            );
            $data['aft_enabled'] = (bool)$this->config->get('payment_ngenius_aft_enabled');
            $data['text_ngenius_confirm'] = $this->language->get('text_ngenius_confirm');
            $data['text_beneficiary_details'] = $this->language->get('text_beneficiary_details');
            $data['button_confirm'] = $this->language->get('button_confirm');
            $data['entry_recipient_name'] = $this->language->get('entry_recipient_name');
            $data['entry_purpose_of_payment'] = $this->language->get('entry_purpose_of_payment');
            $data['error_recipient_name_required'] = $this->language->get('error_recipient_name_required');
            $data['ngenius_recipient_name'] = '';
            $data['ngenius_purpose_of_payment'] = '';
        } else {
            $data['error'] = 'Not configured properly!';
        }

        return $this->load->view(self::EXTENSION_LITERAL, $data);
    }

    /**
     * Process the payment request
     */
    public function process(): void
    {
        if (!isset($this->session->data['payment_initiated'])) {
            $this->response->redirect($this->url->link('checkout/checkout'));
        }
        unset($this->session->data['payment_initiated']);

        if ($this->request->server['REQUEST_METHOD'] == 'POST') {
            $this->load->language(self::EXTENSION_LITERAL);

            if ($this->isAftRecipientNameMissing()) {
                $data['error'] = $this->language->get('error_recipient_name_required');
                $data['action'] = $this->url->link('extension/ngenius/payment/ngenius|process', '', true);
                $data['aft_enabled'] = true;
                $data['text_ngenius_confirm'] = $this->language->get('text_ngenius_confirm');
                $data['text_beneficiary_details'] = $this->language->get('text_beneficiary_details');
                $data['button_confirm'] = $this->language->get('button_confirm');
                $data['entry_recipient_name'] = $this->language->get('entry_recipient_name');
                $data['entry_purpose_of_payment'] = $this->language->get('entry_purpose_of_payment');
                $data['error_recipient_name_required'] = $this->language->get('error_recipient_name_required');
                $data['ngenius_recipient_name'] = trim((string)($this->request->post['ngenius_recipient_name'] ?? ''));
                $data['ngenius_purpose_of_payment'] = trim((string)($this->request->post['ngenius_purpose_of_payment'] ?? ''));
                $this->response->setOutput($this->load->view(self::EXTENSION_LITERAL, $data));

                return;
            }

            $this->load->model(self::CHECKOUT_LITERAL);

            $ngenius = new \Opencart\System\Library\Ngenius($this->registry);

            $request = new Request($ngenius);

            $httpTransfer = new NgeniusHTTPTransfer("");

            $httpTransfer->setTokenHeaders($ngenius->getApiKey());
            $httpTransfer->setHttpVersion($ngenius->getHttpVersion());

            $httpTransfer->build($request->tokenRequest());

            $token = NgeniusHTTPCommon::placeRequest($httpTransfer);

            if (is_string($token)) {
                $token = Validate::tokenValidate($token);
            }
            $order = $this->model_checkout_order->getOrder($this->session->data['order_id']);

            if ($token && is_string($token) && $order) {
                $paymentAction = $ngenius->getPaymentAction();
                $aftCheckoutData = $this->getAftCheckoutData();

                $requestArr = [];
                switch ($paymentAction) {
                    case 'sale':
                        $requestArr = $request->saleRequest($order, $aftCheckoutData);
                        break;
                    case 'authorize':
                        $requestArr = $request->authRequest($order, $aftCheckoutData);
                        break;
                    case 'purchase':
                        $requestArr = $request->purchaseRequest($order, $aftCheckoutData);
                        break;
                    default:
                        break;
                }

                $httpTransfer->build($requestArr);
                $httpTransfer->setPaymentHeaders($token);

                $response_enc = NgeniusHTTPCommon::placeRequest($httpTransfer);

                // --- DEBUG LOGGING: raw order-creation payload from N-Genius ---
                // Right after receiving the response, log sentinel markers
                // for the KSA wallet metadata fields (no raw payload body is
                // ever logged). Gated by the module's debug setting via
                // $ngenius->debug(), and never throws when the fields are
                // absent (standard UAE orders / non-wallet KSA payments).
                $decodedResponse = json_decode($response_enc, true);
                $walletMetadata  = [];

                if (is_array($decodedResponse)) {
                    $ngenius->debug(
                        Validate::formatDebugPayload('Order Creation Response (process)', $decodedResponse)
                    );

                    // Extract KSA payment wallet metadata (Samsung Pay / MADA)
                    // from the raw N-Genius response. Validate::extractWalletMetadata()
                    // performs a root-first, nested-payment-fallback waterfall
                    // lookup and safely casts the values, so no "Undefined
                    // array key" warnings are thrown when the fields are
                    // absent (standard UAE orders or non-wallet KSA payments).
                    $walletMetadata = Validate::extractWalletMetadata($decodedResponse);
                } else {
                    $ngenius->debug('N-Genius Checkout Error: Gateway returned non-array payload.');
                }
                // --- END DEBUG LOGGING ---

                $payment      = Validate::paymentUrlValidate($response_enc);

                if (isset($payment['data']) && isset($payment['url'])) {
                    $this->order_status = $ngenius::NG_PENDING;

                    $data['order_id']  = $order['order_id'];
                    $data['currency']  = $order['currency_code'];
                    $data['amount']    = $order['total'];
                    $data['reference'] = $payment['data']['reference'];
                    $data['action']    = $payment['data']['action'];
                    $data['state']     = $payment['data']['state'];
                    $data['status']    = $this->order_status;

                    $data = array_merge($data, $walletMetadata);


                    $this->load->model(self::EXTENSION_LITERAL);

                    $redirect_uri = $payment['url'];
                    $status_id    = $ngenius->getOrderStatusId($this, $data['status']);
                    $msg          = 'Customer redirected to payment gateway';

                    try {
                        $this->model_checkout_order->addHistory(
                            $this->session->data['order_id'],
                            $status_id,
                            $msg,
                            false
                        );
                    } catch (\Exception $ex) {
                        echo '<p>Please check your SMTP configuration!</p>';
                        echo $ex->getMessage();
                        exit;
                    }

                    if (!empty(
                    $this->model_extension_ngenius_payment_ngenius
                        ->getOrder($this->session->data['order_id'])
                        ->rows
                    )
                    ) {
                        $this->model_extension_ngenius_payment_ngenius->removeOrderInfo($data['order_id']);
                    }

                    try {
                        $this->model_extension_ngenius_payment_ngenius->insertOrderInfo($data);
                    } catch (\Exception $ex) {
                        $this->response->redirect($this->url->link('checkout/failure'));
                        exit;
                    }


                    $this->response->redirect($redirect_uri);
                } else {
                    if (!is_string($payment) || $payment === '') {
                        // Failed, timed out or unreadable order reply.
                        $payment = Validate::INVALID_RESPONSE_LITERAL;
                    }
                    echo "<h3><strong>Error: $payment</strong></h3>";
                    echo '<br>';
                    echo 'Use the browser back button to try again<br>';
                    echo 'If the problem persists please contact the store owner.';
                }
            } else {
                // No token
                $error = $token['error'] ?? 'Error! Invalid configuration.';
                echo "<h3><strong>Error: $error</strong></h3>";
                echo '<br>';
                echo 'Use the browser back button to try again<br>';
                echo 'If the problem persists please contact the store owner.';
            }
        } else {
            $this->response->redirect($this->url->link('checkout/checkout'));
        }
    }

    /**
     * Redirection
     */
    public function redirect(): void
    {
        if ($this->config->get('payment_ngenius_debug_cron')) {
            $data['error'] = '<div>This is a cron debugging test, the order is still in pending.<br><br><a href="/">Back</a></div>';
            $this->response->setOutput($this->load->view(self::EXTENSION_LITERAL, $data));

            return;
        }

        $redirect_url = $this->url->link('checkout');
        $order_ref    = $this->request->get['ref'] ?? null;
        if (isset($order_ref) && (!is_string($order_ref) || !preg_match('/^[A-Za-z0-9-]{1,64}$/', $order_ref))) {
            $this->response->redirect($this->url->link('checkout/failure'));

            return;
        }
        if (isset($order_ref)) {
            $this->load->model(self::EXTENSION_LITERAL);

            $redirectData = $this->model_extension_ngenius_payment_ngenius->processRedirect($order_ref);

            if (!empty($redirectData['unconfirmed'])) {
                $this->showPaymentUnconfirmed();

                return;
            }

            if (!isset($redirectData['error'])) {
                $redirect_url = $redirectData['redirect_url'];
            }
        }
        $this->response->redirect($redirect_url);
    }

    /**
     * Message page for a return whose payment outcome is not known yet.
     * Nothing is recorded against the order here.
     *
     * @return void
     */
    private function showPaymentUnconfirmed(): void
    {
        $this->load->language(self::EXTENSION_LITERAL);

        $data['heading_title'] = $this->language->get('heading_payment_unconfirmed');
        $data['text_error']    = $this->language->get('error_payment_unconfirmed');
        $data['breadcrumbs']   = [];
        $data['continue']      = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

        $this->document->setTitle($data['heading_title']);

        $data['column_left']    = $this->load->controller('common/column_left');
        $data['column_right']   = $this->load->controller('common/column_right');
        $data['content_top']    = $this->load->controller('common/content_top');
        $data['content_bottom'] = $this->load->controller('common/content_bottom');
        $data['footer']         = $this->load->controller('common/footer');
        $data['header']         = $this->load->controller('common/header');

        $this->response->setOutput($this->load->view('error/not_found', $data));
    }

    /**
     * @return void
     */
    public function cronTask(): void
    {
        $this->load->model(self::EXTENSION_LITERAL);
        $orders = $this->model_extension_ngenius_payment_ngenius->fetchOrder(
            "status = '" . NGeniusTools::NG_PENDING . "' AND DATE_ADD(created_at, interval 60 MINUTE) < NOW()
            AND (payment_id ='' OR payment_id ='null');"
        );

        $pblOrders = $this->model_extension_ngenius_payment_ngenius->fetchOrder(
            "status = '" . NGeniusTools::NG_PBL_PENDING . "' AND DATE_ADD(created_at, interval 60 MINUTE) < NOW()
            AND (payment_id ='' OR payment_id ='null');"
        );

        $this->model_extension_ngenius_payment_ngenius->processCron($orders);
        $this->model_extension_ngenius_payment_ngenius->processPBLCron($pblOrders);
    }

    /**
     * Collects optional checkout fields for AFT payload enrichment.
     */
    protected function getAftCheckoutData(): array
    {
        if (!(bool)$this->config->get('payment_ngenius_aft_enabled')) {
            return [];
        }

        return [
            'recipientName' => $this->request->post['ngenius_recipient_name'] ?? '',
            'purposeOfPayment' => $this->request->post['ngenius_purpose_of_payment'] ?? '',
            'purposeOfPaymentFallback' => (string)$this->config->get('payment_ngenius_aft_purpose_fallback'),
            'paymentFacilitatorName' => (string)$this->config->get('payment_ngenius_aft_payfac_name'),
        ];
    }

    protected function isAftRecipientNameMissing(): bool
    {
        if (!(bool)$this->config->get('payment_ngenius_aft_enabled')) {
            return false;
        }

        return trim((string)($this->request->post['ngenius_recipient_name'] ?? '')) === '';
    }
}
