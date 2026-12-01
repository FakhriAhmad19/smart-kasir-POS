# Laporan Tes Restoku — 1 Desember 2026

Pengujian dijalankan oleh tiga sub agent terhadap aplikasi lokal (`http://localhost:8060`, Laravel 13.44.1, MySQL lokal). Kode tidak diubah selama tes. Setiap skenario diulang untuk mendeteksi hasil yang tidak konsisten.

## Ringkasan

| Tes | Putaran | Kasus/cek | Lulus | Catatan |
|---|---|---|---|---|
| Keamanan | 8 dari 10* | 1.944 eksekusi (243 kasus × 8) | 1.864 (95,9%) | 10 kasus gagal yang sama di tiap putaran = temuan nyata, bukan flaky |
| Pelanggan (QR meja) | 10 | ±89 per run | semua pesanan valid lulus | kegagalan hanya karena throttle 429 bersama & artefak penguji |
| Staf (waiter, bar, kitchen, kasir) | 11 + edge case | 384 cek | 380 | 1 error skrip penguji + 3 cek yang membuktikan bug di bawah |
| PHPUnit (`--testsuite=Feature`) | 10 | 111 tes, 543 assertion | 10/10 | tidak ada tes flaky |

\* Putaran 9–10 tes keamanan dihentikan karena agent tertahan menunggu proses latarnya; 8 putaran yang tuntas memberi hasil identik.

Selain itu:
- **Integritas data konsisten** di semua putaran: total, pajak/service, kembalian, stok, status tiket, user kasir, dan shift.
- **Waktu respons:** tidak ada request di atas 1 detik. Yang paling lambat adalah hapus item atau batal bill (sekitar 200 ms, karena verifikasi hash PIN). Pesanan QR paling lambat 245 ms, endpoint lain di bawah 65 ms.
- **Dependensi:** `composer audit` dan `npm audit` sama-sama 0 kerentanan.

## Temuan (urut dari paling parah)

### Tinggi — kondisional (berlaku bila aplikasi dibuka ke publik)
1. **Konfigurasi masih mode pengembangan.** `.env` lokal berisi `APP_ENV=local` dan `APP_DEBUG=true`. Akibatnya:
   - tombol akun demo (password `password`) tampil di halaman login;
   - `/simulasi` bisa dibuka tanpa login dan memuat token QR Meja 3;
   - error menampilkan stack trace dan path server (contoh: `/forgot-password` → 500).

   Saat tes tidak ada tunnel atau ekspos publik yang aktif. Di server toko, `scripts/build-deploy.sh` dan `.env.production.example` sudah menangani ini, dan `php artisan app:preflight` akan menolaknya. **Jangan membuka dev server ke internet.**

### Sedang
2. **Throttle QR publik memakai satu kuota bersama per IP.** POST pesanan (10/menit) dan polling status (60/menit) memakai kunci yang sama. Di Wi-Fi kafe semua tamu keluar lewat satu IP, jadi dua HP yang memantau progres sudah cukup untuk memblokir pemesanan QR, dan pesan 429-nya berbahasa Inggris.
   - **Saran:** pisahkan rate limiter per route, dan hitung per token meja + IP.
3. **Catatan pesanan dari waiter tidak sampai ke dapur dan bar.** Isian "Catatan pesanan" hanya disimpan di bill dan tidak tampil di tiket. Pada pesanan susulan ke meja yang sama, catatannya malah dibuang (`OrderService::placeTableOrder` → `addItems` tanpa notes). Ini berisiko untuk info alergi. Catatan per item tetap berfungsi.
4. **Diskon tanpa batas dan tanpa PIN.** Kasir bisa mengubah bill menjadi Rp0, padahal void dan refund wajib PIN. Temuan ini dari baca kode dan tidak dieksekusi.
   - **Saran:** beri batas persentase, dan minta PIN di atas ambang tertentu.
5. **User yang dinonaktifkan tetap login sampai sesinya habis (120 menit).** `is_active` hanya dicek saat login.
   - **Saran:** tambahkan middleware yang me-logout user nonaktif, dan hapus sesinya saat user dinonaktifkan atau ganti password.
6. **Pesanan QR anonim langsung memotong stok dan masuk tiket.** Token QR statis, jadi siapa pun yang memotret QR bisa memesan dari luar kafe.
   - **Saran:** batas jumlah per bill, rotasi token berkala (tombol "Ganti QR" sudah ada), atau konfirmasi waiter untuk pesanan QR pertama.

