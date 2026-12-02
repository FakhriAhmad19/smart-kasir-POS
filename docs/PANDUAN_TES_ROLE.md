# Panduan Tes Semua Role — Restoku

Panduan manual untuk menguji setiap role: **Owner, Admin, Kasir, Waiter, Barista, Kitchen**, ditambah **Tamu** (pesan lewat QR, tanpa login). Centang `[ ]` setiap langkah yang hasilnya sesuai. Catat yang tidak sesuai di tabel hasil di bagian akhir.

## 1. Persiapan

**Alamat:** `http://localhost:8060` (atau port server lokal lain yang sedang jalan).

**Akun demo** (hanya untuk lokal, kata sandi semua: `password`):

| Role | Email | Halaman pertama setelah login |
|---|---|---|
| Owner | `owner@smartkasir.com` | Beranda |
| Admin | `admin@smartkasir.com` | Beranda |
| Kasir | `kasir@smartkasir.com` | Beranda |
| Waiter | `waiter@smartkasir.com` | Pesanan Waiter |
| Barista | `barista@smartkasir.com` | Tiket Barista |
| Kitchen | `kitchen@smartkasir.com` | Tiket Kitchen |

**Beberapa role sekaligus:** satu browser hanya bisa login satu akun. Pilih salah satu cara:
- Pakai beberapa profil browser atau jendela incognito, satu per role.
- Buka `http://localhost:8060/simulasi` (hanya ada di mode lokal). Halaman ini menampilkan 4 layar sekaligus (Kasir, Waiter, Bar, Kitchen). Tiap layar memakai host terpisah (`kasir.restoku.localhost`, dan seterusnya), jadi login di tiap layar tidak saling menimpa. Login sekali di tiap layar.

**Sebelum mulai:**
- [ ] Login sebagai Owner → **Pengaturan** → isi **PIN Supervisor** yang Anda ingat (misalnya `2468`). PIN ini dipakai untuk diskon besar, hapus item, batal bill, void, dan refund.
- [ ] Pastikan ada minimal satu menu **Minuman** dan satu **Makanan & Snack** yang aktif dan stoknya cukup.
- [ ] Opsional, untuk data bersih: `php artisan migrate:fresh --seed`. **Ini menghapus semua data lokal.**

## 2. Matriks akses

Diambil dari route dan izin role di kode. ✅ = boleh dibuka, ❌ = harus ditolak dengan halaman **403 "Akses ditolak"**.

| Halaman | URL | Owner | Admin | Kasir | Waiter | Barista | Kitchen |
|---|---|:-:|:-:|:-:|:-:|:-:|:-:|
| Beranda | `/dashboard` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| Kasir (POS) | `/pos` | ❌ | ✅* | ✅* | ❌ | ❌ | ❌ |
| Shift & Laci | `/shifts` | ❌ | ✅ | ✅ | ❌ | ❌ | ❌ |
| Pesanan Waiter | `/waiter` | ❌ | ✅ | ❌ | ✅ | ❌ | ❌ |
| Tiket Barista | `/tickets/barista` | ❌ | ✅ | ❌ | ❌ | ✅ | ❌ |
| Tiket Kitchen | `/tickets/kitchen` | ❌ | ✅ | ❌ | ❌ | ❌ | ✅ |
| Daftar Menu, Varian, Meja, QR Meja, Bahan Baku | `/products`, `/modifiers`, `/tables`, `/tables/qr`, `/raw-materials` | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Kategori | `/categories` | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Barang Masuk | `/stock-ins` | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Stock Opname | `/adjustments` | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Pengeluaran | `/expenses` | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Laporan & Rekonsiliasi | `/reports`, `/reports/reconciliation` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Void & refund (di Laporan) | — | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Tim & Akses | `/users` | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Pengaturan | `/settings` | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Profil | `/profile` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |

\* POS hanya terbuka setelah **shift dibuka**; tanpa shift, diarahkan ke form Buka Shift.

**Cara tes untuk setiap role:**
- [ ] Sidebar hanya menampilkan menu bertanda ✅.
- [ ] Ketik langsung setiap URL bertanda ❌ di address bar → muncul halaman 403 berbahasa Indonesia, bukan halaman kosong atau error.
- [ ] Tombol **Panduan** di kanan bawah membuka panduan yang sesuai dengan halaman.

## 3. Skenario utama (semua role dalam satu alur)

