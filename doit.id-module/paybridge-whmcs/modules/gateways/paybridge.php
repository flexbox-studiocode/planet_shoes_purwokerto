<?php
/**
 * PayBridge — WHMCS Payment Gateway Module
 *
 * Aktif berdampingan dengan gateway lain (mis. Duitku tetap melayani VA
 * Mandiri; PayBridge melayani metode lain). Alur: create payment via API
 * PayBridge → pelanggan diarahkan ke halaman bayar hosted → webhook
 * payment.paid menandai invoice lunas (lihat callback/paybridge.php).
 *
 * Mata uang: PayBridge hanya menerima rupiah. Invoice tetap tampil dalam mata
 * uang pelanggan; nominal dikonversi ke IDR saat request memakai kurs OSIP
 * (kurs_cost dari feed OSIP Domain Pricing) supaya harga domain dan pembayaran
 * memakai satu kurs yang sama. Invoice IDR lewat apa adanya.
 *
 * Pemasangan:
 *   1. Salin folder modules/ ke root WHMCS.
 *   2. Setup → Payment Gateways → aktifkan "PayBridge".
 *   3. Isi API Key + Webhook Signing Secret (portal PayBridge → Developer).
 *   4. Set webhook URL aplikasi di portal PayBridge ke:
 *      https://DOMAIN-WHMCS-ANDA/modules/gateways/callback/paybridge.php
 *
 * Metode: centang sebanyak yang mau dilayani. Satu centang = tombol bayar
 * langsung. Lebih dari satu = pelanggan memilih dulu di halaman invoice, baru
 * payment dibuat untuk metode yang dipilih.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

function paybridge_MetaData()
{
    return [
        'DisplayName' => 'DoIT - PayBridge',
        'APIVersion' => '1.1',
        'DisableLocalCreditCardInput' => true,
        'TokenisedStorage' => false,
    ];
}

/**
 * Metode yang bisa dilayani. Kunci = nilai `rail`/`va_bank` PayBridge,
 * `admin` = label di form config, `customer` = label di pemilih metode invoice.
 */
function paybridge_methods()
{
    return [
        'any' => ['admin' => 'Semua metode — pelanggan memilih di halaman bayar PayBridge', 'customer' => 'Semua metode'],
        'qris' => ['admin' => 'QRIS (semua e-wallet & m-banking)', 'customer' => 'QRIS'],
        'va:bnia' => ['admin' => 'VA BNI', 'customer' => 'VA BNI'],
        'va:brin' => ['admin' => 'VA BRI (BRIVA)', 'customer' => 'VA BRI'],
        'va:bmri' => ['admin' => 'VA Mandiri', 'customer' => 'VA Mandiri'],
        'va:cimb' => ['admin' => 'VA CIMB Niaga', 'customer' => 'VA CIMB Niaga'],
        'va:permata' => ['admin' => 'VA Permata', 'customer' => 'VA Permata'],
        'va:maybank' => ['admin' => 'VA Maybank', 'customer' => 'VA Maybank'],
        'va:danamon' => ['admin' => 'VA Danamon', 'customer' => 'VA Danamon'],
        'va:bsyi' => ['admin' => 'VA BSI', 'customer' => 'VA BSI'],
        'va:neo' => ['admin' => 'VA BNC (Bank Neo Commerce)', 'customer' => 'VA BNC'],
    ];
}

/** Nama setting untuk satu metode: va:bnia → m_va_bnia. */
function paybridge_method_setting($code)
{
    return 'm_' . str_replace(':', '_', $code);
}

