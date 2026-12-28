<?php
/**
 * PayBridge — penerima webhook untuk WHMCS.
 *
 * Daftarkan URL ini sebagai webhook URL aplikasi di portal PayBridge:
 *   https://DOMAIN-WHMCS-ANDA/modules/gateways/callback/paybridge.php
 *
 * Perilaku (lulus sertifikasi PayBridge):
 *  - Verifikasi header PayBridge-Signature (HMAC-SHA256) — signature salah DITOLAK.
 *  - Dedup via checkCbTransID (event/payment yang sama dua kali → aman).
 *  - payment.paid → addInvoicePayment; event lain di-ack tanpa aksi.
 *
 * Mata uang: nominal yang dikreditkan diambil dari metadata (mata uang invoice),
 * bukan dari data.amount yang selalu rupiah — invoice USD harus dikredit USD.
 * Lihat paybridge_link() di ../paybridge.php yang menuliskan metadata itu.
 */

require_once __DIR__ . '/../../../init.php';
require_once __DIR__ . '/../../../includes/gatewayfunctions.php';
require_once __DIR__ . '/../../../includes/invoicefunctions.php';

$gatewayModuleName = 'paybridge';
$gatewayParams = getGatewayVariables($gatewayModuleName);
if (!$gatewayParams['type']) {
    http_response_code(503);
    die('Module Not Activated');
}

$rawBody = file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_PAYBRIDGE_SIGNATURE'] ?? '';

// --- verifikasi signature: t=<unix>,v1=<hex hmac_sha256(secret, t.".".body)> ---
parse_str(str_replace(',', '&', $sigHeader), $sig);
$secret = $gatewayParams['webhookSecret'];
$valid = false;
if (!empty($sig['t']) && !empty($sig['v1']) && $secret) {
    $calc = hash_hmac('sha256', $sig['t'] . '.' . $rawBody, $secret);
    $valid = hash_equals($calc, strtolower($sig['v1']));
}
if (!$valid) {
    logTransaction($gatewayModuleName, $rawBody, 'Signature Invalid');
    http_response_code(400);
    die('invalid signature');
}

$event = json_decode($rawBody, true);
$type = $event['type'] ?? '';
$data = $event['data'] ?? [];

if ($type !== 'payment.paid') {
    // expired/refund dll — cukup di-ack; WHMCS tidak perlu aksi otomatis.
    logTransaction($gatewayModuleName, $rawBody, 'Ack (' . $type . ')');
    http_response_code(200);
    die('ok');
}

$meta = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
$invoiceId = (int) ($meta['whmcs_invoice_id'] ?? 0);
$paymentId = $data['id'] ?? '';

// Nominal yang dikreditkan: mata uang invoice, bukan rupiah hasil konversi.
$currency = strtoupper(trim((string) ($meta['whmcs_currency'] ?? '')));
$credit = isset($meta['whmcs_amount']) ? (float) $meta['whmcs_amount'] : 0.0;

if ($credit <= 0) {
    if ($currency !== '' && $currency !== 'IDR') {
        // Payment non-IDR tanpa nominal asli: data.amount rupiah tidak boleh dikreditkan
        // ke invoice USD. Berhenti keras supaya terlihat di Gateway Log, jangan menebak.
        logTransaction($gatewayModuleName, $rawBody, 'Amount Unresolved (' . $currency . ')');
        http_response_code(500);
        die('amount unresolved');
    }
    // Invoice IDR (atau payment lama sebelum metadata ini ada) — data.amount sudah benar.
    $credit = (float) ($data['amount'] ?? 0);
}

$invoiceId = checkCbInvoiceID($invoiceId, $gatewayParams['name']);
checkCbTransID($paymentId); // duplikat → WHMCS berhenti di sini

// Fee tidak dicatat: fee_payer=customer ditambahkan di luar invoice.
addInvoicePayment($invoiceId, $paymentId, $credit, 0, $gatewayModuleName);
logTransaction($gatewayModuleName, $rawBody, 'Successful');

http_response_code(200);
echo 'ok';
