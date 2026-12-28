import hashlib
import hmac
import json
import logging
import time

import requests

from odoo import _, api, fields, models
from odoo.exceptions import ValidationError, UserError

from odoo.addons.payment_doit import const

_logger = logging.getLogger(__name__)


class PaymentProvider(models.Model):
    _inherit = 'payment.provider'

    code = fields.Selection(
        selection_add=[('doit', "doit.id")], ondelete={'doit': 'set default'}
    )
    doit_api_key = fields.Char(
        string="API key",
        help="Diawali pb_test_ untuk sandbox, pb_live_ untuk produksi. "
             "Ambil di portal doit.id, menu Developer.",
        required_if_provider='doit',
        groups='base.group_system',
    )
    doit_webhook_secret = fields.Char(
        string="Signing secret",
        help="Signing secret aplikasi yang sama, dipakai memeriksa keaslian webhook.",
        required_if_provider='doit',
        groups='base.group_system',
    )
    doit_rail = fields.Selection(
        selection=const.RAILS,
        string="Metode pembayaran",
        default='any',
        required_if_provider='doit',
        help="Biarkan pelanggan memilih, kecuali toko ini memang hanya "
             "menerima satu metode. Daftar yang muncul mengikuti metode yang "
             "Anda aktifkan di portal doit.id.",
    )
    doit_va_bank = fields.Selection(
        selection=const.VA_BANKS,
        string="Bank Virtual Account",
        default='bmri',
        help="Hanya dipakai bila metode di atas Virtual Account saja.",
    )
    doit_webhook_url = fields.Char(
        string="Webhook URL",
        compute='_compute_doit_webhook_url',
        help="Alamat ini yang harus diisi di portal doit.id, menu Developer, "
             "pada aplikasi yang API key-nya dipakai di sini.",
    )
    doit_expires_minutes = fields.Integer(
        string="Masa berlaku tagihan (menit)",
        default=60,
        help="Setelah lewat, tagihan kedaluwarsa dan pelanggan membayar ulang "
             "dari pesanannya. Minimal 1 menit.",
    )

    # === HITUNGAN === #

    def _compute_doit_webhook_url(self):
        """Alamat webhook toko ini, siap disalin ke portal doit.id.

        Ditampilkan karena salah menyalin alamat webhook adalah penyebab
        paling sering pesanan tidak pernah berpindah ke Lunas, dan merchant
        tidak punya cara menebaknya sendiri.
        """
        for provider in self:
            if provider.code != 'doit':
                provider.doit_webhook_url = False
                continue
            provider.doit_webhook_url = (
                f"{provider.get_base_url().rstrip('/')}/payment/doit/webhook"
            )

    # === BATASAN === #

    @api.constrains('doit_api_key', 'state')
    def _check_doit_api_key_matches_state(self):
        """Tolak kunci sandbox di provider live, dan sebaliknya.

        Dua-duanya pernah jadi sumber kebingungan yang mahal: kunci test di
        toko live berarti pesanan ditandai lunas tanpa uang masuk, kunci live
        di mode test berarti pelanggan uji coba benar-benar ditagih.
        """
        for provider in self.filtered(lambda p: p.code == 'doit' and p.state != 'disabled'):
            kunci = (provider.doit_api_key or '').strip()
            if not kunci:
                continue
            if provider.state == 'test' and kunci.startswith('pb_live_'):
                raise ValidationError(_(
                    "Mode Test memakai API key live (pb_live_). Isi API key test "
                    "(pb_test_) atau ubah status provider ke Enabled."
                ))
            if provider.state == 'enabled' and kunci.startswith('pb_test_'):
                raise ValidationError(_(
                    "Provider berstatus Enabled tetapi API key-nya key test (pb_test_). "
                    "Pembayaran akan ditandai lunas tanpa uang sungguhan. Isi API key "
                    "live (pb_live_) atau ubah status provider ke Test."
                ))

    @api.constrains('doit_expires_minutes')
    def _check_doit_expires_minutes(self):
        for provider in self.filtered(lambda p: p.code == 'doit'):
            if provider.doit_expires_minutes < 1:
                raise ValidationError(_("Masa berlaku tagihan minimal 1 menit."))

    # === KAIT GENERIK PAYMENT === #

    def _get_supported_currencies(self):
        supported_currencies = super()._get_supported_currencies()
        if self.code == 'doit':
            supported_currencies = supported_currencies.filtered(
                lambda c: c.name in const.SUPPORTED_CURRENCIES
            )
        return supported_currencies

    def _get_default_payment_method_codes(self):
        default_codes = super()._get_default_payment_method_codes()
        if self.code != 'doit':
            return default_codes
        return {const.PAYMENT_METHOD_CODE}

    # === PERMINTAAN KE API === #

    def _doit_make_request(self, endpoint, payload=None, method='POST', idempotency_key=None):
        """Panggil API doit.id dan kembalikan body JSON-nya.

        Pesan galat dari server diteruskan apa adanya ke layar: "tagihan gagal
        dibuat" tanpa alasan memaksa merchant menebak, padahal server sudah
        menyebutkan sebabnya (metode dimatikan, rel belum live, nominal di
        luar batas).
        """
        self.ensure_one()
        url = f"{const.API_URL}{endpoint}"
        headers = {
            'Authorization': f"Bearer {self.sudo().doit_api_key or ''}",
            'Accept': 'application/json',
            'User-Agent': 'doit-odoo/1.0',
        }
        if idempotency_key:
            headers['Idempotency-Key'] = idempotency_key
        try:
            if method == 'GET':
                response = requests.get(url, headers=headers, timeout=const.TIMEOUT)
            else:
                headers['Content-Type'] = 'application/json'
                response = requests.post(
                    url, data=json.dumps(payload or {}), headers=headers, timeout=const.TIMEOUT
                )
        except requests.exceptions.RequestException:
            _logger.exception("doit.id tidak terjangkau saat memanggil %s", endpoint)
            raise ValidationError(_("doit.id: server pembayaran tidak terjangkau. Coba lagi."))
        try:
            data = response.json()
        except ValueError:
            data = {}
        if not response.ok:
            pesan = (data.get('error') or {}).get('message') or f"HTTP {response.status_code}"
            _logger.warning("doit.id menolak %s: %s", endpoint, pesan)
            raise ValidationError(_("doit.id: %s", pesan))
        return data

    def action_doit_periksa_koneksi(self):
        """Tombol di form provider: buktikan API key-nya dipakai, tanpa menagih.

        /v1/methods hanya membaca, jadi aman ditekan berkali-kali, dan
        jawabannya sekaligus memperlihatkan metode apa yang akan dilihat
        pelanggan. Tanpa tombol ini, salah ketik API key baru ketahuan saat
        pelanggan pertama gagal checkout.
        """
        self.ensure_one()
        if self.code != 'doit':
            return False
        data = self._doit_make_request('/v1/methods', method='GET')
        metode = data.get('data') or data.get('methods') or []
        nama = [m.get('label') or m.get('method') for m in metode if isinstance(m, dict)]
        if not nama:
            raise UserError(_(
                "API key diterima, tetapi tidak ada metode pembayaran yang aktif "
                "untuk aplikasi ini. Aktifkan metodenya di portal doit.id, menu "
                "Metode Pembayaran."
            ))
        raise UserError(_(
            "Koneksi doit.id berhasil. Metode aktif untuk aplikasi ini:\n%s",
            "\n".join(f"- {n}" for n in nama),
        ))

    # === WEBHOOK === #

    def _doit_verify_signature(self, raw_body, header):
        """Cocokkan header paybridge-signature: t=<unix>,v1=<hmac sha256>.

        Yang ditandatangani adalah "<t>.<body mentah>", jadi body harus dipakai
        persis seperti diterima, bukan hasil json.dumps ulang.
        """
        self.ensure_one()
        rahasia = (self.sudo().doit_webhook_secret or '').strip()
        if not rahasia or not header:
            return False
        bagian = {}
        for potong in str(header).replace(',', '&').split('&'):
            if '=' in potong:
                k, _sep, v = potong.partition('=')
                bagian[k.strip()] = v.strip()
        t, v1 = bagian.get('t'), bagian.get('v1')
        if not t or not v1:
            return False
        if isinstance(raw_body, str):
            raw_body = raw_body.encode()
        diharapkan = hmac.new(
            rahasia.encode(), f"{t}.".encode() + raw_body, hashlib.sha256
        ).hexdigest()
        return hmac.compare_digest(diharapkan, v1)

    @api.model
    def _doit_provider_for_signature(self, raw_body, header):
        """Provider mana yang menandatangani webhook ini.

        Satu basis data Odoo bisa punya provider doit.id test DAN live
        sekaligus. Mencari pemilik tanda tangannya lebih aman daripada
        menebak dari transaksinya, karena tanda tangan harus diperiksa
        SEBELUM payload dipercaya sejauh untuk dicari transaksinya.
        """
        kandidat = self.sudo().search([('code', '=', 'doit'), ('state', '!=', 'disabled')])
        for provider in kandidat:
            if provider._doit_verify_signature(raw_body, header):
                return provider
        return self.browse()
