<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

// Heading
$_['heading_title'] = 'N-Genius Online by Network - 1.3.1';

// Text
$_['text_extension'] = 'Extensions';
$_['text_success']   = 'Success: You have modified Ngenius payment module!';
$_['text_edit']      = 'Edit';
$_['text_ngenius']   = '<img src="/extension/ngenius/admin/view/image/payment/ngenius_logo.png"
alt="n-genius" title="n-genius" style="height: 18px;" />';

// Entry
$_['order_status'] = 'Status of new order';
$_['status']       = 'Status';
$_['sort_order']   = 'Sort Order';

$_['title']                      = 'Title';
$_['environment']                = 'Environment';
$_['uat']                        = 'Sandbox';
$_['live']                       = 'Live';
$_['text_uat']                   = 'uat';
$_['text_live']                  = 'live';
$_['tenant']                     = 'Tenant';
$_['network_international']      = 'Network International';
$_['text_network_international'] = 'networkinternational';
$_['authorize']                  = 'Authorize';
$_['sale']                       = 'Sale';
$_['purchase']                   = 'Purchase';
$_['text_authorize']             = 'authorize';
$_['text_sale']                  = 'sale';
$_['text_purchase']              = 'purchase';
$_['payment_action']             = 'Payment Action';
$_['outlet_ref']                 = 'Outlet Reference ID';
$_['api_key']                    = 'API Key';
$_['api_key_saved']              = 'Saved. Leave blank to keep the current key.';
$_['debug']                      = 'Debug Log';
$_['debug_cron']                 = 'Debug Cron';
$_['text_debug_yes']             = 'Yes';
$_['text_debug_no']              = 'No';
$_['text_title']                 = 'N-Genius Online by Network';
$_['uat_api_url_text']           = 'Sandbox API URL';
$_['uat_api_url_value']          = 'fggdfgfdgdfgfdgdfgfdgdfg';
$_['live_api_url_text']          = 'Live API URL';
$_['live_api_url_value']         = 'fggdfgfdgdfgfdgdfgfdgdfg';
$_['http_version']               = 'HTTP Version';
$_['aft_global_toggle']          = 'Enable AFT International Data';
$_['aft_purpose_fallback']       = 'Purpose of Payment Fallback';
$_['aft_purpose_fallback_help']  = 'Used when customer leaves Purpose of Payment empty (max 12 characters).';
$_['aft_payfac_name']            = 'Payment Facilitator Name';
$_['aft_payfac_name_help']       = 'Required when AFT International Data is enabled (max 25 characters).';
$_['aft_required_inline_text']    = 'Required when AFT International Data is enabled.';
$_['text_v_none']                = 'CURL_HTTP_VERSION_NONE';
$_['text_v_1_0']                 = 'CURL_HTTP_VERSION_1_0';
$_['text_v_1_1']                 = 'CURL_HTTP_VERSION_1_1';
$_['text_v_2_0']                 = 'CURL_HTTP_VERSION_2_0';
$_['text_v_2_TLS']               = 'CURL_HTTP_VERSION_2TLS';
$_['text_v_2_PRIOR']             = 'CURL_HTTP_VERSION_2_PRIOR_KNOWLEDGE';
$_['v_none']                     = 'None';
$_['v_1_0']                      = '1.0';
$_['v_1_1']                      = '1.1';
$_['v_2_0']                      = '2.0';
$_['v_2_TLS']                    = '2 (TLS)';
$_['v_2_PRIOR']                  = '2 (prior knowledge)';

// Multi-currency support
$_['add_outlet_ref']            = 'Add Additional Outlet Reference IDs (Optional)';
$_['add_outlet_button_text']    = 'Add Outlet Reference ID';
$_['remove_outlet_button_text'] = 'Delete Reference';

//column name
$_['column_order_id']                         = 'Order Id';
$_['column_amount']                           = 'Amount';
$_['column_currency']                         = 'Currency';
$_['column_reference']                        = 'Reference';
$_['column_action']                           = 'Action';
$_['column_state']                            = 'State';
$_['column_status']                           = 'Status';
$_['column_payment_id']                       = 'Payment Id';
$_['column_captured_amt']                     = 'Captured Amount';
$_['column_created_at']                       = 'Created Date';
$_['column_transactions']                     = 'Transactions';
$_['column_refund_history']                   = 'Refund History';
$_['column_customer_transaction_id']          = 'Id';
$_['column_customer_transaction_amount']      = 'Amount';
$_['column_customer_transaction_capture_id']  = 'Transaction Id';
$_['column_customer_transaction_refunded_id'] = 'Refunded Id';
$_['column_customer_transaction_action']      = 'Status / Actions';
$_['column_customer_transaction_date']        = 'Date';
$_['column_void']                             = 'Void';
$_['column_capture']                          = 'Capture';
$_['column_refund']                           = 'Refund';
$_['column_date']                             = 'Date';


// Button
$_['button_void']    = 'Void';
$_['button_capture'] = 'Capture';
$_['button_refund']  = 'Refund';
$_['button_filter']  = 'Filter';
$_['text_na']        = 'N/A';


$_['text_confirm_void']    = 'Are you sure you want to void this transaction?';
$_['text_confirm_capture'] = 'Are you sure you want to capture';
$_['text_confirm_refund']  = 'Are you sure you want to refund';
$_['error_permission']     = 'Warning: You do not have permission to modify payment N-Genius!';
$_['error_aft_payfac_name_required'] = 'Payment Facilitator Name is required when AFT International Data is enabled.';
$_['error_aft_purpose_fallback_required'] = 'Purpose of Payment Fallback is required when AFT International Data is enabled.';

// Manual Order
// Text
$_['text_extension']     = 'Extensions';
$_['text__header_title'] = 'Pay by link';

// Entry
$_['text_expiry_date']     = ' Expiry date (days)';
$_['text_payment_attempt'] = 'Payment attempt widget';
$_['text_amount_input']    = 'Amount';

//column name
$_['column_send_pbl'] = 'Send Pay By Link';
$_['column_cancel']   = 'Cancel PBL Order';

// Button
$_['button_pbl']    = 'Send PBL';
$_['button_cancel'] = 'Cancel PBL';

$_['ngenius_onboarding_url_uae'] = 'https://apply.network.ae/?channels=NI_WEBSITE&utm_source=OpenCart&utm_medium=referral&utm_content=link&utm_term=partner-plugins&utm_campaign=opencart-partner';
$_['ngenius_onboarding_url_ksa'] = 'https://self-onboarding.ksa.network.global/';
$_['id_text_align'] = 'style="margin-left: calc(100% / 12 * 1.6);"';
$_['url_text_style'] = 'style="font-weight:bold;color:#007bff;text-decoration:underline;"';
