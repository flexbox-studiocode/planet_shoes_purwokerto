# Laporan UI/UX — Chatbot Pop-up, Pengaturan AI Admin, Registrasi & Verifikasi OTP

**Branch:** `feature/chatbot-popup-ui-ux-refinement`
**Base:** `main` @ `5133df3` (Merge PR #58 — `feat/ai-popup-and-ui-polish`)
**Status:** selesai di lokal; **belum di-merge, belum di-deploy**
**Tanggal:** 2026-12-26

---

## Ringkasan

Pekerjaan ini memoles tiga permukaan UI tanpa menambah sistem chatbot baru. Seluruh
backend chatbot yang ada (provider, tools, `ChatbotService`, `ChatbotSetting`,
enkripsi kunci, endpoint, otorisasi) dipakai ulang apa adanya.

1. **Storefront** — pop-up chatbot global di kanan-bawah dengan sapaan admin,
   quick prompt resmi, kartu rekomendasi produk, dan fallback WhatsApp.
2. **Admin** — pengaturan provider AI dengan field generasi lanjutan, daftar model
   dinamis dari endpoint resmi provider, tombol "Simpan dan Aktifkan", dan pratinjau
   widget.
3. **Auth** — halaman registrasi (dua kolom, checklist kata sandi, toggle, error
   inline, tombol loading anti-double-submit) dan verifikasi email dengan enam kotak
   OTP.

Semua salinan UI berbahasa Indonesia.

---

## 1. Storefront — Pop-up Chatbot Global

### Yang berubah

| Area | Perubahan |
|------|-----------|
| `resources/views/partials/chatbot.blade.php` | Label tombol "Butuh bantuan?", sapaan, pesan pembuka baru dari konfigurasi admin, quick prompt dari `defaultQuickPrompts()`, status "Tersedia · Data resmi toko" (tidak lagi mengklaim online 24 jam). |
| `resources/css/ai-chatbot.css` | Posisi `fixed` kanan-bawah 24px desktop (dengan `env(safe-area-inset-bottom)`), panel `min(400px, …)` × `min(600px, …)`; mobile ≤760px: offset 16px, panel `min(620px, …)` nyaris layar penuh. Gaya kartu produk. |
| `resources/js/chatbot.js` | Kirim AJAX dengan `X-CSRF-TOKEN`, guard `busy` (anti kirim ganda), Enter untuk kirim, render kartu produk, tutup dengan Escape, riwayat hanya di `sessionStorage` — tidak ada data sensitif di `localStorage`. |
| `resources/js/ai-chat.js` | Halaman `/asisten-ai` juga merender kartu produk agar konsisten. |
| `app/Models/ChatbotSetting.php` | `defaultQuickPrompts()` = 6 prompt spesifikasi: Cari produk, Cek stok, Rekomendasi sepatu, Informasi ukuran, Pengiriman, Status pesanan. |

### Perilaku

- Pop-up **tidak** menampilkan form perkenalan (nama/email/telepon). Pesan pembuka
  diambil dari konfigurasi admin (`welcome_message`).
- Tidak ada permintaan AI otomatis saat halaman dimuat; widget diinisialisasi lazy
  (`import('./chatbot.js')` di `storefront.js`).
- Saat layanan AI nonaktif, pengguna diarahkan ke **WhatsApp** (`wa.me/628981103354`)
  — bukan status online palsu.
- Jawaban bot tetap di-grounding oleh `ChatbotToolService`; kartu produk dibangun dari
  referensi id hasil tool (nama, brand, harga, gambar, status stok, tautan `/produk/{slug}`).

---

## 2. Admin — Pengaturan Provider AI

### Backend (dipakai ulang, diperluas)

| Berkas | Perubahan |
|--------|-----------|
| `ChatbotProviderInterface` + 5 provider (`OpenAi`, `Gemini`, `Claude`, `DeepSeek`, `OpenAiCompatible`) | `listModels()` memanggil endpoint `/models` resmi tiap provider; `complete(..., array $config = [])` menerima temperature, max_tokens, timeout. |
| `ChatbotService` | `providerChain()` membawa `config`; `runLoop()` meneruskannya; `fallbackMessage()` memakai pesan admin; `reply()` mengembalikan `products` dari hasil tool. |
| `ChatbotSettingsController` | `update()` menyimpan temperature, max_tokens, timeout_seconds, fallback_message; `testConnection()` mengembalikan JSON `{ok, message, checked_at}` untuk permintaan JSON; endpoint baru `models()` (validasi SSRF endpoint, memakai kunci terenkripsi di server); endpoint baru `simpanAktifkan()` (verifikasi koneksi dulu, baru aktifkan, cache dibersihkan). |
| `database/migrations/2026_12_26_000001_add_advanced_chatbot_generation_settings.php` | Kolom `temperature`, `max_tokens`, `timeout_seconds`, `fallback_message`. |
| `routes/admin.php` | `admin.ai.settings.models`, `admin.ai.settings.simpan_aktifkan`. |

### Blade (`resources/views/admin/ai/settings.blade.php`)

- Kartu per provider tetap (multi-provider + failover otomatis).
- Field generasi baru (Temperature, Max Tokens, Timeout detik, Pesan fallback) masuk ke
  accordion `<details class="admin-ai-config-panel">` yang sudah ada.
- Tombol global **"Simpan dan Aktifkan"** setelah daftar provider: memvalidasi koneksi
  provider sebelum mengaktifkan, dengan konfirmasi modal.
- Panel **pratinjau pop-up** kecil menampilkan nama asisten, status, pesan pembuka,
  quick prompt, dan label tombol.
- Kunci API selalu `type="password"`, tidak pernah ditampilkan ulang
  (placeholder "•••••••• (sudah tersimpan di server)").
- Daftar model: `<datalist>` statis berisi nama model nyata (fallback), bisa diperluas
  lewat endpoint `admin.ai.settings.models` — kunci tetap di server.

---

## 3. Registrasi Pelanggan

`resources/views/customer/register.blade.php` (layout dua kolom `.account-layout` +
`.accountart`) dengan:

- Komponen persyaratan kata sandi (`.password-policy`, `.policy-strength`,
  `.policy-checklist`) — ikon centang per syarat + bar kekuatan, diisi
  `resources/js/password-policy.js`.
- Toggle visibilitas untuk kata sandi dan konfirmasi (`data-password-toggle`).
- Error inline per field (`account-field-error`) + ringkasan error di atas form.
- Tombol kuning `.account-submit`; `resources/js/account.js` menambahkan status
  loading (`disabled`, `.is-loading`, `aria-busy`) dan guard anti-double-submit.
- Alur OTP email, `StrongPassword` policy, validasi backend, dan CSRF tidak berubah.

## 4. Verifikasi Email (OTP)

`resources/views/customer/verify-email.blade.php`:

- Enam kotak `.otp-digit` dalam `[data-otp-inputs]`, masing-masing `inputmode="numeric"`,
  `maxlength="1"`, `autocomplete="one-time-code"` pada kotak pertama.
- Field tersembunyi `<input id="verify-code" name="code">` menjaga kontrak backend
  (`code`) — struktur request & keamanan tidak berubah.
- `resources/js/verify-otp.js`:
  - `initOtpInputs` — auto-advance, Backspace mundur, panah kiri/kanan, paste 6 digit
    ke kotak mana pun, hanya angka, sinkronisasi field tersembunyi, submit otomatis
    saat 6 digit lengkap.
  - `initVerifyResend` — countdown tombol kirim ulang (dipertahankan).
- CSS responsif: kotak 56px desktop → 50px pada ≤650px.

---

## 5. Aksesibilitas & Performa

- Pop-up: `role="dialog"`, `aria-expanded`, `aria-controls`, tombol berlabel, tutup
  dengan Escape, fokus kembali ke tombol pembuka.
- OTP: `aria-label` per digit, `role="group"`, `aria-describedby` ke hint & error,
  `aria-invalid` saat tidak valid.
- `prefers-reduced-motion` dihormati (`.otp-digit`, tombol, animasi).
- Tidak ada pergeseran layout saat widget muncul (fixed, tidak mengubah flow).
- Tidak ada polling berlebih; permintaan status hanya saat interaksi.

---

## 6. Pengujian

| Suite | Hasil |
|-------|-------|
| `vendor/bin/phpunit --filter="ChatbotServiceTest|AiCmsAndPageTest|CustomerEmailVerificationTest"` | **OK — 39 tes, 275 assertion** |
| `node --test tests/Frontend/chatbot-popup-ui.test.mjs` | **OK — 10 tes** |
| `node --test tests/Browser/chatbot-popup-ui.mjs` (live lokal, 1440/834/390) | **OK — 8 tes** |
| `npm run build` | **OK** |
| `npm test` (seluruh Frontend) | 114 pass, **13 fail pre-existing** (lihat catatan) |
| `vendor/bin/pint --test` | 36 file pre-existing fail di baseline `main` |

### Catatan pengujian

- 13 kegagalan `npm test` sudah ada di `main` (`5133df3`): `scripts/preview.mjs` (server
  pratinjau statis) tidak dapat merender halaman karena partial chatbot/header memakai
  directive Blade yang tidak ditangani renderer. Jumlah pass/fail identik sebelum dan
  sesudah perubahan ini (104/13 → 114/13 dengan tes baru).
- `vendor/bin/pint --test` sudah gagal di 36 file pada baseline; hanya file yang disentuh
  dirapikan dengan `pint <file>`.
- `php artisan test` tidak terdefinisi di proyek ini — gunakan `vendor/bin/phpunit`.
- Tes Playwright browser dijalankan terhadap aplikasi lokal
  (`http://planet_shoes_purwokerto.test`) dan **melewati** (skip) otomatis bila server
  tidak dapat dijangkau.

---

## 7. Daftar Commit

```
89a7dba test(ui): add responsive chatbot popup, registration and OTP browser tests
67d53e9 fix(chatbot): drop 24/7 claim and add popup/registration UI regression tests
53aa59b fix(auth): guard password input listeners when fields are absent
56daec8 style(auth): refine registration submit state and six-box OTP verification UI
6441d9b feat(chatbot): render product recommendation cards from grounded tool results
0470494 feat(chatbot): add backend model listing, generation settings and simpan-aktifkan flow
f71ed69 feat(chatbot): polish floating launcher label, welcome copy and quick prompts
```

---

## 8. Tidak termasuk

- Tidak ada deploy ke QA (`https://test.planetshoes.id/`).
- Tidak ada auto-merge; branch masih lokal sampai push/PR dilakukan manual.
- Tidak ada perubahan kontrak keamanan backend (CSRF, enkripsi kunci, SSRF guard,
  otorisasi admin, `StrongPassword`).
