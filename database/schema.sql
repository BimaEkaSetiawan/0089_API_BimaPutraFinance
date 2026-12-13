-- Skema Database PostgreSQL: Sistem Pencatatan Keuangan pada UD. Bima Putra (SRS v0.3)
-- 7 tabel sesuai ERD (Lampiran B SRS v0.3). Stok tidak disimpan sebagai kolom (REQ-STK-01).

CREATE TABLE users (
    id BIGSERIAL PRIMARY KEY,
    nama VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(30) NOT NULL DEFAULT 'Owner'
);

CREATE TABLE petani (
    id BIGSERIAL PRIMARY KEY,
    nama VARCHAR(150) NOT NULL,
    alamat VARCHAR(255),
    no_hp VARCHAR(15),
    catatan TEXT
);

CREATE TABLE pelanggan (
    id BIGSERIAL PRIMARY KEY,
    nama VARCHAR(150) NOT NULL,
    lokasi VARCHAR(255),
    kontak VARCHAR(15),
    jenis VARCHAR(50)
);

CREATE TABLE produk (
    id BIGSERIAL PRIMARY KEY,
    nama VARCHAR(100) NOT NULL UNIQUE,
    satuan VARCHAR(20) NOT NULL DEFAULT 'kg',
    harga_beli NUMERIC(15, 2) NOT NULL DEFAULT 0 CHECK (harga_beli >= 0),
    harga_jual NUMERIC(15, 2) NOT NULL DEFAULT 0 CHECK (harga_jual >= 0)
);

CREATE TABLE pembelian (
    id BIGSERIAL PRIMARY KEY,
    petani_id BIGINT NOT NULL REFERENCES petani(id) ON DELETE RESTRICT,
    produk_id BIGINT NOT NULL REFERENCES produk(id) ON DELETE RESTRICT,
    tanggal DATE NOT NULL DEFAULT CURRENT_DATE,
    jumlah NUMERIC(12, 2) NOT NULL CHECK (jumlah > 0),
    harga NUMERIC(15, 2) NOT NULL CHECK (harga >= 0),
    total NUMERIC(15, 2) NOT NULL CHECK (total >= 0),
    status_bayar VARCHAR(20) NOT NULL CHECK (status_bayar IN ('Lunas', 'Belum Lunas')),
    foto_nota VARCHAR(255)
);

CREATE TABLE penjualan (
    id BIGSERIAL PRIMARY KEY,
    pelanggan_id BIGINT NOT NULL REFERENCES pelanggan(id) ON DELETE RESTRICT,
    produk_id BIGINT NOT NULL REFERENCES produk(id) ON DELETE RESTRICT,
    tanggal DATE NOT NULL DEFAULT CURRENT_DATE,
    jumlah NUMERIC(12, 2) NOT NULL CHECK (jumlah > 0),
    harga NUMERIC(15, 2) NOT NULL CHECK (harga >= 0),
    total NUMERIC(15, 2) NOT NULL CHECK (total >= 0),
    status_bayar VARCHAR(20) NOT NULL CHECK (status_bayar IN ('Lunas', 'Belum Lunas')),
    foto_nota VARCHAR(255)
);

CREATE TABLE pengeluaran (
    id BIGSERIAL PRIMARY KEY,
    tanggal DATE NOT NULL DEFAULT CURRENT_DATE,
    kategori VARCHAR(50) NOT NULL CHECK (kategori IN ('Angkut', 'Kemasan', 'Upah', 'Lainnya')),
    nominal NUMERIC(15, 2) NOT NULL CHECK (nominal > 0),
    keterangan VARCHAR(255)
);

-- Seed awal 3 grade kentang Granola sesuai SRS
INSERT INTO produk (nama, satuan, harga_beli, harga_jual) VALUES
    ('Super', 'kg', 0, 0),
    ('Sedang', 'kg', 0, 0),
    ('Kecil', 'kg', 0, 0)
ON CONFLICT (nama) DO NOTHING;