Jalankan berurutan. Pakai 4 layar sekaligus (lihat Persiapan) untuk langkah 3–7.

### Langkah 1 — Owner: siapkan toko
- [ ] **Pengaturan:** ubah nama toko, alamat, telepon, footer struk → simpan → nama baru muncul di sidebar dan halaman login.
- [ ] **Logo:** upload logo PNG/JPG/WEBP ≤ 1 MB → logo tampil di sidebar, halaman login, dan ikon tab browser.
- [ ] Upload file SVG atau file > 1 MB → ditolak dengan pesan error.
- [ ] **Pajak:** isi PB1 (misalnya 10%) dan service charge (misalnya 5%) → simpan.
- [ ] **Tim & Akses:** buat akun Kasir baru → bisa login dengan akun itu.

### Langkah 2 — Admin: siapkan menu dan stok
- [ ] **Kategori:** buat kategori baru.
- [ ] **Daftar Menu:** buat menu Minuman dan menu Makanan (harga beli, harga jual, stok, foto). Menu muncul di POS dan halaman Waiter.
- [ ] **Varian & Modifier:** buat grup (misalnya "Ukuran" dengan opsi Large +Rp5.000) → hubungkan ke menu Minuman.
- [ ] **Meja:** pastikan ada meja aktif. **Meja → QR:** QR tampil untuk setiap meja.
- [ ] **Barang Masuk:** tambah stok sebuah menu → stok bertambah. Centang "Perbarui HPP" → harga beli di master ikut berubah.
- [ ] **Stock Opname:** isi jumlah fisik berbeda dari sistem → stok sistem mengikuti, histori tercatat.
- [ ] **Pengeluaran:** catat biaya → muncul di daftar dan di ringkasan Laporan.

### Langkah 3 — Kasir: buka shift dan transaksi langsung
- [ ] Buka `/pos` sebelum shift dibuka → diarahkan ke **Buka Shift**.
- [ ] Buka shift dengan uang awal (misalnya Rp200.000) → masuk POS.
- [ ] **Take Away, bayar tunai:** pilih menu + modifier → bayar dengan uang lebih → kembalian benar, struk tampil.
- [ ] **Bayar QRIS:** transaksi tersimpan dengan metode QRIS.
- [ ] Pajak dan service dari Langkah 1 terhitung di total.
- [ ] **Struk:** cetak, lalu unduh PDF ukuran 58 mm dan 80 mm.
- [ ] Menu Minuman masuk ke **Tiket Barista**, menu Makanan ke **Tiket Kitchen**.

### Langkah 4 — Waiter: pesanan dari meja
- [ ] Pilih meja kosong di peta meja → pilih menu (+ modifier) → **Lihat Pesanan** → isi catatan → **Konfirmasi Pesanan**.
- [ ] Meja berubah menjadi terisi. Item muncul di Tiket Barista/Kitchen **sebelum dibayar**, beserta catatan pesanan.
- [ ] Pesan lagi untuk meja yang sama → item ditambahkan ke open bill meja itu, bukan bill baru.
- [ ] Waiter tidak bisa menerima pembayaran (tidak ada tombol bayar).

### Langkah 5 — Tamu: pesan lewat QR (tanpa login)
- [ ] Buka link QR sebuah meja (dari **Meja → QR**), sebaiknya di HP atau jendela incognito.
- [ ] Pilih menu → **Konfirmasi Pesanan** tanpa nama → ditolak, nama pelanggan wajib.
- [ ] Isi nama → pesanan terkirim. Panel progres tampil dan berubah saat dapur/bar memproses.
- [ ] Ganti beberapa huruf di token URL → muncul halaman "QR meja tidak dikenali".
- [ ] Admin menekan **Ganti QR** pada meja itu → link QR lama tidak berlaku lagi.

### Langkah 6 — Barista & Kitchen: proses tiket
- [ ] Barista hanya melihat item Minuman; Kitchen hanya melihat item Makanan.
- [ ] Klik **Mulai** → status berubah, progres di halaman tamu ikut berubah.
- [ ] Klik **Siap** → item selesai. Pada item yang sedang dikerjakan, **Kembalikan** → item kembali ke antrean (belum dikerjakan).
- [ ] Barista membuka `/tickets/kitchen` (atau sebaliknya) → 403.
- [ ] Tiket yang lebih lama dari 24 jam tidak tampil lagi dan statusnya tidak bisa diubah.