### Rendah
7. **Race condition pesanan pertama** saat dua pesanan masuk bersamaan ke meja kosong: salah satunya bisa ditolak dengan pesan berisi nomor invoice. Temuan ini dari baca kode dan belum terbukti, karena `artisan serve` memproses request satu per satu.
8. **Status tiket item yang sudah dihapus (qty 0) masih bisa diubah** lewat request langsung (`TicketController::updateStatus` tidak mengecek quantity).
9. **Input dalam bentuk array lolos validasi.**
   - `items.*.id` berupa array lolos validasi (kurang rule `integer`).
   - `/pos/search?keyword[]=x` menghasilkan 500 TypeError.
10. **Swal `title` merender HTML nama produk** di layar waiter dan tamu (`orders/menu.blade.php`), sehingga nama produk berisi HTML bisa menjadi stored XSS dari akun admin.
11. **Header keamanan belum ada**, dan cookie sesi belum bertanda `Secure` di HTTPS:
    - `X-Frame-Options` / CSP
    - `X-Content-Type-Options`
    - `Referrer-Policy`
    - `X-Powered-By: PHP/8.5.11` masih terkirim (membocorkan versi PHP)
12. **Throttle login bisa dilewati dengan header `X-Forwarded-For` palsu**, selama request datang dari proxy tepercaya 127.0.0.1.
    - **Saran:** tambahkan juga batas per email.
13. **Celah di halaman Profil.** Email bisa diganti tanpa memasukkan password lama, dan sesi di perangkat lain tidak dicabut saat password diganti.
14. **Teks yang ditampilkan ke tamu** di halaman QR:
    - **Nomor invoice ikut terkirim** di respons pesanan, padahal endpoint status sengaja menyembunyikannya.
    - **Pesan error kurang sesuai.** Ada pesan yang menyuruh "Muat ulang halaman kasir", nama produk muncul sebagai "Produk 'ID 7'", dan pesan validasi bawaan masih berbahasa Inggris (`APP_LOCALE=en`, tidak ada folder `lang/`).

### Info
- **Lupa password menghasilkan 500.** `/forgot-password` dan `/reset-password` aktif di Fortify, tetapi view-nya tidak ada. Matikan fiturnya atau buatkan view-nya.
- **HPP terkirim ke kasir.** `/pos/search` mengirim `purchase_price` (harga pokok) ke layar kasir.
- **Diskon melebihi total tidak ditolak.** Nilainya diam-diam dipotong menjadi total.
- **Hasil split bill** tampil sebagai kartu tiket terpisah dengan nomor antrean yang sama.
- **Panel progres tamu** belum menampilkan total tagihan dan catatan item.
- **Nama pemesan kedua diabaikan.** Kalau tamu kedua memesan di meja yang sama, namanya tidak dicatat.

## Yang sudah aman (lulus di semua putaran)
- **Autentikasi:** `/register` 404, rute sensitif mengarahkan ke login, throttle login aktif (percobaan ke-6 → 429), CSRF → 419.
- **Akses per peran:** matriks 6 peran × 23 rute sesuai izin. Waiter tidak bisa membayar, barista tidak bisa mengubah tiket kitchen, kasir ditolak di halaman users/settings/reports, admin ditolak di settings/users.
- **IDOR:** struk transaksi orang lain → 403 (tampilan dan PDF), hapus item milik bill lain → 422.
- **Harga dihitung di server.** Harga, total, diskon, dan status yang dikirim dari klien diabaikan, dan harga modifier diambil dari master data.
- **Validasi input QR:** produk bahan baku/nonaktif/stok 0, qty tidak valid, modifier milik produk lain, dan token salah semuanya ditolak. Pesanan yang sebagian tidak valid ditolak utuh tanpa memotong stok.
- **XSS** lewat nama pelanggan atau catatan ter-escape di tiket, layar waiter, layar kasir, dan struk.
- **PIN supervisor:** kosong atau salah ditolak, dan setelah 5 kali salah → 429.
- **Data aman:** mass assignment role/is_active ditolak; `/.env`, `/storage`, `/vendor`, `/.git` tidak bisa diakses.
- **Alur staf:** split bill, hapus item, batal bill, struk PDF 58/80 mm, tunai dan QRIS, nomor antrean, serta pesanan susulan yang masuk ke bill yang sama, semuanya benar.

## Data uji yang tersisa di database lokal
- **12 transaksi lunas `TES-STAF-…`, total Rp819.000**, tercatat di shift 1 kasir Budi. Sengaja tidak dihapus karena ikut dihitung di laporan shift; perlu keputusan dihapus atau tidak.
- **10 bill `SEC-…` di Meja 2** berstatus dibatalkan, dan stoknya sudah dikembalikan.
- **4 bill `TES-STAF-…`** berstatus dibatalkan.
- **Data `TES-PLG-…`** sudah dihapus seluruhnya. Tidak ada bill open, dan semua meja kosong.

Skrip dan hasil mentah: folder scratchpad sesi (`sec/`, `customer/`, `staff/`).

