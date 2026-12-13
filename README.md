# Sistem Pencatatan Keuangan pada UD. Bima Putra (API)

**Penulis:** Bima Eka Setiawan (NIM 20240140089)

**Repositori:**
- Mobile Repository: `0089_BimaPutraFinance`
- API Repository: `0089_API_BimaPutraFinance` (repo ini)

**Dokumen:** [Kontrak API](docs/KONTRAK_API.md) · [ERD](docs/erd/) · [Skema PostgreSQL](database/schema.sql) · SRS v0.3 ada di repositori Mobile (`docs/`)

## 1. Deskripsi Project

REST API untuk aplikasi Sistem Pencatatan Keuangan pada UD. Bima Putra sesuai **SRS versi 0.3**. API menyediakan autentikasi JWT (satu akun Owner), CRUDS petani, pelanggan/pasar, produk (grade Granola), pembelian, penjualan, pengeluaran, perhitungan stok per grade, dan laporan laba rugi dengan HPP rata-rata. Data disimpan di **PostgreSQL**.

## 2. Teknologi dan Arsitektur

| Bagian | Teknologi |
|---|---|
| Bahasa / framework | PHP 8 dengan ekstensi PDO PostgreSQL (`pdo_pgsql`) _(isi: PHP native atau Laravel)_ |
| Database | PostgreSQL lokal (port 5432), dikelola lewat pgAdmin atau `psql` |
| Autentikasi | JWT (access token ~15 menit, refresh token ~7 hari) |

Kredensial database dan kunci JWT hanya di `.env` (tidak masuk repo). Contoh nilainya ada di `.env.example`.

## 3. Status Endpoint

| No | Kelompok | Status |
|---|---|---|
| 1 | Autentikasi (register sekali, login, refresh, logout) | ⬜ |
| 2 | Petani | ⬜ |
| 3 | Pelanggan/Pasar | ⬜ |
| 4 | Produk | ⬜ |
| 5 | Pembelian | ⬜ |
| 6 | Penjualan | ⬜ |
| 7 | Stok | ⬜ |
| 8 | Pengeluaran | ⬜ |
| 9 | Laporan | ⬜ |

⬜ belum dikerjakan, 🟨 sedang dikerjakan, ✅ selesai.

## 4. Progress Mingguan (Weekly Progress)

<!--
Cara mengisi tiap minggu (hapus komentar ini bila sudah tidak perlu):
git log --pretty=format:"%h %s" --since="2026-11-30" --until="2026-12-06"
Kelompokkan commit per topik, tulis hash singkatnya di dalam tanda kurung.
-->

### Minggu 1 (30 Nov 2026 - 6 Des 2026)
- **Judul pekerjaan** (`hash`, `hash`): deskripsi singkat.

### Minggu 2 (7 Des 2026 - 13 Des 2026)
- **Judul pekerjaan** (`hash`, `hash`): deskripsi singkat.

### Minggu 3 (14 Des 2026 - 20 Des 2026)
- **Judul pekerjaan** (`hash`, `hash`): deskripsi singkat.

### Minggu 4 (21 Des 2026 - 27 Des 2026)
- **Judul pekerjaan** (`hash`, `hash`): deskripsi singkat.

## 5. Cara Menjalankan

1. Pastikan layanan **PostgreSQL** berjalan (port default `5432`) dan ekstensi PHP `pdo_pgsql` aktif di `php.ini`.
2. Buat database `bima_putra` lewat pgAdmin atau `psql`, lalu jalankan skema `database/schema.sql` (berisi 7 tabel sesuai ERD dan seed grade Super, Sedang, Kecil):
   ```bash
   psql -U postgres -d bima_putra -f database/schema.sql
   ```
3. Salin `.env.example` menjadi `.env` lalu isi kredensial PostgreSQL dan kunci rahasia JWT.
4. _(isi: install dependency, mis. `composer install`)_
5. Jalankan server API lokal (misalnya `php -S 0.0.0.0:8000 -t public` untuk PHP native atau `php artisan serve --host=0.0.0.0 --port=8000` untuk Laravel).
6. Uji endpoint di `http://localhost:8000/api/` memakai Postman.
