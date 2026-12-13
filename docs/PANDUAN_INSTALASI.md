# Panduan Instalasi & Pengujian Lokal

Panduan ini menjelaskan langkah menjalankan backend **API UD. Bima Putra Finance** (PHP 8 native + PostgreSQL) pada komputer Windows untuk pengembangan maupun presentasi.

## 1. Prasyarat
- **PHP 8.1+** dengan ekstensi aktif di `php.ini`:
  - `extension=pdo_pgsql`
  - `extension=pgsql`
  - `extension=mbstring`
- **PostgreSQL 15+** (lokal, port default `5432`) dan pgAdmin atau `psql`.
- **Postman** untuk menguji endpoint secara manual.

## 2. Setup Database PostgreSQL
1. Buat database baru bernama `bima_putra` lewat pgAdmin atau `psql`:
   ```sql
   CREATE DATABASE bima_putra;
   ```
2. Jalankan skema utama (7 tabel + seed 3 grade Granola: Super, Sedang, Kecil):
   ```powershell
   psql -U postgres -d bima_putra -f database/schema.sql
   ```
3. Jalankan indeks performa:
   ```powershell
   psql -U postgres -d bima_putra -f database/indexes.sql
   ```
4. *(Opsional untuk pengujian)* Isi data dummy contoh:
   ```powershell
   psql -U postgres -d bima_putra -f database/seed_dummy.sql
   ```

## 3. Konfigurasi Lingkungan (`.env`)
1. Salin `.env.example` menjadi `.env`.
2. Isi nilai `DB_PASS` sesuai password user `postgres` lokal Anda.
3. Ganti `JWT_ACCESS_SECRET` dan `JWT_REFRESH_SECRET` dengan string acak panjang.
4. Pastikan file `.env` **tidak pernah di-commit** ke Git.

## 4. Menjalankan Server API
Jalankan built-in web server PHP dari folder root proyek:
```powershell
php -S 0.0.0.0:8000 -t public
```
- Akses dari laptop: `http://localhost:8000/api`
- Akses dari Android Emulator: `http://10.0.2.2:8000/api`
- Akses dari ponsel Android fisik (Wi-Fi/hotspot sama): `http://<IP_LAPTOP>:8000/api`

## 5. Pengujian
- **Unit test logika inti** (tanpa database):
  ```powershell
  php tests/run_unit_tests.php
  ```
- **Pengujian endpoint via Postman**:
  Impor berkas `docs/postman_collection.json`, jalankan `0. Health Check`, lalu `Register Owner` → `Login Owner` (token otomatis tersimpan ke variabel koleksi), kemudian uji endpoint Data Master, Transaksi, Stok, dan Pengeluaran.