function paybridge_config()
{
    $fields = [
        'FriendlyName' => ['Type' => 'System', 'Value' => 'DoIT - PayBridge'],
        'apiKey' => [
            'FriendlyName' => 'API Key',
            'Type' => 'password',
            'Size' => '60',
            'Description' => 'pb_live_… atau pb_test_… — dari portal PayBridge → Developer. Prefix key menentukan environment; base URL tidak berubah.',
        ],
        'webhookSecret' => [
            'FriendlyName' => 'Webhook Signing Secret',
            'Type' => 'password',
            'Size' => '60',
            'Description' => 'whs_… — tampil di portal PayBridge → Developer (kolom signing secret).',
        ],
    ];

    // WHMCS tidak punya tipe multi-select, jadi satu checkbox per metode.
    // FriendlyName kosong di baris berikutnya supaya tampil sebagai satu grup.
    $first = true;
    foreach (paybridge_methods() as $code => $labels) {
        $note = '';
        if ($code === 'any') {
            $note = ' <em>(bila dicentang, centang lain diabaikan)</em>'
                . '<br>Centang lebih dari satu → pelanggan memilih di halaman invoice.'
                . ' Metode yang dicentang harus aktif di portal PayBridge → Metode Pembayaran.';
        }
        $fields[paybridge_method_setting($code)] = [
            'FriendlyName' => $first ? 'Metode' : '',
            'Type' => 'yesno',
            'Description' => $labels['admin'] . $note,
        ];
        $first = false;
    }

    $fields['baseUrl'] = [
        'FriendlyName' => 'Base URL',
        'Type' => 'text',
        'Size' => '50',
        'Default' => 'https://pay.doit.id',
        'Description' => 'Biarkan default kecuali diberi tahu berbeda.',
    ];

    return $fields;
}

/**
 * Metode yang dicentang admin. "Semua metode" menang atas centang lain, dan
 * tanpa centang sama sekali gateway jatuh ke "any" supaya tetap bisa dipakai.
 *
 * @return string[]
 */
function paybridge_enabled_methods($params)
{
    $enabled = [];
    foreach (array_keys(paybridge_methods()) as $code) {
        if (!empty($params[paybridge_method_setting($code)])) {
            $enabled[] = $code;
        }
    }

    if ($enabled === [] || in_array('any', $enabled, true)) {
        return ['any'];
    }

    return $enabled;
}

/**
 * Metode → rail + va_bank untuk payload PayBridge.
 *
 * @return array{rail:string,va_bank:?string}
 */
function paybridge_rail($method)
{
    if (strpos($method, 'va:') === 0) {
        return ['rail' => 'va', 'va_bank' => substr($method, 3)];
    }

    return ['rail' => $method === 'any' ? 'any' : 'qris', 'va_bank' => null];
}

/* ---------------------------------------------------------------------------
 * HTTP
 * ------------------------------------------------------------------------ */

/** Nilai yang harus disamarkan di Module Log. */
function paybridge_mask($params)
{
    return array_values(array_filter([
        (string) ($params['apiKey'] ?? ''),
        (string) ($params['webhookSecret'] ?? ''),
    ], 'strlen'));
}

function paybridge_base_url($params)
{
    return rtrim(($params['baseUrl'] ?: 'https://pay.doit.id'), '/');
}

/**
 * Satu panggilan ke API PayBridge. Selalu menulis ke Module Log WHMCS dengan
 * API key + signing secret tersamarkan.
 *
 * @return array{ok:bool,status:int,json:array,error:string,retry_after:int}
 */
