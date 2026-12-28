import base64
import logging
import os

_logger = logging.getLogger(__name__)

XMLID_METODE = 'payment_doit.payment_method_doit'


def post_init_hook(env):
    _pasang_metode(env)
    _tautkan_modul(env)
    try:
        from odoo.addons.payment import setup_provider
    except ImportError:  # pragma: no cover
        return
    setup_provider(env, 'doit')


def uninstall_hook(env):
    try:
        from odoo.addons.payment import reset_payment_provider
    except ImportError:  # pragma: no cover
        return
    reset_payment_provider(env, 'doit')


def _pasang_metode(env):
    """Buat record payment.method lewat Python, bukan XML.

    Alasannya satu: nama fieldnya berbeda antar versi. Odoo 17 sampai 19
    memakai provider_ids (many2many), Odoo 20 memakai provider_id (many2one).
    Berkas data XML tidak bisa bercabang, sedangkan kode bisa, jadi di sinilah
    tempatnya kalau modul ini mau tetap satu zip untuk semua versi.
    """
    if env.ref(XMLID_METODE, raise_if_not_found=False):
        return
    provider = env.ref('payment_doit.payment_provider_doit', raise_if_not_found=False)
    if not provider:
        _logger.warning("doit.id: provider belum ada, metode pembayaran dilewati.")
        return

    Metode = env['payment.method']
    vals = {'name': "QRIS / Virtual Account / Transfer", 'code': 'doit', 'sequence': 90}
    if 'provider_id' in Metode._fields:          # Odoo 20 ke atas
        vals['provider_id'] = provider.id
    else:                                        # Odoo 17 sampai 19
        vals['provider_ids'] = [(6, 0, [provider.id])]
    if 'active' in Metode._fields:
        vals['active'] = True
    if 'support_tokenization' in Metode._fields:
        # Tidak ada penyimpanan instrumen: setiap pembayaran menerbitkan
        # tagihan baru di halaman bayar doit.id.
        vals['support_tokenization'] = False
    gambar = _ikon()
    if gambar and 'image' in Metode._fields:
        vals['image'] = gambar
    indonesia = env.ref('base.id', raise_if_not_found=False)
    if indonesia and 'supported_country_ids' in Metode._fields:
        vals['supported_country_ids'] = [(6, 0, [indonesia.id])]
    rupiah = env.ref('base.IDR', raise_if_not_found=False)
    if rupiah and 'supported_currency_ids' in Metode._fields:
        vals['supported_currency_ids'] = [(6, 0, [rupiah.id])]

    metode = Metode.create(vals)
    modul, _titik, nama = XMLID_METODE.partition('.')
    env['ir.model.data'].create({
        'module': modul,
        'name': nama,
        'model': 'payment.method',
        'res_id': metode.id,
        'noupdate': True,
    })


def _tautkan_modul(env):
    """Hubungkan provider ke record modulnya, supaya tombol di layar Odoo
    (Install / Upgrade) menunjuk ke modul yang benar."""
    provider = env.ref('payment_doit.payment_provider_doit', raise_if_not_found=False)
    modul = env.ref('base.module_payment_doit', raise_if_not_found=False)
    if provider and modul and 'module_id' in provider._fields and not provider.module_id:
        provider.module_id = modul.id


def _ikon():
    berkas = os.path.join(os.path.dirname(__file__), 'static', 'description', 'icon.png')
    try:
        with open(berkas, 'rb') as f:
            return base64.b64encode(f.read())
    except OSError:
        _logger.warning("doit.id: icon.png tidak terbaca.")
        return None
