# Matriks Keterlacakan Kebutuhan SRS v0.4 (Final)

Dokumen ini memetakan seluruh kebutuhan fungsional backend pada **SRS v0.4** terhadap implementasi di repositori `0089_API_BimaPutraFinance`.

| ID Kebutuhan | Ringkasan Aturan | Implementasi Backend | Status |
|---|---|---|---|
| REQ-AUTH-01..02 | Registrasi sekali untuk akun Owner pertama, tolak `403` jika sudah ada | `AuthController::register` | ✅ |
| REQ-AUTH-03..05 | Login JWT access (15 menit) & refresh (7 hari), hash password satu arah | `AuthController::login`, `AuthController::refresh`, `Jwt` | ✅ |
| REQ-AUTH-06 | Semua endpoint terproteksi wajib Bearer token valid (`401`) | `AuthMiddleware::requireAuth` | ✅ |
| REQ-AUTH-08 | Validasi input kosong, format email, password min. 8 karakter | `AuthController` | ✅ |
| REQ-PTN-01..06 | CRUDS Petani, validasi `noHp` 11–12 digit, tolak hapus `409` | `PetaniController` | ✅ |
| REQ-PLG-01..06 | CRUDS Pelanggan/Pasar, search nama/lokasi, validasi `kontak` 11–12 digit, tolak hapus `409` | `PelangganController` | ✅ |
| REQ-PRD-01..06 | CRUDS Produk grade Granola, nama unik, stok dinamis, tolak hapus `409` | `ProdukController`, `StockHelper` | ✅ |
| REQ-BLI-01..08 | CRUDS Pembelian, total otomatis, tolak ubah/hapus jika stok < 0 (`422 STOK_NEGATIF`) | `PembelianController` | ✅ |
| REQ-JUAL-01..08 | CRUDS Penjualan, total otomatis, tolak jika melebihi stok (`422 STOK_KURANG`) | `PenjualanController` | ✅ |
| REQ-STK-01..04 | Stok otomatis per grade (`SUM pembelian - SUM penjualan`), non-negatif | `StokController`, `StockHelper` | ✅ |
| REQ-KLR-01..06 | CRUD Pengeluaran operasional, kategori tetap, nominal > 0 | `PengeluaranController`, `EnumMapper` | ✅ |
| REQ-LAP-01..07 | Laporan Laba Rugi (HPP rata-rata, stok akhir, piutang, utang) | `LaporanController::index`, `StockHelper` | ✅ |
| REQ-EXP-01..04 | Endpoint rincian transaksi periode untuk ekspor CSV | `LaporanController::transaksi` | ✅ |