## Prioritas perbaikan yang disarankan
1. Pisahkan throttle QR (pesan dan status), dan hitung per meja + IP (#2).
2. Tampilkan catatan pesanan di tiket, dan jangan buang catatan pesanan susulan (#3).
3. Matikan reset password Fortify atau buatkan view-nya. Validasi `items.*.id` sebagai integer dan `keyword` sebagai string (#9).
4. Logout otomatis untuk user nonaktif (#5), batas dan PIN untuk diskon (#4).
5. Tambahkan header keamanan dan perbaiki Swal title (#10, #11). Pisahkan teks untuk tamu dan tambahkan terjemahan validasi bahasa Indonesia (#14).
6. Kunci meja sebelum memeriksa bill di `placeTableOrder` (#7), dan tolak perubahan status untuk item qty 0 (#8).

## Status perbaikan (1 Desember 2026, setelah tes)

| # | Temuan | Status |
|---|---|---|
| 1 | Mode pengembangan bila dibuka publik | **Tetap kondisional.** Kode tidak diubah. Server toko wajib memakai `.env.production.example` dan lolos `php artisan app:preflight`. |
| 2 | Throttle QR bersama | **Diperbaiki.** Rate limiter `qr-order` (6/menit per meja+perangkat, 30/menit per meja) dan `qr-status` (120/menit per meja+perangkat) kini terpisah, dengan pesan 429 berbahasa Indonesia. |
| 3 | Catatan pesanan tidak sampai ke stasiun | **Diperbaiki.** "Catatan pesanan" tampil di tiket bar/kitchen dan kartu meja waiter. Catatan dari pesanan susulan ditambahkan, tidak dibuang lagi. |
| 4 | Diskon tanpa batas/PIN | **Diperbaiki.** Diskon di atas 10% total wajib PIN supervisor (kasir otomatis diminta PIN lalu transaksi dikirim ulang). Diskon yang melebihi total ditolak. |
| 5 | User nonaktif tetap login | **Diperbaiki.** Middleware `EnsureUserIsActive` mengeluarkan user nonaktif pada request berikutnya. |
| 6 | QR statis bisa dipakai dari jauh | **Sebagian.** Batas per meja kini lebih ketat dan tombol "Ganti QR" sudah ada. Konfirmasi waiter untuk pesanan QR pertama belum dibuat (perlu keputusan alur). |
| 7 | Race pesanan pertama | **Diperbaiki.** Baris meja dikunci sebelum mengecek bill. |
| 8 | Status item qty 0 bisa diubah | **Diperbaiki.** Request ditolak dengan 404. |
| 9 | Input array, `/pos/search` 500 | **Diperbaiki.** `items.*.id` wajib `integer`, `keyword` divalidasi sebagai string, dan HPP tidak lagi dikirim ke kasir. |
| 10 | Swal `title` merender HTML | **Diperbaiki.** Kini memakai `titleText`. |
| 11 | Header keamanan | **Diperbaiki.** Header CSP `frame-ancestors`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, dan `X-Frame-Options` (produksi) ditambahkan, dan `X-Powered-By` dihapus. Cookie `Secure` tetap diatur lewat `SESSION_SECURE_COOKIE=true` saat memakai HTTPS. |
| 12 | Bypass throttle login via XFF | **Diperbaiki.** Login kini juga dibatasi 10/menit per email. |
| 13 | Profil: ganti email tanpa password, sesi lain tidak dicabut | **Diperbaiki.** Kata sandi lama wajib untuk ganti email maupun kata sandi, dan sesi di perangkat lain dihapus saat kata sandi diganti. |
| 14 | Teks untuk tamu | **Diperbaiki.** Nomor invoice tidak dikirim ke tamu, pesan menu/varian ditujukan ke tamu, dan validasi halaman QR + waiter berbahasa Indonesia. |
| Info | Reset password 500 | **Diperbaiki.** Fitur reset password Fortify dimatikan, sehingga rutenya 404. |

Total tes otomatis sekarang **120 tes**, semuanya lulus, termasuk 9 tes regresi baru di `tests/Feature/SecurityFixesTest.php`.

Belum ditangani:
- **Konfirmasi waiter untuk pesanan QR** (#6).
- **Nama pemesan kedua di meja yang sama** belum dicatat.
- **Panel progres tamu** belum menampilkan total dan catatan item.
- **Kartu tiket split bill** masih tampil terpisah.
- **Data uji `TES-STAF-` lunas (Rp819.000)** masih ada di shift kasir.

---

# Putaran 2 — verifikasi perbaikan (commit ce413ab)

| Tes | Putaran | Hasil |
|---|---|---|
| Keamanan | 3 dari 10* | 918/960 eksekusi lulus (320 kasus × 3). Putaran 2 dan 3 identik: 12 kegagalan yang sama = temuan nyata. |
| Pelanggan (QR) | 10 | 120/120 cek lulus |
| Staf (waiter, bar, kitchen, kasir) | 12 + edge | 431/449 cek. Semua cek alur lulus; 12 kegagalan cek HPP dan 2 dari gangguan stok oleh agent lain. |
| PHPUnit | 10 | 120/120, tidak ada tes flaky |

\* Agent keamanan kembali tertahan menunggu proses latarnya dan dihentikan setelah 3 putaran.

**Perbaikan putaran 1 yang terverifikasi tertutup:**
- #3 catatan pesanan
- #4 diskon dan PIN (tidak bisa dilewati lewat split, nilai negatif/string/array, maupun QRIS)
- #5 user nonaktif
- #7 race pesanan pertama
- #8 status item qty 0
- #9 input array
- #13 profil
- #14 invoice dan bahasa untuk tamu
- reset password dimatikan

**Masih sebagian:** #2/#6 throttle QR, #11 header di halaman 404, dan #12 limit login. Ketiganya ditutup di perbaikan putaran 2 di bawah.

## Temuan putaran 2 dan perbaikannya

| Temuan | Keparahan | Perbaikan |
|---|---|---|
| HPP (`purchase_price`) masih terkirim di detail bill, bayar, hapus item, dan batal bill | Sedang | `purchase_price` disembunyikan dari JSON di model `TransactionDetail` dan `Product` |
| A. Limit QR bisa dilewati dengan variasi huruf besar/kecil atau spasi di token (collation tidak membedakan) | Sedang | Token wajib sama persis (`hash_equals`). Variasi token langsung 404 tanpa memproses pesanan. |
| B. Limit login per email bisa dilewati dengan variasi aksen | Sedang | Email wajib sama persis. Ada batas 10 login **gagal** per akun per 5 menit dengan kunci email ternormalisasi, sehingga IP palsu tidak membantu. |
| C. Owner mengganti kata sandi staf, tetapi sesi staf tetap aktif | Sedang | `User::revokeSessions()` menghapus sesi database dan mengganti `remember_token` saat kata sandi diganti atau akun dinonaktifkan |
| D. Login yang berhasil ikut menghabiskan limit per email | Rendah | Kini hanya login gagal yang dihitung |
| E. Pesan stok membocorkan jumlah stok ke tamu | Rendah | Pesan kini tanpa angka stok |
| F. HTML tidak di-escape | Rendah | Swal "… sudah punya bill" di layar kasir memakai `titleText`. Pesan error di Profil dan Tim & Akses di-escape lalu dikirim sebagai JSON. |
| G. Halaman 404 tanpa header keamanan; status QR menampilkan nama dan catatan tamu sebelumnya; status tiket lama masih bisa diubah; tebakan kata sandi lama di Profil tanpa batas | Rendah/Info | Header kini global (termasuk 404). Bill lunas di status tanpa nama dan catatan. Status tiket hanya bisa diubah untuk pesanan ≤24 jam. Simpan Profil dibatasi 10/menit. |
| Pesan 419 "CSRF token mismatch.", 404 dengan nama model, dan validasi berbahasa Inggris (mis. diskon negatif) | Rendah | Bahasa default `id` dengan `lang/id/validation.php`. Pesan JSON 401/403/404/419/429 berbahasa Indonesia, plus halaman error 403/404/419/429/500/503 berbahasa Indonesia. |
| Catatan pesanan tidak ikut ke bill hasil split | Rendah | Bagian split membawa `notes` dari bill asal |
| Bill pertama belum menghitung pajak dan service sampai ada pesanan susulan | Info | Bill open langsung dihitung ulang setelah dibuat |
| Kata "modifier" di pesan untuk tamu | Rendah | Diganti "varian" |

Tes otomatis kini **132 tes**, semuanya lulus (dijalankan 3× berturut-turut), termasuk 12 tes regresi baru di `tests/Feature/SecurityFixesTest.php`.

**Data uji yang tersisa setelah putaran 2:**
- **Transaksi lunas di shift kasir:** 15 transaksi `TES2-STAF-` senilai Rp964.000, ditambah 12 transaksi `TES-STAF-` senilai Rp819.000 dari putaran 1.
- **User sementara nonaktif:** `sec2-temp@example.com` (id 7, peran kasir).
- **Bill dibatalkan:** 3 bill `SEC2-` dan 2 bill `TES2-STAF-`.

**Belum ditangani:**
- **Konfirmasi waiter untuk pesanan QR pertama** (#6, perlu keputusan alur).
- **Nama pemesan kedua di meja yang sama** belum dicatat.
- **Kartu tiket split** masih tampil terpisah.
- **Stok di menu tamu** masih dikirim sebagai angka. Dipakai untuk menandai "Habis".
- **`/simulasi`** terbuka tanpa login di lingkungan lokal (sesuai desain, tidak aktif di produksi).
