MODUL WHMCS — DoIT - PAYBRIDGE (doit.id)
=======================

Modul gateway resmi PayBridge untuk WHMCS. Bisa aktif BERDAMPINGAN dengan
gateway lain — mis. Duitku tetap melayani VA Mandiri, PayBridge melayani
VA bank lain / QRIS. Tidak ada migrasi paksa.

PEMASANGAN (±5 menit)
1. Salin isi folder modules/ ke root instalasi WHMCS
   (menjadi modules/gateways/paybridge.php dan
    modules/gateways/callback/paybridge.php).
2. Di portal PayBridge (https://pay.doit.id/portal/) → Developer:
   - buat aplikasi (atau pakai yang ada), salin API key,
   - lihat "signing secret" (whs_…),
   - set webhook URL aplikasi ke:
     https://DOMAIN-WHMCS-ANDA/modules/gateways/callback/paybridge.php
3. Di WHMCS: Configuration → Apps & Integrations / Payment Gateways →
   aktifkan "PayBridge" → isi API Key, Webhook Signing Secret, pilih Metode.
4. Uji dengan key pb_test_…: buat invoice, klik Bayar Sekarang →
   halaman bayar PayBridge terbuka → di portal klik "Simulasikan lunas" →
   invoice WHMCS otomatis PAID. Ganti ke pb_live_… bila sudah yakin.

CATATAN
- Metode = CENTANG sebanyak yang mau dilayani (checkbox per metode).
  Satu centang → tombol bayar langsung. Lebih dari satu → pelanggan memilih
  dulu di halaman invoice (payment baru dibuat SETELAH memilih — membuka
  invoice tidak memesan VA). Centang "Semua metode" → pemilihan terjadi di
  halaman bayar PayBridge. Tanpa centang → jatuh ke "Semua metode".
- Payment yang kedaluwarsa/gagal otomatis diganti baru saat pelanggan kembali
  (idempotency ber-suffix attempt) — VA/QR mati tidak diputar ulang.
- MATA UANG: invoice IDR lewat apa adanya. Invoice USD dikonversi ke IDR
  memakai kurs OSIP (addon OSIP Domain Pricing / IDCHPremiumDomain — khusus
  lingkungan IDCloudHost); tanpa addon itu, invoice non-IDR ditolak dengan
  pesan jelas. Callback mengkredit invoice dalam mata uang ASLINYA.
- Nominal invoice IDR dibulatkan ke rupiah utuh.
- Biaya layanan mengikuti pengaturan di portal → Metode Pembayaran
  (dibebankan ke merchant atau customer).
- Modul ini lolos sembilan butir Sertifikasi PayBridge apa adanya
  (verifikasi signature, tolak signature palsu, tahan webhook ganda).

Dokumentasi API lengkap: https://doit.id/docs/
