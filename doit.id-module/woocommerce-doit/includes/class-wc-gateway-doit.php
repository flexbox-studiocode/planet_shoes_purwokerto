<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gateway doit.id: buat tagihan lewat API, arahkan pelanggan ke halaman bayar
 * hosted, dan tandai pesanan lunas dari webhook payment.paid. Tidak ada data
 * kartu atau rekening yang lewat toko; semuanya terjadi di pay.doit.id.
 */
class WC_Gateway_Doit extends WC_Payment_Gateway
{
    const API_BASE = 'https://pay.doit.id';

    /** @var bool */
    protected $testmode = true;

    public function __construct()
    {
        $this->id                 = 'doit';
        $this->icon               = apply_filters('doit_wc_icon', DOIT_WC_URL . 'assets/doit.svg');
        $this->has_fields         = false;
        $this->method_title       = 'doit.id';
        $this->method_description = 'QRIS, Virtual Account, dan transfer bank lewat doit.id. '
            . 'Webhook URL untuk diisi di portal doit.id (menu Developer, aplikasi Anda): '
            . '<code>' . esc_html($this->webhook_url()) . '</code>';
        $this->supports           = array('products');

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = $this->get_option('title', 'QRIS / Virtual Account (doit.id)');
        $this->description = $this->get_option('description', 'Bayar lewat QRIS, Virtual Account, atau transfer bank. Anda akan diarahkan ke halaman bayar doit.id.');
        $this->testmode    = 'yes' === $this->get_option('testmode', 'yes');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('woocommerce_api_doit', array($this, 'handle_webhook'));
        add_action('woocommerce_thankyou_' . $this->id, array($this, 'thankyou_check'));
    }

    public function webhook_url()
    {
        return function_exists('WC') ? WC()->api_request_url('doit') : home_url('/?wc-api=doit');
    }

