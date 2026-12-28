import logging
from urllib.parse import urlencode

from odoo import _, api, models
from odoo.exceptions import ValidationError

from odoo.addons.payment_doit import const

_logger = logging.getLogger(__name__)

# KOMPATIBILITAS VERSI ODOO
#
# Kerangka payment Odoo berganti nama method tiga kali di rentang yang masih
# dipakai orang, dan modul ini menargetkan 17 sampai 20 dalam satu berkas zip
# supaya merchant tidak perlu tahu nomor versinya saat mengunduh:
#
#   Odoo 17 dan 18 : _handle_notification_data -> _get_tx_from_notification_data
#                    + _process_notification_data
#   Odoo 19        : _process(provider_code, data) -> _search_by_reference
#                    + _extract_reference + _extract_amount_data + _apply_updates
#   Odoo 20        : _record(data) menitipkan ke cron, lalu _process(data)
#                    memanggil _apply_updates + _validate_amount
#
# Seluruh logika nyata ada di method _doit_*; method bernama Odoo di bawah
# hanya pintu masuk yang meneruskan ke sana. Pembedanya memakai hasattr pada
# nama yang hanya ada di satu generasi (_record baru ada di 20, _apply_updates
# baru ada di 19), bukan membaca nomor versi, supaya tetap benar pada rilis
# saas yang penomorannya tidak bulat.


