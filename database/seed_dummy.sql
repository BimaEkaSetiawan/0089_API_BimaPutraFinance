-- Data dummy contoh untuk pengujian lokal endpoint API UD. Bima Putra
-- Jalankan setelah database/schema.sql.

INSERT INTO petani (nama, alamat, no_hp, catatan) VALUES
    ('Pak Slamet', 'Dieng Kulon, Banjarnegara', '081234567890', 'Pemasok utama grade Super'),
    ('Bu Suti', 'Kejajar, Wonosobo', '081345678901', 'Panen rutin tiap awal minggu'),
    ('Pak Darman', 'Batur, Banjarnegara', '082198765432', 'Kualitas Granola Sedang & Kecil');

INSERT INTO pelanggan (nama, lokasi, kontak, jenis) VALUES
    ('Pasar Induk Kramat Jati', 'Jakarta Timur', '081299887766', 'Pasar Induk'),
    ('Lapak Pak Hendra', 'Pasar Johar, Semarang', '085611223344', 'Grosir'),
    ('UD. Sumber Tani', 'Pasar Giwangan, Yogyakarta', '087755443322', 'Distributor');

-- Pembelian contoh (menambah stok Super: 1500 kg, Sedang: 1000 kg, Kecil: 500 kg)
INSERT INTO pembelian (petani_id, produk_id, tanggal, jumlah, harga, total, status_bayar, foto_nota)
SELECT
    (SELECT id FROM petani WHERE nama = 'Pak Slamet' LIMIT 1),
    (SELECT id FROM produk WHERE nama = 'Super' LIMIT 1),
    CURRENT_DATE - INTERVAL '5 days',
    1500.00, 9000.00, 13500000.00, 'Lunas', NULL;

INSERT INTO pembelian (petani_id, produk_id, tanggal, jumlah, harga, total, status_bayar, foto_nota)
SELECT
    (SELECT id FROM petani WHERE nama = 'Bu Suti' LIMIT 1),
    (SELECT id FROM produk WHERE nama = 'Sedang' LIMIT 1),
    CURRENT_DATE - INTERVAL '4 days',
    1000.00, 7500.00, 7500000.00, 'Belum Lunas', NULL;

INSERT INTO pembelian (petani_id, produk_id, tanggal, jumlah, harga, total, status_bayar, foto_nota)
SELECT
    (SELECT id FROM petani WHERE nama = 'Pak Darman' LIMIT 1),
    (SELECT id FROM produk WHERE nama = 'Kecil' LIMIT 1),
    CURRENT_DATE - INTERVAL '3 days',
    500.00, 5500.00, 2750000.00, 'Lunas', NULL;

-- Penjualan contoh (mengurangi stok Super: 600 kg -> sisa 900 kg, Sedang: 400 kg -> sisa 600 kg)
INSERT INTO penjualan (pelanggan_id, produk_id, tanggal, jumlah, harga, total, status_bayar, foto_nota)
SELECT
    (SELECT id FROM pelanggan WHERE nama = 'Pasar Induk Kramat Jati' LIMIT 1),
    (SELECT id FROM produk WHERE nama = 'Super' LIMIT 1),
    CURRENT_DATE - INTERVAL '2 days',
    600.00, 11500.00, 6900000.00, 'Lunas', NULL;

INSERT INTO penjualan (pelanggan_id, produk_id, tanggal, jumlah, harga, total, status_bayar, foto_nota)
SELECT
    (SELECT id FROM pelanggan WHERE nama = 'Lapak Pak Hendra' LIMIT 1),
    (SELECT id FROM produk WHERE nama = 'Sedang' LIMIT 1),
    CURRENT_DATE - INTERVAL '1 day',
    400.00, 9500.00, 3800000.00, 'Belum Lunas', NULL;

-- Pengeluaran operasional contoh
INSERT INTO pengeluaran (tanggal, kategori, nominal, keterangan) VALUES
    (CURRENT_DATE - INTERVAL '3 days', 'Angkut', 650000.00, 'Sewa truk angkut dari Dieng'),
    (CURRENT_DATE - INTERVAL '2 days', 'Kemasan', 250000.00, 'Beli karung jaring 50 kg'),
    (CURRENT_DATE - INTERVAL '1 day', 'Upah', 300000.00, 'Upah sortir dan muat barang');
