# Tetapan integrasi doit.id. Dikumpulkan di satu berkas supaya perubahan
# katalog metode tidak perlu diubur di tengah logika transaksi.

# Satu host untuk sandbox maupun live: yang membedakan adalah API key
# (pb_test_... atau pb_live_...), bukan alamatnya.
API_URL = 'https://pay.doit.id'
TIMEOUT = 25

# doit.id hanya menagih rupiah. Mata uang lain ditolak di sisi provider, jadi
# lebih baik providernya tidak pernah muncul di checkout mata uang lain.
SUPPORTED_CURRENCIES = ('IDR',)

# Satu metode pembayaran Odoo untuk seluruh rel: pelanggan memilih QRIS, VA,
# atau transfer di halaman bayar doit.id, bukan di checkout Odoo. Memecahnya
# per bank di sini akan menduakan daftar yang sudah diatur merchant di portal.
PAYMENT_METHOD_CODE = 'doit'

# Kode va_bank untuk rail=va, PERSIS seperti di dokumentasi doit.id. Kode ini
# bukan singkatan bebas: 'mandiri'/'bni'/'bri'/'bsi' adalah kode rail
# TRANSFER, dan mengirimnya pada rail=va ditolak sebagai method_unknown.
# Hanya bank yang benar-benar tersedia yang didaftarkan, supaya tidak ada
# pilihan di layar yang pasti gagal saat dipakai.
VA_BANKS = [
    ('bmri', "Mandiri Virtual Account"),
    ('bnia', "BNI Virtual Account"),
    ('brin', "BRI Virtual Account (BRIVA)"),
    ('bsyi', "BSI Virtual Account"),
    ('cimb', "CIMB Niaga Virtual Account"),
    ('permata', "Permata Virtual Account"),
    ('maybank', "Maybank Virtual Account"),
    ('danamon', "Danamon Virtual Account"),
]

RAILS = [
    ('any', "Pelanggan memilih di halaman bayar (disarankan)"),
    ('qris', "QRIS saja"),
    ('va', "Virtual Account saja"),
]

# Status payment doit.id -> keadaan transaksi Odoo.
PAYMENT_STATUS_MAPPING = {
    'pending': ('pending',),
    'done': ('paid',),
    'cancel': ('expired',),
    'error': ('failed',),
}

# Event lain (invoice.created, payment.proof_uploaded, submerchant.updated)
# sengaja diabaikan dengan jawaban 200: mengulanginya tidak akan membuatnya
# jadi relevan untuk pesanan Odoo.
HANDLED_WEBHOOK_EVENTS = ('payment.paid', 'payment.expired')