function paybridge_api($params, $method, $path, ?array $payload = null, array $extraHeaders = [])
{
    $url = paybridge_base_url($params) . $path;
    $apiKey = (string) ($params['apiKey'] ?? '');

    $headers = array_merge([
        'Authorization: Bearer ' . $apiKey,
        'Accept: application/json',
    ], $extraHeaders);

    $body = null;
    if ($payload !== null) {
        $body = json_encode($payload);
        $headers[] = 'Content-Type: application/json';
    }

    $retryAfter = 0;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$retryAfter) {
            if (stripos($line, 'retry-after:') === 0) {
                $retryAfter = (int) trim(substr($line, 12));
            }
            return strlen($line);
        },
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $raw = curl_exec($ch);
    $curlErr = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $out = ['ok' => false, 'status' => $status, 'json' => [], 'error' => '', 'retry_after' => $retryAfter];

    if ($raw === false) {
        $out['error'] = 'PayBridge tidak terjangkau: ' . ($curlErr ?: 'tidak ada respons');
    } else {
        $json = json_decode((string) $raw, true);
        $out['json'] = is_array($json) ? $json : [];

        if ($status >= 200 && $status < 300) {
            if (is_array($json)) {
                $out['ok'] = true;
            } else {
                $out['error'] = 'Respons bukan JSON: ' . substr((string) $raw, 0, 200);
            }
        } elseif ($status === 429) {
            $out['error'] = 'Rate limited (429)' . ($retryAfter > 0 ? ', coba lagi dalam ' . $retryAfter . ' detik' : '');
        } else {
            $code = (string) ($out['json']['error']['code'] ?? '');
            $msg = (string) ($out['json']['error']['message'] ?? '');
            $out['error'] = $msg !== ''
                ? $msg . ($code !== '' ? ' [' . $code . ']' : '')
                : 'HTTP ' . $status . ': ' . substr((string) $raw, 0, 200);
        }
    }

    logModuleCall(
        'paybridge',
        trim($method . ' ' . $path),
        $payload !== null ? $payload : $url,
        $raw === false ? ('curl error: ' . $curlErr) : $raw,
        ['http_status' => $status, 'ok' => $out['ok'], 'error' => $out['error']],
        paybridge_mask($params)
    );

    return $out;
}

/* ---------------------------------------------------------------------------
 * Kurs OSIP
 *
 * Sumber kurs hanya satu: kurs_cost dari feed OSIP Domain Pricing — kurs yang
 * sama dipakai IDCHPremiumDomain. Jangan tambah sumber kurs kedua.
 * ------------------------------------------------------------------------ */

/** Path lib modul lain, ROOTDIR dulu (pola sama dengan includes/hooks/addFeeLayanan.php). */
function paybridge_addon_lib($relative)
{
    $candidates = [];
    if (defined('ROOTDIR')) {
        $candidates[] = ROOTDIR . '/modules/addons/' . $relative;
    }
    $candidates[] = dirname(__DIR__, 2) . '/modules/addons/' . $relative;

    foreach ($candidates as $file) {
        if (is_file($file)) {
            return $file;
        }
    }

    return null;
}

function paybridge_kurs_cache_file()
{
    $dir = null;
    if (defined('ROOTDIR') && is_dir(ROOTDIR . '/templates_c') && is_writable(ROOTDIR . '/templates_c')) {
        $dir = ROOTDIR . '/templates_c';
    }

    return rtrim($dir ?: sys_get_temp_dir(), '/\\') . '/paybridge_osip_kurs.json';
}

/**
 * Kurs USD→IDR dari OSIP. 0.0 berarti tidak tersedia — pemanggil harus menolak
 * transaksi, bukan menganggap kursnya 1:1.
 */
function paybridge_osip_kurs()
{
    static $memo = null;
    if ($memo !== null) {
        return $memo;
    }

    // Jalur utama: cache milik IDCHPremiumDomain, supaya kursnya benar-benar satu.
    if (!function_exists('idch_pd_osip_kurs_cost')) {
        $lib = paybridge_addon_lib('IDCHPremiumDomain/lib/api_sources.php');
        if ($lib !== null) {
            try {
                require_once $lib;
            } catch (\Throwable $e) {
                // Addon tidak bisa dimuat — pakai jalur cadangan di bawah.
            }
        }
    }
    if (function_exists('idch_pd_osip_kurs_cost')) {
        $kurs = (float) idch_pd_osip_kurs_cost();
        if ($kurs > 0) {
            return $memo = $kurs;
        }
    }

    return $memo = paybridge_osip_kurs_direct();
}

