# Dokumentasi Planet Shoes Purwokerto

Dokumen ini adalah paket arahan produk dan teknis untuk tim pengembang serta AI Agents.

## Identitas
- Produk: website e-commerce Planet Shoes Purwokerto.
- Klien: Planet Shoes, cabang Purwokerto dan Purbalingga.
- Pelaksana: FlexBox Studio.
- Paket: Paket 2 — Paket Bisnis.
- Stack: Laravel 13, PHP 8.4, MySQL 8.4 LTS, Blade, Tailwind CSS, Alpine.js, Vite.
- Payment gateway: DOIT.id.

## Isi paket
| File | Tujuan |
|---|---|
| `PRD.md` | Kebutuhan produk dan batas ruang lingkup |
| `TeckStack.md` | Stack dan standar teknis |
| `User-Flow.md` | Alur pengunjung/pelanggan |
| `Admin-Flow.md` | Alur operasional admin |
| `System-Architecture.md` | Arsitektur aplikasi dan integrasi |
| `Databse.md` | Rancangan database |
| `Plan.md` | Roadmap dan kriteria selesai |

Nama `TeckStack.md` dan `Databse.md` dipertahankan sesuai permintaan.

## Prioritas sumber kebenaran
1. Persetujuan tertulis terbaru dari klien.
2. Proposal Paket 2 yang dipilih klien.
3. Keputusan proyek yang telah dikonfirmasi.
4. Dokumen dalam paket ini.
5. Interpretasi teknis agent.

Jika terjadi konflik, laporkan dan minta keputusan. Jangan memilih sendiri atau memperluas scope.

## Aturan wajib AI Agents
1. DILARANG mengubah, menghapus, memindahkan, mengganti nama, memformat ulang, atau menulis file apa pun di `.docs/` dan `.planet_shoes-planning/`.
2. DILARANG mengubah isi Markdown di kedua folder tersebut, termasuk melalui script, formatter, generator, atau otomatisasi.
3. Baca `.planet_shoes-planning/AGENT.MD` sebelum bekerja.
4. Jangan mengubah VPS, DNS, domain, konfigurasi produksi, atau kredensial tanpa instruksi eksplisit.
5. Jangan mengarang endpoint API, kredensial, koordinat cabang, tarif kurir, rekening, atau kebijakan bisnis.
6. Jangan memasukkan fitur Paket 3 ke Paket 2.
7. Jangan mengganti teknologi inti tanpa persetujuan.
8. Setiap perubahan harus diuji dan dilaporkan dengan daftar file yang berubah.
9. Jangan menyatakan fitur selesai jika belum diuji.
10. Jika kebutuhan belum diputuskan, tandai sebagai blocker.

## Hasil pemeriksaan repository
Snapshot branch `main` yang diperiksa menunjukkan repository masih berupa kerangka awal. File yang ditemukan:
- `.docs/.txt`
- `.planet_shoes-planning/AGENT.MD`
- `.planet_shoes-planning/LOGO_PLANET_SHOES_HITAM_KUNING.PNG`
- `LICENSE`

`AGENT.MD` menyatakan folder planning wajib dibaca untuk arahan AI Agents. Tidak ditemukan source code Laravel, migration, route, test, atau konfigurasi aplikasi pada snapshot tersebut. Lakukan audit ulang pada working tree sebelum coding.

## Keputusan inti Paket 2
- Satu stok global, bukan stok per cabang.
- Dua cabang tampil sebagai informasi toko; satu Admin Console.
- Satu origin pengiriman pusat.
- Checkout guest pada baseline Paket 2.
- DOIT.id untuk pembayaran otomatis QRIS dan Virtual Account sesuai kanal merchant yang aktif.
- Kebutuhan e-wallet dipenuhi melalui QRIS; jangan menganggap kanal e-wallet langsung aktif.
- Transfer bank manual tetap tersedia dengan upload bukti dan verifikasi admin.
- Resi dimasukkan admin; tracking otomatis tidak termasuk.
- Local Delivery radius 10 km per cabang belum boleh dianggap fitur Paket 2 tanpa persetujuan scope.

Dokumen ini adalah spesifikasi/rencana, bukan bukti bahwa fitur telah diimplementasikan.
