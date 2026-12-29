# Audit awal 26836b1

29 Desember 2026, sebelum perubahan. Laravel production di loopback dengan host planetshoes.id, SQLite dan SampleDataSeeder. Chrome, Lighthouse 13.9.1, HTTP port 8196. Profil kedua memakai viewport desktop 1350x940 dan throttling bawaan mobile. Satu navigasi per profil.

| Beranda | Performance | Accessibility | Best Practices | SEO |
| --- | --- | --- | --- | --- |
| Mobile | 52 | 100 | 74 | 100 |
| Desktop | 25 | 100 | 74 | 92 |

Desktop gagal robots-txt karena timeout. GET langsung berhasil dengan sitemap dan Allow untuk root. Server PHP satu proses juga melayani aset. Skor 66 belum terulang. TLS produksi gagal saat handshake. Sejak 6978c38 preview Vercel sengaja noindex. Host yang berbeda dari canonical juga diblokir oleh SeoManager. Laporan lama tidak membuktikan status deployment sekarang.

37 URL sitemap memberi 200, canonical sesuai, index, judul dan deskripsi unik. 908 kemunculan img HTML memiliki alt. Beranda punya dua H1 pada slide berbeda. Foto utama Blade dan kartu JS mengabaikan alt khusus meski galeri sudah mendukungnya. Upload otomatis hanya menggunakan nama. Data contoh tidak membuktikan ketersediaan media produksi.
