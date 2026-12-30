-- Indeks performa PostgreSQL untuk Sistem Pencatatan Keuangan UD. Bima Putra
-- Mendukung kebutuhan performa SRS v0.4 (Bab 5.1: query transaksi & laporan cepat).

CREATE INDEX IF NOT EXISTS idx_pembelian_tanggal ON pembelian (tanggal DESC);
CREATE INDEX IF NOT EXISTS idx_pembelian_produk_id ON pembelian (produk_id);
CREATE INDEX IF NOT EXISTS idx_pembelian_petani_id ON pembelian (petani_id);
CREATE INDEX IF NOT EXISTS idx_pembelian_status_bayar ON pembelian (status_bayar);

CREATE INDEX IF NOT EXISTS idx_penjualan_tanggal ON penjualan (tanggal DESC);
CREATE INDEX IF NOT EXISTS idx_penjualan_produk_id ON penjualan (produk_id);
CREATE INDEX IF NOT EXISTS idx_penjualan_pelanggan_id ON penjualan (pelanggan_id);
CREATE INDEX IF NOT EXISTS idx_penjualan_status_bayar ON penjualan (status_bayar);

CREATE INDEX IF NOT EXISTS idx_pengeluaran_tanggal ON pengeluaran (tanggal DESC);
CREATE INDEX IF NOT EXISTS idx_pengeluaran_kategori ON pengeluaran (kategori);

-- Indeks unik parsial agar nomor HP petani dan kontak pelanggan tidak dobel (jika diisi)
CREATE UNIQUE INDEX IF NOT EXISTS uq_petani_no_hp ON petani (no_hp) WHERE no_hp IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_pelanggan_kontak ON pelanggan (kontak) WHERE kontak IS NOT NULL;