class PaymentTransaction(models.Model):
    _inherit = 'payment.transaction'

    # === PEMBUATAN TAGIHAN === #

    def _get_specific_rendering_values(self, processing_values):
        res = super()._get_specific_rendering_values(processing_values)
        if self.provider_code != 'doit':
            return res

        payload = self._doit_siapkan_payload()
        # Idempotency-Key = reference transaksi Odoo. Pelanggan yang menekan
        # "bayar" dua kali, atau memuat ulang halaman pengalihan, memakai
        # tagihan yang sama, bukan menerbitkan tagihan kedua untuk satu pesanan.
        data = self.provider_id._doit_make_request(
            '/v1/payments', payload, idempotency_key=self.reference
        )
        if not data.get('hosted_url'):
            raise ValidationError(_("doit.id: jawaban tanpa hosted_url, tagihan tidak bisa dibuka."))
        self.provider_reference = data.get('id')
        return {'api_url': data['hosted_url']}

    def _doit_siapkan_payload(self):
        self.ensure_one()
        provider = self.provider_id
        base_url = provider.get_base_url().rstrip('/')
        # Pelanggan kembali lewat tombol di halaman bayar. Rute ini menanyakan
        # status sebenarnya ke API sebelum melempar ke /payment/status, supaya
        # pesanan tidak tampak menggantung hanya karena webhook belum tiba.
        kembali = f"{base_url}/payment/doit/return?{urlencode({'reference': self.reference})}"

        pembeli = {}
        if self.partner_name:
            pembeli['name'] = self.partner_name
        if self.partner_email:
            pembeli['email'] = self.partner_email
        if self.partner_phone:
            pembeli['phone'] = self.partner_phone

        payload = {
            # doit.id menagih rupiah bulat; provider ini memang hanya muncul
            # untuk IDR (lihat _get_supported_currencies).
            'amount': int(round(self.amount)),
            'reference': self.reference,
            'return_url': kembali,
            'expires_in': max(1, provider.doit_expires_minutes) * 60,
            'rail': provider.doit_rail or 'any',
            'metadata': {
                'odoo_reference': self.reference,
                'odoo_transaction_id': self.id,
                'sumber': 'odoo/1.0.0',
            },
        }
        if pembeli:
            payload['customer'] = pembeli
        if payload['rail'] == 'va':
            payload['va_bank'] = provider.doit_va_bank
        return payload

    # === PENCARIAN DAN PENERAPAN (logika nyata) === #

    @api.model
    def _doit_isi(self, payment_data):
        """Objek payment di dalam payload.

        Webhook membungkusnya ({type, data: {...}}), sedangkan jawaban
        GET /v1/payments/<id> memberi objeknya langsung. Satu fungsi ini
        membuat sisa kode tidak perlu peduli yang mana.
        """
        isi = (payment_data or {}).get('data')
        return isi if isinstance(isi, dict) else (payment_data or {})

    @api.model
    def _doit_cari(self, payment_data):
        """Transaksi Odoo yang cocok dengan payload doit.id.

        Dicocokkan lewat `reference`, yang memang diisi reference transaksi
        Odoo saat tagihan dibuat. Dikembalikan recordset kosong bila tidak
        ketemu: tagihan dari sistem lain pada akun doit.id yang sama bukan
        galat, dan tidak boleh membuat webhook diulang selamanya.
        """
        isi = self._doit_isi(payment_data)
        reference = isi.get('reference') or (isi.get('metadata') or {}).get('odoo_reference')
        if not reference:
            return self.browse()
        return self.sudo().search(
            [('reference', '=', reference), ('provider_code', '=', 'doit')], limit=1
        )

    def _doit_terapkan(self, payment_data):
        """Pindahkan keadaan transaksi mengikuti status tagihan doit.id."""
        self.ensure_one()
        isi = self._doit_isi(payment_data)
        status = isi.get('status')
        if isi.get('id'):
            self.provider_reference = isi['id']

        if status in const.PAYMENT_STATUS_MAPPING['pending']:
            self._set_pending()
        elif status in const.PAYMENT_STATUS_MAPPING['done']:
            if not self._doit_nominal_cocok(isi):
                return
            catatan = _("doit.id: pembayaran %s lunas.", isi.get('id') or '')
            if (isi.get('flags') or {}).get('bayar_telat'):
                # Transfer yang masuk setelah tagihan kedaluwarsa tetap sah;
                # yang salah justru kalau pesanannya dibiarkan batal.
                catatan = _("doit.id: pembayaran %s lunas setelah masa berlaku habis.",
                            isi.get('id') or '')
            # cancel dan error ikut diizinkan sebagai keadaan asal: webhook
            # payment.paid memang bisa datang SETELAH payment.expired.
            self._set_done(state_message=catatan, extra_allowed_states=('cancel', 'error'))
        elif status in const.PAYMENT_STATUS_MAPPING['cancel']:
            self._set_canceled(state_message=_(
                "doit.id: tagihan %s kedaluwarsa. Pelanggan bisa memesan ulang.",
                isi.get('id') or '',
            ))
        elif status in const.PAYMENT_STATUS_MAPPING['error']:
            self._set_error(_("doit.id: pembayaran %s gagal.", isi.get('id') or ''))
        else:
            _logger.warning(
                "doit.id: status '%s' tidak dikenal untuk transaksi %s", status, self.reference
            )

    def _doit_nominal_cocok(self, isi):
        """Periksa nominal sendiri pada Odoo yang belum punya _validate_amount.

        Odoo 19 ke atas memeriksanya lewat _extract_amount_data. Odoo 17 dan 18
        tidak, jadi tanpa ini payload yang nominalnya tidak sesuai bisa membuat
        pesanan lunas.
        """
        # Pendeteksinya HARUS method yang hanya dimiliki kerangka Odoo.
        # _extract_amount_data tidak bisa dipakai karena modul ini sendiri
        # mendefinisikannya, jadi akan selalu ada di versi mana pun.
        if hasattr(self, '_validate_amount'):
            return True
        # `amount` adalah nominal yang diminta Odoo; `total_amount` bisa lebih
        # besar bila biaya layanan dibebankan ke pembeli, jadi bukan itu
        # pembandingnya.
        dibayar = isi.get('amount')
        if dibayar is None:
            return True
        if int(round(float(dibayar))) != int(round(self.amount)):
            self._set_error(_(
                "doit.id: nominal pembayaran (%(bayar)s) tidak sama dengan nominal "
                "transaksi (%(minta)s).",
                bayar=dibayar, minta=int(round(self.amount)),
            ))
            return False
        return True

    @api.model
    def _doit_proses(self, payment_data):
        """Satu pintu untuk controller: cari transaksinya, lalu proses.

        Pemanggilannya berbeda per generasi Odoo, lihat catatan di atas berkas.
        """
        tx = self._doit_cari(payment_data)
        if not tx:
            return self.browse()
        # Nama yang diperiksa sengaja hanya milik kerangka Odoo: _apply_updates
        # dan _extract_reference didefinisikan juga oleh modul ini, jadi
        # keduanya tidak bisa dipakai sebagai penanda versi.
        if hasattr(tx, '_record'):                      # Odoo 20 ke atas
            tx._record(payment_data)
        elif hasattr(tx, '_search_by_reference'):       # Odoo 19
            tx._process('doit', payment_data)
        else:                                           # Odoo 17 dan 18
            tx._handle_notification_data('doit', payment_data)
        return tx

    # === PINTU MASUK ODOO 19 DAN 20 === #

    @api.model
    def _extract_reference(self, provider_code, payment_data):
        if provider_code != 'doit':
            induk = getattr(super(), '_extract_reference', None)
            return induk(provider_code, payment_data) if induk else ''
        isi = self._doit_isi(payment_data)
        return isi.get('reference') or (isi.get('metadata') or {}).get('odoo_reference') or ''

    def _extract_amount_data(self, payment_data):
        if self.provider_code != 'doit':
            induk = getattr(super(), '_extract_amount_data', None)
            return induk(payment_data) if induk else None
        isi = self._doit_isi(payment_data)
        if isi.get('amount') is None:
            return None
        return {
            'amount': float(isi['amount']),
            'currency_code': 'IDR',
            # Rupiah tidak punya sen di doit.id. Tanpa ini, pembandingan
            # nominal bisa gagal hanya karena pembulatan mata uang Odoo.
            'precision_digits': 0,
        }

    def _apply_updates(self, payment_data):
        if self.provider_code != 'doit':
            induk = getattr(super(), '_apply_updates', None)
            return induk(payment_data) if induk else None
        return self._doit_terapkan(payment_data)

    # === PINTU MASUK ODOO 17 DAN 18 === #

    def _get_tx_from_notification_data(self, provider_code, notification_data):
        if provider_code != 'doit':
            induk = getattr(super(), '_get_tx_from_notification_data', None)
            return induk(provider_code, notification_data) if induk else self
        tx = self._doit_cari(notification_data)
        if not tx:
            raise ValidationError(_("doit.id: tidak ada transaksi yang cocok dengan pembayaran ini."))
        return tx

    def _process_notification_data(self, notification_data):
        if self.provider_code != 'doit':
            induk = getattr(super(), '_process_notification_data', None)
            return induk(notification_data) if induk else None
        return self._doit_terapkan(notification_data)
