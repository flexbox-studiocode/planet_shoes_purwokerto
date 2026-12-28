import json
import logging
import pprint

from odoo import http
from odoo.http import request

from odoo.addons.payment_doit import const

_logger = logging.getLogger(__name__)


class DoitController(http.Controller):
    _return_url = '/payment/doit/return'
    _webhook_url = '/payment/doit/webhook'

    @http.route(
        _webhook_url, type='http', auth='public', methods=['POST'], csrf=False, save_session=False
    )
    def doit_webhook(self):
        """Terima pemberitahuan doit.id dan perbarui transaksinya.

        Selalu dijawab cepat dan, kecuali tanda tangannya salah, selalu dengan
        200. Jawaban selain 200 membuat doit.id mengulang kiriman, dan
        mengulang tidak akan menolong untuk hal yang memang bukan urusan Odoo
        ini (tagihan dari sistem lain pada akun doit.id yang sama).
        """
        raw = request.httprequest.get_data()
        tanda_tangan = request.httprequest.headers.get('Paybridge-Signature', '')
        provider = request.env['payment.provider'].sudo()._doit_provider_for_signature(
            raw, tanda_tangan
        )
        if not provider:
            # Satu-satunya jawaban bukan 200: kiriman yang tidak terbukti dari
            # doit.id tidak boleh menyentuh pesanan apa pun.
            _logger.warning("doit.id: webhook ditolak, tanda tangan tidak cocok.")
            return request.make_json_response(
                {'ok': False, 'error': "signature tidak valid"}, status=401
            )

        try:
            event = json.loads(raw.decode() or '{}')
        except ValueError:
            _logger.warning("doit.id: webhook bukan JSON yang sah.")
            return request.make_json_response({'ok': False, 'error': "bukan JSON"}, status=400)

        tipe = event.get('type')
        _logger.info("doit.id: webhook %s diterima:\n%s", tipe, pprint.pformat(event))
        if tipe not in const.HANDLED_WEBHOOK_EVENTS:
            return request.make_json_response({'ok': True, 'diabaikan': tipe})

        tx = request.env['payment.transaction'].sudo()._doit_proses(event)
        if not tx:
            isi = event.get('data') or {}
            _logger.info(
                "doit.id: pembayaran %s tidak cocok dengan transaksi Odoo mana pun, diabaikan.",
                isi.get('id'),
            )
            return request.make_json_response({'ok': True, 'transaksi': "tidak ditemukan"})
        return request.make_json_response({'ok': True})

    @http.route(_return_url, type='http', auth='public', methods=['GET'], csrf=False)
    def doit_return(self, reference=None, **kwargs):
        """Pelanggan kembali dari halaman bayar doit.id.

        Status ditanyakan sekali ke API sebelum melempar ke /payment/status.
        Tanpa ini, pelanggan yang kembali lebih cepat daripada webhook akan
        melihat pesanannya seolah belum dibayar.
        """
        tx = request.env['payment.transaction'].sudo().search(
            [('reference', '=', reference or ''), ('provider_code', '=', 'doit')], limit=1
        )
        if tx and tx.state in ('draft', 'pending') and tx.provider_reference:
            try:
                data = tx.provider_id._doit_make_request(
                    f"/v1/payments/{tx.provider_reference}", method='GET'
                )
                request.env['payment.transaction'].sudo()._doit_proses(data)
            except Exception:  # noqa: BLE001
                # Kegagalan pengecekan ini tidak boleh menahan pelanggan di
                # halaman kosong; webhook tetap akan menyusul.
                _logger.exception(
                    "doit.id: gagal memeriksa status %s saat pelanggan kembali.", reference
                )
        return request.redirect('/payment/status')
