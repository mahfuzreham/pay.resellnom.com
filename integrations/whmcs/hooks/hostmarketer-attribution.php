<?php
/**
 * HostMarketer WHMCS attribution hook.
 * Copy to WHMCS/includes/hooks/hostmarketer-attribution.php
 * Configure the URL and webhook bearer key below. Never commit a live key to a public repository.
 */
if (!defined('WHMCS')) { die('This file cannot be accessed directly'); }
define('HM_ATTRIBUTION_WEBHOOK_URL', 'https://YOUR-HOSTMARKETER-DOMAIN/purchase-webhook.php');
define('HM_ATTRIBUTION_WEBHOOK_KEY', 'PASTE_ONE_TIME_WEBHOOK_KEY_HERE');

add_hook('ClientAreaPage', 1, function ($vars) {
    $token = $_GET['hm_click'] ?? '';
    if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
        $_SESSION['hm_campaign_click'] = $token;
    }
});

add_hook('AfterShoppingCartCheckout', 1, function ($vars) {
    try {
        $orderId = (int)($vars['OrderID'] ?? $vars['orderid'] ?? 0);
        if (!$orderId || !class_exists('WHMCS\\Database\\Capsule')) { return; }
        $order = WHMCS\\Database\\Capsule::table('tblorders')->where('id', $orderId)->first();
        if (!$order) { return; }
        $client = WHMCS\\Database\\Capsule::table('tblclients')->where('id', $order->userid)->first();
        if (!$client || empty($client->email)) { return; }
        $payload = [
            'external_order_id' => (string)$order->id,
            'email' => (string)$client->email,
            'amount' => isset($order->amount) ? (float)$order->amount : null,
            'currency' => '',
            'ordered_at' => $order->date ?? date('Y-m-d H:i:s'),
            'tracking_token' => (string)($_SESSION['hm_campaign_click'] ?? ''),
        ];
        $ch = curl_init(HM_ATTRIBUTION_WEBHOOK_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . HM_ATTRIBUTION_WEBHOOK_KEY],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        curl_exec($ch);
        curl_close($ch);
        unset($_SESSION['hm_campaign_click']);
    } catch (Throwable $e) {
        logActivity('HostMarketer attribution hook error: ' . $e->getMessage());
    }
});
