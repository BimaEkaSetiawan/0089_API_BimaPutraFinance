# Kontrak API (draf)

Ini draf kesepakatan antara aplikasi dan backend. Nama endpoint di SRS masih TBD, jadi berkas ini yang dipakai sampai backend dibuat. Bila backend berbeda, ubah berkas ini lebih dulu, lalu sesuaikan aplikasi.

- Base URL: `{BASE_URL}/api` (HTTPS di produksi).
- Format: JSON. Semua endpoint selain `/auth/register`, `/auth/login`, `/auth/refresh` memakai header `Authorization: Bearer <accessToken>`.
- Tanpa token valid, server membalas 401.
- Tanggal: `yyyy-MM-dd`. Jumlah (kg): angka desimal. Harga dan total: bilangan bulat Rupiah.
- Total dihitung server (jumlah x harga). Aplikasi hanya menampilkan pratinjau.

## Format error

```json
{ "message": "Pesan untuk pengguna", "code": "KODE_OPSIONAL", "errors": { "namaField": "pesan" } }
```

| Status | Arti |
|---|---|
| 400 | validasi gagal (lihat `errors`) |
| 401 | token tidak ada, salah, atau kedaluwarsa |
| 403 | registrasi ditolak karena akun Owner sudah ada |
| 404 | data tidak ditemukan |
| 409 | konflik: data masih dipakai |
| 422 | ditolak karena aturan stok (lihat `code`) |

## Autentikasi

| Metode | Path | Body | Respons |
|---|---|---|---|
| POST | `/auth/register` | `{nama, email, password}` | 201 `{user}`; 403 bila sudah ada akun |
| POST | `/auth/login` | `{email, password}` | 200 `{accessToken, refreshToken, user}` |
| POST | `/auth/refresh` | `{refreshToken}` | 200 `{accessToken, refreshToken}` |
| GET | `/auth/me` | _(Bearer token)_ | 200 `{user}` untuk verifikasi sesi aktif |
| GET | `/health` | _(tanpa token)_ | 200 `{status, service, timezone}` |

`user` = `{id, nama, email, role}`.

## Data master

Pola sama untuk `/petani`, `/pelanggan`, `/produk`:

| Metode | Path | Keterangan |
|---|---|---|
| GET | `/petani?search=` | daftar (tanpa paginasi), `search` opsional |
| GET | `/petani/{id}` | detail |
| POST | `/petani` | buat, 201 |
| PUT | `/petani/{id}` | ubah |
| DELETE | `/petani/{id}` | hapus, 204; 409 bila sudah dipakai transaksi |

Bentuk data:

- Petani: `{id, nama, alamat, noHp, catatan}`
- Pelanggan: `{id, nama, lokasi, kontak, jenis}` (search mencocokkan nama atau lokasi)
- Produk: `{id, nama, satuan, hargaBeli, hargaJual, stok}` (`stok` hanya dibaca, dihitung server)

## Transaksi

`/pembelian` dan `/penjualan` memakai pola yang sama (GET daftar dengan `?search=`, GET detail, POST, PUT, DELETE).

- Pembelian: `{id, tanggal, petaniId, petaniNama, produkId, produkNama, jumlah, harga, total, statusBayar, fotoNota}`
- Penjualan: `{id, tanggal, pelangganId, pelangganNama, produkId, produkNama, jumlah, harga, total, statusBayar, fotoNota}`
- Body POST dan PUT: tanpa `id`, `...Nama`, dan `total`.
- `statusBayar`: `"LUNAS"` atau `"BELUM_LUNAS"`.
- `fotoNota`: nama file lokal di perangkat, boleh null.

Aturan stok (stok tidak boleh negatif, tanpa konfirmasi):

- Penjualan (tambah atau ubah) yang melebihi stok grade: server membalas 422 dengan `{"code":"STOK_KURANG","message":"Stok tidak cukup, tersedia 1200 kg","tersedia":1200.0}`. Saat ubah, `tersedia` dihitung tanpa jumlah penjualan itu sendiri.
- Mengubah atau menghapus pembelian yang membuat stok kurang dari 0: server membalas 422 dengan `code` `STOK_NEGATIF`.

## Pengeluaran

`/pengeluaran`: GET daftar, GET detail, POST, PUT, DELETE.
Bentuk data: `{id, tanggal, kategori, nominal, keterangan}`. `kategori`: `"ANGKUT"`, `"KEMASAN"`, `"UPAH"`, `"LAINNYA"`.

## Stok dan laporan

`GET /stok` membalas `{total, items:[{produkId, nama, stok}]}`.

`GET /laporan?mulai=yyyy-MM-dd&akhir=yyyy-MM-dd` membalas:

```json
{
  "penjualan": 0, "hpp": 0, "labaKotor": 0,
  "pengeluaranTotal": 0,
  "pengeluaranPerKategori": [{"kategori": "ANGKUT", "total": 0}],
  "labaBersih": 0,
  "stokAkhir": [{"produkId": 1, "nama": "Granola Super", "stok": 0}],
  "piutang": 0, "utang": 0,
  "catatan": null
}
```

`GET /laporan/transaksi?mulai=...&akhir=...` membalas daftar baris untuk CSV:
`[{tanggal, jenis, pihak, produk, jumlah, harga, total, statusBayar}]`, dengan `jenis` = `PEMBELIAN`, `PENJUALAN`, atau `PENGELUARAN`. Untuk pengeluaran, `pihak` berisi kategori dan `produk` kosong.