### Langkah 7 — Kasir: open bill, koreksi, tutup shift
- [ ] **Bayar Nanti (Dine-in):** pilih meja → simpan sebagai open bill → bill muncul di daftar open bill.
- [ ] Buka open bill dari Langkah 4/5 → tambah pesanan susulan → total diperbarui.
- [ ] **Hapus item** dari open bill → wajib alasan + PIN supervisor. PIN salah ditolak, PIN benar berhasil dan stok kembali.
- [ ] **Split bill:** bayar sebagian item → sisa bill tetap terbuka, catatan pesanan ikut di bagian yang dibayar.
- [ ] **Batal bill** → wajib alasan + PIN. Tiket menampilkan "DIBATALKAN".
- [ ] **Diskon ≤ 10%** dari total → langsung diterima. **Diskon > 10%** → diminta PIN. **Diskon > total** → ditolak.
- [ ] **Tutup shift:** masukkan uang fisik di laci → sistem menampilkan uang seharusnya dan selisihnya.

### Langkah 8 — Owner: pantau dan setujui
- [ ] **Beranda:** omzet, jumlah transaksi, laba, dan penerimaan tunai/QRIS sesuai transaksi hari ini. Tidak ada tombol Buka Kasir, Restock, atau Shift.
- [ ] **Laporan Penjualan:** filter tanggal, metode bayar, dan kasir bekerja. Pagination ("Menampilkan 1 sampai 15 dari … data") tampil normal.
- [ ] Unduh **CSV** dan **PDF** laporan → isi sesuai filter.
- [ ] Buka **Struk** dari laporan → bisa dibuka.
- [ ] **Void item** dan **refund** transaksi → wajib PIN. Setelahnya total laporan ikut berubah.
- [ ] **Rekonsiliasi Kasir:** total tunai cocok dengan tutup shift di Langkah 7, total QRIS cocok dengan transaksi QRIS.

## 4. Tes per role tambahan

### Owner
- [ ] **Tim & Akses:** ubah peran akun sendiri → ditolak. Hapus akun sendiri → ditolak.
- [ ] Nonaktifkan akun Kasir yang sedang login di browser lain → kasir itu langsung keluar pada klik berikutnya, dan tidak bisa login lagi ("Akun Anda tidak aktif").
- [ ] Reset password staf → staf itu keluar dari semua perangkat.
- [ ] Hapus akun yang sudah punya transaksi → akun dinonaktifkan, bukan dihapus.

### Admin
- [ ] Bisa memakai semua halaman operasional (POS, Waiter, kedua Tiket, menu, stok, pengeluaran, laporan).
- [ ] `/users` dan `/settings` → 403.

### Kasir
- [ ] Respons pencarian menu di POS tidak memuat harga beli (HPP). Cek di DevTools → Network → `pos/search`, tidak boleh ada `purchase_price`.
- [ ] Kasir lain tidak bisa membuka struk transaksi milik kasir ini (403).

### Waiter, Barista, Kitchen
- [ ] Setelah login langsung masuk ke halaman kerjanya (lihat tabel di Persiapan).
- [ ] Tidak bisa membuka Beranda, POS, Laporan, atau struk transaksi (403).

### Semua role
- [ ] **Profil:** ganti nama dan password → login ulang dengan password baru berhasil. Perangkat lain ikut keluar.
- [ ] Salah password 10 kali untuk satu akun → akun dikunci sementara (sekitar 5 menit) dengan pesan berbahasa Indonesia.
- [ ] Biarkan halaman terbuka lebih lama dari batas sesi (120 menit) lalu kirim form → muncul halaman **"Sesi sudah habis"** (di POS/Waiter: pesan "Sesi halaman sudah habis…"), bukan error mentah.

## 5. Perlu keputusan

- **Kasir melihat laba dan pengeluaran di Beranda.** Kasir punya izin Beranda, dan Beranda menampilkan *Estimasi Laba Bersih*, laba kotor, dan beban hari ini. Padahal harga beli (HPP) sengaja disembunyikan dari kasir. Kalau ini tidak diinginkan, kartu-kartu itu perlu dibatasi untuk Owner/Admin saja.

## 6. Pencatatan hasil

| No | Role | Langkah | Hasil yang diharapkan | Hasil sebenarnya | Status (Lulus/Gagal) | Screenshot/catatan |
|---|---|---|---|---|---|---|
| 1 | | | | | | |
