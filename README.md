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
| 9 | Laporan | ✅ |

⬜ belum dikerjakan, 🟨 sedang dikerjakan, ✅ selesai.

## 4. Progress Mingguan (Weekly Progress)

Berikut adalah linimasa pengembangan proyek **API UD. Bima Putra Finance** yang direkonstruksi secara riil berdasarkan riwayat git commit:

### 🗓️ Minggu 3 (13 Desember 2026)

- **Inisialisasi & Setup Lingkungan** (`ee0cc9f`, `7705ed5`, `615aab0`, `adf959e`): Inisialisasi repositori, skema 7 tabel PostgreSQL (`database/schema.sql`), indeks performa (`database/indexes.sql`), data dummy pengujian (`database/seed_dummy.sql`), loader `.env` (`Env.php`), dan koneksi singleton PDO PostgreSQL (`Database.php`) berzona waktu WIB.
- **Pondasi Kode & HTTP Core** (`ef20155`, `9a6cb95`): Pembuatan fondasi REST API PHP 8 native berupa `Request`, `Response` (format error standar JSON), `Router` dengan parameter dinamis `{id}`, `Validator` aturan SRS v0.4, serta pencatatan error server ke `storage/logs/api.log` (`Logger`).
- **Sistem Autentikasi & Sesi Owner** (`5f8ff27`, `da69378`, `5bbd0a5`): Implementasi JWT HS256 murni PHP 8 (`Jwt`), proteksi endpoint via `AuthMiddleware`, serta endpoint `POST /api/auth/register` (sekali untuk akun Owner), `POST /api/auth/login`, `POST /api/auth/refresh`, dan `GET /api/auth/me`.
- **Utilitas Perhitungan Stok Dinamis** (`ae66536`): Pembuatan `StockHelper` untuk menghitung stok otomatis tiap grade langsung dari agregasi `SUM(pembelian) - SUM(penjualan)` tanpa kolom stok manual.
- **Data Master Petani** (`146eba3`): Implementasi CRUDS `/api/petani` (`PetaniController`) lengkap dengan pencarian nama (`ILIKE`), validasi nomor HP 11–12 digit, dan penolakan hapus `409` bila masih terhubung transaksi pembelian.
- **Data Master Pelanggan/Pasar** (`eb8742f`): Implementasi CRUDS `/api/pelanggan` (`PelangganController`) lengkap dengan pencarian nama/lokasi, validasi kontak 11–12 digit, dan proteksi hapus `409`.
- **Data Master Produk (Grade Granola)** (`b219321`): Implementasi CRUDS `/api/produk` (`ProdukController`) dengan validasi keunikan nama grade, harga beli/jual non-negatif, dan field `stok` terhitung otomatis.
- **Pemetaan Enum API ↔ Database** (`1d0734d`): Pembuatan `EnumMapper` untuk konversi otomatis `statusBayar` (`LUNAS`/`BELUM_LUNAS`) dan `kategori` pengeluaran (`ANGKUT`, `KEMASAN`, `UPAH`, `LAINNYA`) agar selaras dengan constraint PostgreSQL.
- **Transaksi Pembelian & Proteksi Stok Negatif** (`597879b`, `a9c83d0`): Implementasi CRUDS `/api/pembelian` (`PembelianController`) dengan perhitungan `total` otomatis di server, penguncian baris produk (`FOR UPDATE`), dan penolakan `422 STOK_NEGATIF` bila ubah/hapus membuat stok kurang dari 0.
- **Transaksi Penjualan & Validasi Stok Kurang** (`b64c232`): Implementasi CRUDS `/api/penjualan` (`PenjualanController`) dengan validasi ketat `422 STOK_KURANG` beserta nilai `tersedia` saat stok tidak mencukupi.
- **Stok Otomatis & Pengeluaran Operasional** (`88a982f`, `3bc341f`): Implementasi `GET /api/stok` (`StokController`) dan CRUD `/api/pengeluaran` (`PengeluaranController`) beserta registrasi seluruh route di `public/index.php`.
- **Dokumentasi, Koleksi Postman, & Pengujian** (`4e0e4e1`, `9207d55`, `f6f831b`, `00b6cb0`, `f4547b9`, `820c23f`, `d42693c`, `14a44cb`, `dbed452`): Penyelarasan `docs/KONTRAK_API.md`, koleksi Postman (`docs/postman_collection.json`), unit test mandiri (`tests/run_unit_tests.php`), panduan instalasi (`docs/PANDUAN_INSTALASI.md`), matriks keterlacakan SRS v0.4 (`docs/CHECKLIST_SRS.md`), dan pembaruan `README.md`.

### 🗓️ Minggu 4 (16 Desember 2026)

- **Laporan Laba Rugi & Rincian Transaksi CSV** (`120e190`): Implementasi `LaporanController` (`GET /api/laporan` untuk penjualan, HPP rata-rata per grade, laba kotor, pengeluaran per kategori, laba/rugi bersih, stok akhir, piutang, dan utang; serta `GET /api/laporan/transaksi` untuk ekspor CSV) dan registrasi route di `public/index.php`.
- **Finalisasi Koleksi Postman & Keterlacakan SRS** (`9dc19d3`, `d10b337`, `69bc7cf`, `2e28df2`): Penambahan endpoint laporan ke `docs/postman_collection.json`, penandaan seluruh kebutuhan backend SRS v0.4 selesai 100% di `docs/CHECKLIST_SRS.md`, serta penguatan validasi edge-case pembulatan nol, boolean ID, dan password spasi.

### 🗓️ Penguatan Validasi Akhir (30 Desember 2026)

- **Validasi Duplikasi & Anomali Input** (`ccf5f95`): Penambahan pencegahan duplikat `noHp` petani (`409 DUPLICATE_NO_HP`) dan `kontak` pelanggan (`409 DUPLICATE_KONTAK`) di controller beserta partial unique index PostgreSQL (`database/indexes.sql`), proteksi overflow `NUMERIC`, penolakan tipe JSON anomali, penolakan tanggal masa depan, dan perluasan unit test menjadi 31 kasus uji (`tests/run_unit_tests.php`).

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