/** Cadangan bila IDCHPremiumDomain tidak terpasang: baca feed OSIP sendiri, cache 6 jam. */
function paybridge_osip_kurs_direct()
{
    $cacheFile = paybridge_kurs_cache_file();
    if (is_file($cacheFile)) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && (int) ($cached['expires'] ?? 0) > time() && (float) ($cached['kurs'] ?? 0) > 0) {
            return (float) $cached['kurs'];
        }
    }

    if (!function_exists('osipdp_fetch_feed')) {
        $lib = paybridge_addon_lib('OSIPDomainPricing/lib/sync.php');
        if ($lib === null) {
            return 0.0;
        }
        try {
            require_once $lib;
        } catch (\Throwable $e) {
            return 0.0;
        }
    }
    if (!function_exists('osipdp_settings') || !function_exists('osipdp_fetch_feed')) {
        return 0.0;
    }

    $settings = osipdp_settings();
    $feed = osipdp_fetch_feed($settings['feed_url'], $settings['api_key']);
    if (!$feed['ok']) {
        return 0.0;
    }

    $kurs = (float) ($feed['data']['kurs_cost'] ?? ($feed['data']['kurs'] ?? 0));
    if ($kurs <= 0) {
        return 0.0;
    }

    @file_put_contents($cacheFile, json_encode(['kurs' => $kurs, 'expires' => time() + 6 * 3600]));

    return $kurs;
}

/**
 * Nominal invoice → rupiah bulat untuk PayBridge.
 *
 * @return array{ok:bool,idr:int,rate:float,error:string}
 */
function paybridge_to_idr($amount, $currency)
{
    $currency = strtoupper(trim((string) $currency));
    $fail = ['ok' => false, 'idr' => 0, 'rate' => 0.0, 'error' => ''];

    if ($amount <= 0) {
        $fail['error'] = 'Nominal invoice tidak valid.';
        return $fail;
    }

    if ($currency === '' || $currency === 'IDR') {
        return ['ok' => true, 'idr' => (int) round($amount), 'rate' => 1.0, 'error' => ''];
    }

    if ($currency !== 'USD') {
        $fail['error'] = 'Mata uang ' . $currency . ' tidak didukung — kurs OSIP hanya USD→IDR.';
        return $fail;
    }

    $kurs = paybridge_osip_kurs();
    if ($kurs <= 0) {
        $fail['error'] = 'Kurs OSIP tidak tersedia (cek setting OSIP Domain Pricing → feed URL / API key).';
        return $fail;
    }

    return ['ok' => true, 'idr' => (int) round($amount * $kurs), 'rate' => $kurs, 'error' => ''];
}

/* ---------------------------------------------------------------------------
 * Checkout
 * ------------------------------------------------------------------------ */

/**
 * Berapa kali payment untuk reference ini sudah mati (expired/failed).
 * null = tidak bisa dipastikan (API gagal / bentuk respons asing).
 *
 * Dipakai sebagai suffix idempotency key: selama masih ada payment pending,
 * angkanya tidak berubah sehingga request ulang mengembalikan payment yang sama
 * (VA/QR lama tetap dipakai). Begitu satu payment expired, angkanya naik dan
 * pelanggan mendapat VA/QR baru, bukan halaman bayar yang sudah mati.
 */
function paybridge_dead_attempts($params, $reference)
{
    $res = paybridge_api($params, 'GET', '/v1/payments?reference=' . rawurlencode($reference) . '&limit=50');
    if (!$res['ok']) {
        return null;
    }

    $json = $res['json'];
    $items = null;
    if (isset($json['data']) && is_array($json['data'])) {
        $items = $json['data'];
    } elseif (isset($json['id'])) {
        $items = [$json];
    } elseif ($json === [] || isset($json[0])) {
        $items = $json;
    }

    if (!is_array($items)) {
        // Bentuk respons tidak dikenali: jangan tebak-tebak. Menebak attempt 0 berisiko
        // memutar ulang payment yang sudah expired ke pelanggan.
        logModuleCall(
            'paybridge',
            'list_payments.unrecognised_shape',
            $reference,
            $json,
            ['note' => 'Suffix idempotency tidak bisa dihitung — pembuatan payment dibatalkan.'],
            paybridge_mask($params)
        );

        return null;
    }

    $dead = 0;
    foreach ($items as $payment) {
        if (!is_array($payment) || (string) ($payment['reference'] ?? '') !== $reference) {
            continue;
        }
        $status = strtolower((string) ($payment['status'] ?? ''));
        if ($status === 'expired' || $status === 'failed') {
            $dead++;
        }
    }

    return $dead;
}

