# Panduan Admin — Chatbot AI Planet Shoes

Branch: `feature/customer-account-brevo-ai-chatbot`
Untuk staf yang mengelola chatbot dari panel admin. Tanpa perlu pengetahuan teknis.

## 1. Mengaktifkan Chatbot

1. Login ke panel admin (`/admin`).
2. Buka **Pengaturan → Chatbot AI** (butuh hak akses `manage-settings`).
3. Pilih salah satu provider: **OpenAI**, **Gemini**, **Claude**, atau **DeepSeek**.
4. Tempel **Kunci API** dari provider yang dipakai, klik **Simpan**.
5. Centang **Aktifkan provider ini**, klik **Simpan**.
6. Klik **Uji koneksi** untuk memastikan kunci valid.

Bila lebih dari satu provider punya kunci tersimpan, chatbot otomatis **pindah ke provider lain** kalau provider utama sedang bermasalah. Jadi boleh isi kunci untuk beberapa provider sekaligus.

## 2. Keamanan Kunci API

- Kunci API **dienkripsi di server** dan **tidak pernah ditampilkan kembali** setelah disimpan.
- Halaman admin hanya menampilkan status: `Kunci tersimpan` atau `Tanpa kunci`.
- Kunci tidak pernah dikirim ke browser pengunjung web.
- Tombol **Hapus kunci** menghapus kunci provider tersebut dan mematikan providernya. Pesanan, data pelanggan, dan riwayat chat **tidak terpengaruh**.

## 3. Mematikan Chatbot

Hilangkan centang **Aktifkan provider ini** lalu Simpan. Widget chat di halaman depan langsung menghilang untuk semua pengunjung (tanpa deploy ulang).

## 4. Apa yang Dijawab Chatbot

Chatbot **hanya menjawab dari data Planet Shoes sendiri**:

- **Produk**: nama, harga, deskripsi, varian (ukuran/warna).
- **Stok**: jumlah tersedia per ukuran/warna, dari data inventori gudang.
- **Kategori & brand** yang aktif.
- **Info cabang**: alamat, telepon, jam buka.
- **Info pengiriman & pembayaran** aktif.
- **Status pesanan** — hanya untuk pelanggan yang sedang login dan **hanya pesanannya sendiri**. Pelanggan tamu tidak bisa bertanya status pesanan.

Chatbot **tidak akan** mengarang nama produk, harga, atau stok. Jika data tidak ada, jawab:

- Produk tidak ada: *"Saya belum menemukan produk tersebut di katalog Planet Shoes."*
- Pertanyaan di luar topik toko: *"Maaf, saya hanya dapat membantu mengenai produk, layanan, dan informasi Planet Shoes."*
- Gangguan teknis: *"Saat ini informasi tersebut belum tersedia dalam sistem Planet Shoes. Silakan hubungi customer service."*

## 5. Riwayat Percakapan

- Setiap pesan pengunjung dan jawaban bot disimpan di tabel `chatbot_conversations` / `chatbot_messages` (berguna untuk audit dan analisa pertanyaan yang sering muncul).
- Chatbot mengirim maksimal 20 pesan terakhir sebagai konteks percakapan.
- Pengunjung dibatasi 20 pesan per menit per orang.

## 6. Pertanyaan yang Sering Muncul

**T: Apakah bisa ganti provider tanpa kehilangan riwayat chat?**
Ya. Riwayat percakapan disimpan di database sendiri, tidak tergantung provider.

**T: Apakah chatbot bisa membalas di luar Bahasa Indonesia?**
System prompt menginstruksikan jawaban dalam Bahasa Indonesia. Jawaban di luar itu kemungkinan kecil, dan tetap terbatas pada data Planet Shoes.

**T: Apakah admin bisa menghapus percakapan?**
Saat ini belum ada tombol di panel; hubungi developer bila perlu pembersihan data percakapan.

**T: Apakah butuh deploy ulang setelah ganti kunci?**
Tidak. Semua langsung aktif begitu disimpan.