    public function init_form_fields()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => 'Aktifkan',
                'type'    => 'checkbox',
                'label'   => 'Aktifkan pembayaran lewat doit.id',
                'default' => 'no',
            ),
            'title' => array(
                'title'       => 'Judul di checkout',
                'type'        => 'text',
                'description' => 'Yang dilihat pelanggan saat memilih cara bayar.',
                'default'     => 'QRIS / Virtual Account (doit.id)',
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'   => 'Keterangan di checkout',
                'type'    => 'textarea',
                'default' => 'Bayar lewat QRIS, Virtual Account, atau transfer bank. Anda akan diarahkan ke halaman bayar doit.id.',
            ),
            'testmode' => array(
                'title'       => 'Mode test (sandbox)',
                'type'        => 'checkbox',
                'label'       => 'Pakai API key test; tidak ada uang sungguhan yang berpindah',
                'default'     => 'yes',
                'description' => 'Matikan setelah akun doit.id Anda disetujui untuk live dan API key live terisi.',
            ),
            'api_key_test' => array(
                'title'       => 'API key test',
                'type'        => 'password',
                'description' => 'Diawali <code>pb_test_</code>. Ambil di portal doit.id, menu Developer.',
            ),
            'secret_test' => array(
                'title'       => 'Signing secret test',
                'type'        => 'password',
                'description' => 'Signing secret aplikasi test (menu Developer). Dipakai memverifikasi webhook.',
            ),
            'api_key_live' => array(
                'title'       => 'API key live',
                'type'        => 'password',
                'description' => 'Diawali <code>pb_live_</code>. Terbuka setelah akun disetujui live.',
            ),
            'secret_live' => array(
                'title'       => 'Signing secret live',
                'type'        => 'password',
                'description' => 'Signing secret aplikasi live.',
            ),
            'rail' => array(
                'title'       => 'Metode pembayaran',
                'type'        => 'select',
                'default'     => 'any',
                'options'     => array(
                    'any'  => 'Biarkan pelanggan memilih di halaman bayar (disarankan)',
                    'qris' => 'QRIS saja',
                    'va'   => 'Virtual Account saja (pilih bank di bawah)',
                ),
            ),
            'va_bank' => array(
                'title'       => 'Bank Virtual Account',
                'type'        => 'select',
                'default'     => 'bmri',
                'description' => 'Hanya dipakai bila metode "Virtual Account saja".',
                // Kode di sini adalah kode va_bank doit.id, BUKAN nama bank.
                // 'mandiri'/'bni'/'bri'/'bsi' adalah kode rail TRANSFER; dikirim
                // pada rail=va mereka ditolak sebagai method_unknown. BCA
                // sengaja tidak didaftarkan: VA BCA belum tersedia di platform,
                // jadi pilihan itu pasti gagal saat dipakai.
                'options'     => array(
                    'bmri' => 'Mandiri', 'bnia' => 'BNI', 'brin' => 'BRI (BRIVA)', 'bsyi' => 'BSI',
                    'cimb' => 'CIMB Niaga', 'permata' => 'Permata', 'danamon' => 'Danamon', 'maybank' => 'Maybank',
                ),
            ),
            'expires_minutes' => array(
                'title'       => 'Masa berlaku tagihan (menit)',
                'type'        => 'number',
                'default'     => 60,
                'description' => 'Setelah lewat, pesanan ditandai gagal dan pelanggan bisa membayar ulang dari akunnya. Minimal 1.',
                'custom_attributes' => array('min' => 1, 'step' => 1),
            ),
        );
    }

    /**
     * Kode va_bank yang sah untuk rail=va.
     *
     * Toko yang sempat menyimpan kode lama (nama bank, yang sebenarnya kode
     * rail transfer) tidak perlu membuka pengaturan lagi: nilainya
     * diterjemahkan di sini, sekali, saat dipakai. Tanpa ini, memperbaiki
     * daftar pilihannya saja tidak menyembuhkan toko yang sudah terlanjur
     * memilih "Mandiri" dan sejak itu selalu gagal membuat tagihan.
     */
    protected function va_bank()
    {
        $kode = (string) $this->get_option('va_bank', 'bmri');
        $lama = array('mandiri' => 'bmri', 'bni' => 'bnia', 'bri' => 'brin', 'bsi' => 'bsyi');
        return isset($lama[$kode]) ? $lama[$kode] : $kode;
    }

    protected function api_key()
    {
        return trim((string) $this->get_option($this->testmode ? 'api_key_test' : 'api_key_live'));
    }

    /** Kedua secret dicoba saat verifikasi: env yang salah di webhook tidak boleh membuat pesanan lunas tidak tercatat. */
    protected function secrets()
    {
        return array_filter(array(
            trim((string) $this->get_option('secret_test')),
            trim((string) $this->get_option('secret_live')),
        ));
    }

    public function is_available()
    {
        if (!parent::is_available()) {
            return false;
        }
        return '' !== $this->api_key() && 'IDR' === get_woocommerce_currency();
    }

    public function admin_options()
    {
        if ('IDR' !== get_woocommerce_currency()) {
            echo '<div class="notice notice-error inline"><p>doit.id hanya menerima Rupiah (IDR). Ubah mata uang toko di WooCommerce &rarr; Pengaturan &rarr; Umum.</p></div>';
        }
        parent::admin_options();
    }

    /**
     * Panggil API doit.id. Mengembalikan array JSON atau WP_Error dengan
     * pesan dari server (field error.message) supaya masalahnya terbaca
     * di layar, bukan sekadar "gagal".
     */
    protected function api($method, $path, $body = null, $idempotency = null)
    {
        $headers = array(
            'Authorization' => 'Bearer ' . $this->api_key(),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'User-Agent'    => 'doit-woocommerce/' . DOIT_WC_VERSION . ' WordPress/' . get_bloginfo('version'),
        );
        if ($idempotency) {
            $headers['Idempotency-Key'] = $idempotency;
        }
        $res = wp_remote_request(self::API_BASE . $path, array(
            'method'  => $method,
            'headers' => $headers,
            'body'    => null === $body ? null : wp_json_encode($body),
            'timeout' => 25,
        ));
        if (is_wp_error($res)) {
            return $res;
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $json = json_decode(wp_remote_retrieve_body($res), true);
        if ($code >= 300 || !is_array($json)) {
            $msg = isset($json['error']['message']) ? $json['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('doit_api', $msg, array('status' => $code, 'body' => $json));
        }
        return $json;
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return array('result' => 'failure');
        }
        if ('' === $this->api_key()) {
            wc_add_notice('Pembayaran doit.id belum dikonfigurasi (API key kosong).', 'error');
            return array('result' => 'failure');
        }

        // Tagihan sebelumnya yang masih berlaku dipakai lagi: pelanggan yang
        // kembali dari halaman bayar lalu menekan "bayar" lagi tidak boleh
        // membuat tagihan kedua untuk pesanan yang sama.
        $hosted  = (string) $order->get_meta('_doit_hosted_url');
        $expires = (string) $order->get_meta('_doit_expires_at');
        if ($hosted && $expires && strtotime($expires) > time() + 60 && !$order->is_paid()) {
            return array('result' => 'success', 'redirect' => $hosted);
        }

        $attempt = (int) $order->get_meta('_doit_attempt') + 1;
        $minutes = max(1, (int) $this->get_option('expires_minutes', 60));
        $rail    = (string) $this->get_option('rail', 'any');
        $body    = array(
            'amount'     => (int) round((float) $order->get_total()),
            'reference'  => (string) $order->get_order_number(),
            'return_url' => $this->get_return_url($order),
            'expires_in' => $minutes * 60,
            'customer'   => array(
                'name'  => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
                'phone' => (string) $order->get_billing_phone(),
            ),
            'metadata'   => array(
                'order_id' => $order->get_id(),
                'site'     => home_url('/'),
                'plugin'   => 'woocommerce/' . DOIT_WC_VERSION,
            ),
        );
        if ('qris' === $rail) {
            $body['rail'] = 'qris';
        } elseif ('va' === $rail) {
            $body['rail']    = 'va';
            $body['va_bank'] = $this->va_bank();
        }

        $res = $this->api('POST', '/v1/payments', $body, 'wc-' . $order->get_id() . '-' . $attempt);
        if (is_wp_error($res)) {
            wc_add_notice('Tagihan doit.id gagal dibuat: ' . esc_html($res->get_error_message()), 'error');
            $order->add_order_note('doit.id: tagihan gagal dibuat: ' . $res->get_error_message());
            return array('result' => 'failure');
        }

        $ids   = (array) $order->get_meta('_doit_payment_ids');
        $ids[] = $res['id'];
        $order->update_meta_data('_doit_attempt', $attempt);
        $order->update_meta_data('_doit_payment_id', $res['id']);
        $order->update_meta_data('_doit_payment_ids', array_values(array_unique($ids)));
        $order->update_meta_data('_doit_hosted_url', $res['hosted_url']);
        $order->update_meta_data('_doit_expires_at', isset($res['expires_at']) ? $res['expires_at'] : '');
        $order->update_status('pending', 'doit.id: tagihan ' . $res['id'] . ' dibuat, menunggu pembayaran. ' . $res['hosted_url']);
        $order->save();

        return array('result' => 'success', 'redirect' => $res['hosted_url']);
    }

    /** Halaman terima kasih: bila webhook belum tiba, tanya status langsung ke API. */
    public function thankyou_check($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order || $order->is_paid()) {
            return;
        }
        $pid = (string) $order->get_meta('_doit_payment_id');
        if ('' === $pid) {
            return;
        }
        $res = $this->api('GET', '/v1/payments/' . rawurlencode($pid));
        if (!is_wp_error($res) && isset($res['status']) && 'paid' === $res['status']) {
            $this->tandai_lunas($order, $res, 'pengecekan di halaman terima kasih');
        }
    }

    protected function tandai_lunas($order, $payment, $sumber)
    {
        if ($order->is_paid()) {
            return;
        }
        $rail = isset($payment['rail']) ? $payment['rail'] : '';
        $order->add_order_note('doit.id: pembayaran ' . $payment['id'] . ' LUNAS (' . $rail . '), lewat ' . $sumber . '.');
        $order->payment_complete($payment['id']);
    }

    protected function verify($raw, $header)
    {
        if ('' === $header) {
            return false;
        }
        parse_str(str_replace(',', '&', $header), $p);
        if (empty($p['t']) || empty($p['v1'])) {
            return false;
        }
        foreach ($this->secrets() as $secret) {
            $calc = hash_hmac('sha256', $p['t'] . '.' . $raw, $secret);
            if (hash_equals($calc, $p['v1'])) {
                return true;
            }
        }
        return false;
    }

    /** POST {toko}/?wc-api=doit dari doit.id. Selalu balas cepat; dedup per id event. */
    public function handle_webhook()
    {
        $raw    = file_get_contents('php://input');
        $header = isset($_SERVER['HTTP_PAYBRIDGE_SIGNATURE']) ? (string) $_SERVER['HTTP_PAYBRIDGE_SIGNATURE'] : '';
        if (!$this->verify($raw, $header)) {
            status_header(401);
            header('Content-Type: application/json');
            echo wp_json_encode(array('ok' => false, 'error' => 'signature tidak valid'));
            exit;
        }
        $ev = json_decode($raw, true);
        if (!is_array($ev) || empty($ev['type'])) {
            status_header(400);
            exit;
        }
        $jawab = function ($data) {
            status_header(200);
            header('Content-Type: application/json');
            echo wp_json_encode($data);
            exit;
        };
        if (!empty($ev['id'])) {
            $kunci = 'doit_evt_' . md5($ev['id']);
            if (get_transient($kunci)) {
                $jawab(array('ok' => true, 'duplikat' => true));
            }
            set_transient($kunci, 1, 7 * DAY_IN_SECONDS);
        }
        $data = isset($ev['data']) && is_array($ev['data']) ? $ev['data'] : array();
        if (!in_array($ev['type'], array('payment.paid', 'payment.expired'), true)) {
            $jawab(array('ok' => true, 'diabaikan' => $ev['type']));
        }
        $order_id = isset($data['metadata']['order_id']) ? (int) $data['metadata']['order_id'] : 0;
        $order    = $order_id ? wc_get_order($order_id) : false;
        $ids      = $order ? (array) $order->get_meta('_doit_payment_ids') : array();
        if (!$order || empty($data['id']) || !in_array($data['id'], $ids, true)) {
            // Bukan pesanan toko ini (atau tagihan dari sistem lain): 200 supaya
            // doit.id berhenti mengulang, tapi dicatat agar bisa ditelusuri.
            error_log('doit-woocommerce: event ' . $ev['type'] . ' untuk pembayaran ' . (isset($data['id']) ? $data['id'] : '?') . ' tidak cocok dengan pesanan mana pun');
            $jawab(array('ok' => true, 'pesanan' => 'tidak ditemukan'));
        }
        if ('payment.paid' === $ev['type']) {
            $this->tandai_lunas($order, $data, 'webhook');
        } elseif ('payment.expired' === $ev['type'] && $order->has_status('pending') && $data['id'] === (string) $order->get_meta('_doit_payment_id')) {
            $order->update_status('failed', 'doit.id: tagihan ' . $data['id'] . ' kedaluwarsa. Pelanggan bisa membayar ulang dari Akun Saya.');
        }
        $jawab(array('ok' => true));
    }
}