/** URL halaman invoice ini, dipakai pemilih metode untuk kembali dengan pilihan. */
function paybridge_invoice_url($params)
{
    return rtrim((string) ($params['systemurl'] ?? ''), '/')
        . '/viewinvoice.php?id=' . (int) $params['invoiceid'];
}

/**
 * Skrip pemilih metode. Diambilnya halaman invoice itu sendiri lalu ditukar
 * potongan #paybridge-inner-nya, bukan endpoint JSON tersendiri: sesi login,
 * kepemilikan invoice, dan perhitungan sisa tagihan tetap ditangani WHMCS.
 *
 * Kalau skrip gagal jalan, atribut onchange jatuh ke navigasi biasa.
 */
function paybridge_picker_script()
{
    return '<script>'
        . 'if(!window.paybridgePick){window.paybridgePick=function(sel){'
        . 'var url=sel.value;if(!url){return;}'
        . 'var box=document.getElementById("paybridge-inner");'
        . 'if(!box||!window.fetch||!window.DOMParser){window.location.href=url;return;}'
        . 'sel.disabled=true;box.style.opacity="0.5";'
        . 'fetch(url,{credentials:"same-origin"}).then(function(r){'
        . 'if(!r.ok){throw new Error("http");}return r.text();'
        . '}).then(function(html){'
        . 'var next=new DOMParser().parseFromString(html,"text/html").getElementById("paybridge-inner");'
        . 'if(!next){throw new Error("fragment");}'
        . 'box.innerHTML=next.innerHTML;box.style.opacity="";'
        . '}).catch(function(){window.location.href=url;});'
        . '};}'
        . '</script>';
}

/**
 * Dropdown metode. Meniru select "Payment Method" tepat di atasnya — daftar
 * tombol memanjang tidak muat di sidebar invoice.
 */
function paybridge_picker_html($params, array $enabled, $selected)
{
    $methods = paybridge_methods();
    $base = paybridge_invoice_url($params);

    $options = '<option value="">— Pilih metode pembayaran —</option>';
    $links = '';
    foreach ($enabled as $code) {
        $url = htmlspecialchars($base . '&pbm=' . urlencode($code), ENT_QUOTES);
        $label = htmlspecialchars($methods[$code]['customer'] ?? $code, ENT_QUOTES);
        $options .= '<option value="' . $url . '"' . ($code === $selected ? ' selected' : '') . '>'
            . $label . '</option>';
        $links .= '<li><a href="' . $url . '">' . $label . '</a></li>';
    }

    return '<select class="form-control" onchange="'
        . 'if(window.paybridgePick){window.paybridgePick(this)}'
        . 'else if(this.value){window.location.href=this.value}">'
        . $options
        . '</select>'
        . '<noscript><ul class="list-unstyled" style="margin-top:8px">' . $links . '</ul></noscript>';
}

/**
 * Buat payment untuk satu metode dan kembalikan tombol bayarnya (atau pesan
 * kenapa belum bisa). Dipanggil hanya setelah metode dipastikan.
 */
