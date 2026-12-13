# Sistem Pencatatan Keuangan pada UD. Bima Putra (API)

**Penulis:** Bima Eka Setiawan (NIM 20240140089)

**Repositori:**
- Mobile Repository: `0089_BimaPutraFinance`
- API Repository: `0089_API_BimaPutraFinance` (repo ini)

**Dokumen:** [Kontrak API](docs/KONTRAK_API.md) · [Panduan Instalasi](docs/PANDUAN_INSTALASI.md) · [Checklist SRS](docs/CHECKLIST_SRS.md) · [Koleksi Postman](docs/postman_collection.json) · [ERD](docs/erd/) · [Skema PostgreSQL](database/schema.sql) · SRS v0.4 ada di repositori Mobile (`docs/`)

## 1. Deskripsi Project

REST API untuk aplikasi Sistem Pencatatan Keuangan pada UD. Bima Putra sesuai **SRS versi 0.4**. API menyediakan autentikasi JWT (satu akun Owner), CRUDS petani, pelanggan/pasar, produk (grade Granola), pembelian, penjualan, pengeluaran operasional, perhitungan stok otomatis per grade, dan laporan laba rugi dengan HPP rata-rata. Data disimpan di **PostgreSQL**.

## 2. Teknologi dan Arsitektur

| Bagian | Teknologi |
|---|---|
| Bahasa / framework | PHP 8 native dengan ekstensi PDO PostgreSQL (`pdo_pgsql`), tanpa dependensi eksternal |
| Database | PostgreSQL lokal (port 5432), dikelola lewat pgAdmin atau `psql` |
| Autentikasi | JWT HS256 (access token 15 menit, refresh token 7 hari) |
| Zona waktu | WIB (`Asia/Jakarta`) |

Kredensial database dan kunci JWT hanya di `.env` (tidak masuk repo). Contoh nilainya ada di `.env.example`.

## 3. Status Endpoint

| No | Kelompok | Status |
|---|---|---|
| 1 | Autentikasi (register sekali, login, refresh) | ✅ |
| 2 | Petani | ✅ |
| 3 | Pelanggan/Pasar | ✅ |
| 4 | Produk | ✅ |
| 5 | Pembelian | ✅ |
| 6 | Penjualan | ✅ |
| 7 | Stok | ✅ |
| 8 | Pengeluaran | ✅ |
| 9 | Laporan | ⬜ |

⬜ belum dikerjakan, 🟨 sedang dikerjakan, ✅ selesai.

## 4. Progress Mingguan (Weekly Progress)

### Minggu 1 (30 Nov 2026 - 6 Des 2026)
- **Inisialisasi proyek & konfigurasi PostgreSQL** (`ee0cc9f`, `7705ed5`, `615aab0`, `adf959e`): inisialisasi repositori, skema & indeks performa PostgreSQL, seed dummy pengujian, loader `.env`, dan koneksi PDO PostgreSQL.
- **Fondasi HTTP REST API & logging** (`ef20155`, `9a6cb95`): implementasi `Request`, `Response`, `Router`, `Validator`, dan `Logger` error server.
- **Autentikasi JWT** (`5f8ff27`, `da69378`, `5bbd0a5`): utilitas JWT HS256, `AuthMiddleware`, serta endpoint `/api/auth/register`, `/api/auth/login`, `/api/auth/refresh`, dan `/api/auth/me`.

### Minggu 2 (7 Des 2026 - 13 Des 2026)
- **Helper stok dinamis** (`ae66536`): implementasi `StockHelper` untuk menghitung stok per grade langsung dari transaksi pembelian dikurangi penjualan.
- **Data Master Petani & Pelanggan/Pasar** (`146eba3`, `eb8742f`): implementasi CRUDS `/api/petani` dan `/api/pelanggan` lengkap dengan pencarian, validasi nomor HP/kontak 11–12 digit, dan proteksi hapus `409`.
- **Data Master Produk** (`b219321`): implementasi CRUDS `/api/produk` (grade Granola) dengan keunikan nama dan field `stok` terhitung otomatis.

### Minggu 3 (14 Des 2026 - 20 Des 2026)
- **Mapping enum API ↔ DB** (`1d0734d`): implementasi `EnumMapper` untuk konversi `statusBayar` dan `kategori` pengeluaran.
- **Transaksi Pembelian & Penjualan** (`597879b`, `a9c83d0`, `b64c232`): implementasi CRUDS `/api/pembelian` dan `/api/penjualan` dengan perhitungan `total` otomatis di server, penguncian baris produk, serta validasi ketat stok (`422` `STOK_NEGATIF` dan `STOK_KURANG`).
- **Stok Otomatis & Pengeluaran Operasional** (`88a982f`, `3bc341f`): implementasi `GET /api/stok` dan CRUD `/api/pengeluaran` beserta registrasi seluruh route di `public/index.php`.
- **Dokumentasi, koleksi Postman, & pengujian** (`4e0e4e1`, `9207d55`, `f6f831b`, `00b6cb0`, `f4547b9`, `820c23f`): pembaruan `KONTRAK_API.md`, koleksi Postman Minggu 1–3, skrip unit test CLI, panduan instalasi lokal, dan matriks keterlacakan SRS v0.4.

### Minggu 4 (21 Des 2026 - 27 Des 2026)
- _(Direncanakan: endpoint Laporan Laba Rugi `/api/laporan`, rincian transaksi CSV `/api/laporan/transaksi`, pengujian end-to-end Postman, dan finalisasi dokumentasi.)_

## 5. Cara Menjalankan

1. Pastikan layanan **PostgreSQL** berjalan (port default `5432`) dan ekstensi PHP `pdo_pgsql` aktif di `php.ini`.
2. Buat database `bima_putra` lewat pgAdmin atau `psql`, lalu jalankan skema `database/schema.sql` (berisi 7 tabel sesuai ERD dan seed grade Super, Sedang, Kecil):
   ```bash
   psql -U postgres -d bima_putra -f database/schema.sql
   ```
3. Salin `.env.example` menjadi `.env` lalu isi kredensial PostgreSQL (`DB_PASS`) dan kunci rahasia JWT (`JWT_ACCESS_SECRET`, `JWT_REFRESH_SECRET`).
4. Tidak perlu `composer install` karena backend menggunakan PHP 8 native tanpa dependensi eksternal.
5. Jalankan server API lokal:
   ```bash
   php -S 0.0.0.0:8000 -t public
   ```
6. Cek server di `http://localhost:8000/api/health`, lalu uji seluruh endpoint di `http://localhost:8000/api/` memakai Postman atau aplikasi Android.