function paybridge_payment_action($params, $method)
{
    $invoiceId = (int) $params['invoiceid'];
    $invoiceAmount = (float) $params['amount'];
    $currency = strtoupper(trim((string) ($params['currency'] ?? '')));

    $conv = paybridge_to_idr($invoiceAmount, $currency);
    if (!$conv['ok']) {
        logModuleCall(
            'paybridge',
            'currency.unsupported',
            ['invoiceid' => $invoiceId, 'amount' => $invoiceAmount, 'currency' => $currency],
            $conv['error'],
            [],
            paybridge_mask($params)
        );

        return '<div class="alert alert-danger">Pembayaran belum bisa dibuat untuk mata uang invoice ini. Silakan hubungi kami.</div>';
    }

    $railInfo = paybridge_rail($method);
    $rail = $railInfo['rail'];
    $vaBank = $railInfo['va_bank'];
    $reference = 'WHMCS/INV/' . $invoiceId;

    // Idempotency dikunci ke nominal MATA UANG INVOICE, bukan hasil konversi:
    // kurs OSIP yang berubah tidak boleh melahirkan payment kedua untuk invoice
    // yang sama. Suffix a{n} naik hanya setelah payment sebelumnya expired.
    $attempt = paybridge_dead_attempts($params, $reference);
    if ($attempt === null) {
        // Tanpa hitungan attempt yang pasti, key bisa memutar ulang payment expired.
        // Penyebabnya sudah tercatat di Module Log oleh paybridge_dead_attempts().
        return '<div class="alert alert-warning">Belum bisa membuat pembayaran saat ini. Coba pilih lagi sebentar lagi.</div>';
    }

    $idemKey = 'whmcs-' . $invoiceId
        . '-' . (int) round($invoiceAmount * 100) . '-' . ($currency !== '' ? strtolower($currency) : 'idr')
        . '-' . $rail . ($vaBank ? '-' . $vaBank : '')
        . '-a' . $attempt;

    $payload = [
        'amount' => $conv['idr'],
        'rail' => $rail,
        'reference' => $reference,
        'return_url' => $params['returnurl'],
        'customer' => ['name' => trim(($params['clientdetails']['firstname'] ?? '') . ' ' . ($params['clientdetails']['lastname'] ?? ''))],
        // Callback memakai nominal + mata uang di sini untuk mengkredit invoice,
        // supaya tidak ada selisih kurs saat dikonversi balik.
        'metadata' => [
            'whmcs_invoice_id' => $invoiceId,
            'whmcs_amount' => number_format($invoiceAmount, 2, '.', ''),
            'whmcs_currency' => $currency !== '' ? $currency : 'IDR',
            'whmcs_kurs' => (string) $conv['rate'],
        ],
    ];
    if ($vaBank !== null) {
        $payload['va_bank'] = $vaBank;
    }

    $res = paybridge_api($params, 'POST', '/v1/payments', $payload, ['Idempotency-Key: ' . $idemKey]);

    if (!$res['ok'] || empty($res['json']['hosted_url'])) {
        $customerMsg = $res['status'] === 429
            ? 'Sedang ramai, coba pilih lagi sebentar lagi.'
            : 'Pembayaran gagal dibuat. Coba lagi, atau hubungi kami bila tetap gagal.';

        return '<div class="alert alert-danger">' . htmlspecialchars($customerMsg) . '</div>';
    }

    $btn = htmlspecialchars($params['langpaynow'] ?: 'Bayar Sekarang', ENT_QUOTES);
    $url = htmlspecialchars($res['json']['hosted_url'], ENT_QUOTES);

    return '<a class="btn btn-success" href="' . $url . '">' . $btn . '</a>';
}

function paybridge_link($params)
{
    // Satu metode dicentang → langsung tombol bayar. Lebih dari satu → dropdown;
    // payment baru dibuat setelah pelanggan memilih, jadi membuka invoice tidak
    // memesan VA.
    $enabled = paybridge_enabled_methods($params);
    if (count($enabled) === 1) {
        return paybridge_payment_action($params, $enabled[0]);
    }

    $chosen = isset($_GET['pbm']) ? (string) $_GET['pbm'] : '';
    $method = in_array($chosen, $enabled, true) ? $chosen : null;
    $action = $method === null ? '' : paybridge_payment_action($params, $method);

    // Skrip di luar #paybridge-inner supaya tidak ikut tertukar saat swap.
    return paybridge_picker_script()
        . '<div id="paybridge-inner">'
        . paybridge_picker_html($params, $enabled, $method)
        . ($action !== '' ? '<div style="margin-top:8px">' . $action . '</div>' : '')
        . '</div>';
}
