<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Helpers\EnumMapper;
use App\Helpers\StockHelper;
use DateTimeImmutable;
use PDO;

/**
 * Controller Laporan Laba Rugi & Rincian Transaksi CSV
 * (REQ-LAP-01 sampai REQ-LAP-07, REQ-EXP-01 sampai REQ-EXP-04).
 */
final class LaporanController
{
    /** @var array<int, string> */
    private const KATEGORI_URUT = ['ANGKUT', 'KEMASAN', 'UPAH', 'LAINNYA'];

    public function index(Request $request): void
    {
        [$mulai, $akhir] = $this->resolveDateRange($request);
        $pdo = Database::getConnection();

        // 1. Total penjualan dalam periode [mulai, akhir] (REQ-LAP-07)
        $jualStmt = $pdo->prepare(
            'SELECT COALESCE(SUM(total), 0)
             FROM penjualan
             WHERE tanggal BETWEEN :mulai AND :akhir'
        );
        $jualStmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);
        $totalPenjualan = (int) round((float) $jualStmt->fetchColumn());

        // 2. Hitung HPP rata-rata per grade (REQ-LAP-03)
        // Harga beli rata-rata = total biaya pembelian / total kg dibeli dari awal pencatatan s.d. tanggal akhir.
        $soldPerGradeStmt = $pdo->prepare(
            'SELECT pj.produk_id, pr.nama, SUM(pj.jumlah) AS kg_terjual
             FROM penjualan pj
             JOIN produk pr ON pr.id = pj.produk_id
             WHERE pj.tanggal BETWEEN :mulai AND :akhir
             GROUP BY pj.produk_id, pr.nama
             ORDER BY pj.produk_id ASC'
        );
        $soldPerGradeStmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);
        $soldGrades = $soldPerGradeStmt->fetchAll(PDO::FETCH_ASSOC);

        $avgCostStmt = $pdo->prepare(
            'SELECT
                produk_id,
                COALESCE(SUM(total), 0) AS total_biaya,
                COALESCE(SUM(jumlah), 0) AS total_kg
             FROM pembelian
             WHERE tanggal <= :akhir
             GROUP BY produk_id'
        );
        $avgCostStmt->execute([':akhir' => $akhir]);

        /** @var array<int, array{total_biaya: float, total_kg: float}> $costMap */
        $costMap = [];
        foreach ($avgCostStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $costMap[(int) $row['produk_id']] = [
                'total_biaya' => (float) $row['total_biaya'],
                'total_kg' => (float) $row['total_kg'],
            ];
        }

        $hppFloat = 0.0;
        $gradeTanpaPembelian = [];

        foreach ($soldGrades as $grade) {
            $produkId = (int) $grade['produk_id'];
            $kgTerjual = (float) $grade['kg_terjual'];
            $costInfo = $costMap[$produkId] ?? null;

            if ($costInfo === null || $costInfo['total_kg'] <= 0.0) {
                $gradeTanpaPembelian[] = (string) $grade['nama'];
                continue;
            }

            $hargaBeliRata = $costInfo['total_biaya'] / $costInfo['total_kg'];
            $hppFloat += $kgTerjual * $hargaBeliRata;
        }

        $hpp = (int) round($hppFloat);
        $labaKotor = $totalPenjualan - $hpp;

        // 3. Pengeluaran operasional dalam periode [mulai, akhir] beserta rincian per kategori
        $klrStmt = $pdo->prepare(
            'SELECT kategori, COALESCE(SUM(nominal), 0) AS total
             FROM pengeluaran
             WHERE tanggal BETWEEN :mulai AND :akhir
             GROUP BY kategori'
        );
        $klrStmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);

        $kategoriMap = [];
        foreach (self::KATEGORI_URUT as $kat) {
            $kategoriMap[$kat] = 0;
        }

        $pengeluaranTotal = 0;
        foreach ($klrStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $katApi = EnumMapper::kategoriToApi((string) $row['kategori']);
            $nilai = (int) round((float) $row['total']);
            $kategoriMap[$katApi] = ($kategoriMap[$katApi] ?? 0) + $nilai;
            $pengeluaranTotal += $nilai;
        }

        $pengeluaranPerKategori = [];
        foreach ($kategoriMap as $kat => $total) {
            $pengeluaranPerKategori[] = [
                'kategori' => $kat,
                'total' => $total,
            ];
        }

        // 4. Laba/rugi bersih (REQ-LAP-04)
        $labaBersih = $labaKotor - $pengeluaranTotal;

        // 5. Stok akhir tiap grade pada tanggal akhir periode (REQ-LAP-05)
        $stokAkhir = StockHelper::getAllStocks($pdo, $akhir);

        // 6. Piutang & Utang akumulasi sampai tanggal akhir periode (REQ-LAP-06)
        $piutangStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(total), 0)
             FROM penjualan
             WHERE status_bayar = 'Belum Lunas' AND tanggal <= :akhir"
        );
        $piutangStmt->execute([':akhir' => $akhir]);
        $piutang = (int) round((float) $piutangStmt->fetchColumn());

        $utangStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(total), 0)
             FROM pembelian
             WHERE status_bayar = 'Belum Lunas' AND tanggal <= :akhir"
        );
        $utangStmt->execute([':akhir' => $akhir]);
        $utang = (int) round((float) $utangStmt->fetchColumn());

        $catatan = null;
        if ($gradeTanpaPembelian !== []) {
            $daftar = implode(', ', $gradeTanpaPembelian);
            $catatan = "Grade berikut belum memiliki data pembelian sampai {$akhir}, sehingga HPP dihitung 0: {$daftar}.";
        }

        Response::json([
            'penjualan' => $totalPenjualan,
            'hpp' => $hpp,
            'labaKotor' => $labaKotor,
            'pengeluaranTotal' => $pengeluaranTotal,
            'pengeluaranPerKategori' => $pengeluaranPerKategori,
            'labaBersih' => $labaBersih,
            'stokAkhir' => $stokAkhir,
            'piutang' => $piutang,
            'utang' => $utang,
            'catatan' => $catatan,
        ]);
    }

    /**
     * Daftar rincian transaksi dalam periode untuk ekspor CSV di aplikasi Android (REQ-EXP-02).
     */
    public function transaksi(Request $request): void
    {
        [$mulai, $akhir] = $this->resolveDateRange($request);
        $pdo = Database::getConnection();

        $rows = [];

        // Pembelian dalam periode
        $pbStmt = $pdo->prepare(
            'SELECT pb.id, pb.tanggal, pt.nama AS pihak, pr.nama AS produk, pb.jumlah, pb.harga, pb.total, pb.status_bayar
             FROM pembelian pb
             JOIN petani pt ON pt.id = pb.petani_id
             JOIN produk pr ON pr.id = pb.produk_id
             WHERE pb.tanggal BETWEEN :mulai AND :akhir
             ORDER BY pb.tanggal ASC, pb.id ASC'
        );
        $pbStmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);
        foreach ($pbStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = [
                'tanggal' => (string) $r['tanggal'],
                'jenis' => 'PEMBELIAN',
                'pihak' => (string) $r['pihak'],
                'produk' => (string) $r['produk'],
                'jumlah' => round((float) $r['jumlah'], 2),
                'harga' => (int) round((float) $r['harga']),
                'total' => (int) round((float) $r['total']),
                'statusBayar' => EnumMapper::statusBayarToApi((string) $r['status_bayar']),
            ];
        }

        // Penjualan dalam periode
        $pjStmt = $pdo->prepare(
            'SELECT pj.id, pj.tanggal, pl.nama AS pihak, pr.nama AS produk, pj.jumlah, pj.harga, pj.total, pj.status_bayar
             FROM penjualan pj
             JOIN pelanggan pl ON pl.id = pj.pelanggan_id
             JOIN produk pr ON pr.id = pj.produk_id
             WHERE pj.tanggal BETWEEN :mulai AND :akhir
             ORDER BY pj.tanggal ASC, pj.id ASC'
        );
        $pjStmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);
        foreach ($pjStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = [
                'tanggal' => (string) $r['tanggal'],
                'jenis' => 'PENJUALAN',
                'pihak' => (string) $r['pihak'],
                'produk' => (string) $r['produk'],
                'jumlah' => round((float) $r['jumlah'], 2),
                'harga' => (int) round((float) $r['harga']),
                'total' => (int) round((float) $r['total']),
                'statusBayar' => EnumMapper::statusBayarToApi((string) $r['status_bayar']),
            ];
        }

        // Pengeluaran dalam periode (pihak berisi kategori, produk kosong sesuai KONTRAK_API.md)
        $klrStmt = $pdo->prepare(
            'SELECT id, tanggal, kategori, nominal
             FROM pengeluaran
             WHERE tanggal BETWEEN :mulai AND :akhir
             ORDER BY tanggal ASC, id ASC'
        );
        $klrStmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);
        foreach ($klrStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = [
                'tanggal' => (string) $r['tanggal'],
                'jenis' => 'PENGELUARAN',
                'pihak' => EnumMapper::kategoriToApi((string) $r['kategori']),
                'produk' => '',
                'jumlah' => null,
                'harga' => null,
                'total' => (int) round((float) $r['nominal']),
                'statusBayar' => '',
            ];
        }

        // Urutkan kronologis berdasarkan tanggal ASC lalu jenis
        usort($rows, static function (array $a, array $b): int {
            $cmpDate = strcmp($a['tanggal'], $b['tanggal']);
            if ($cmpDate !== 0) {
                return $cmpDate;
            }
            return strcmp($a['jenis'], $b['jenis']);
        });

        Response::json($rows);
    }

    /**
     * Validasi dan resolusi parameter mulai & akhir (default bulan berjalan WIB).
     *
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(Request $request): array
    {
        $now = new DateTimeImmutable('now');
        $defaultMulai = $now->format('Y-m-01');
        $defaultAkhir = $now->format('Y-m-t');

        $mulai = $request->queryString('mulai', $defaultMulai);
        $akhir = $request->queryString('akhir', $defaultAkhir);

        if ($mulai === '') {
            $mulai = $defaultMulai;
        }
        if ($akhir === '') {
            $akhir = $defaultAkhir;
        }

        $errors = [];
        if (!Validator::isValidDate($mulai)) {
            $errors['mulai'] = 'Format tanggal mulai harus yyyy-MM-dd';
        }
        if (!Validator::isValidDate($akhir)) {
            $errors['akhir'] = 'Format tanggal akhir harus yyyy-MM-dd';
        }

        if ($errors === [] && $akhir < $mulai) {
            $errors['akhir'] = 'Tanggal akhir tidak boleh sebelum tanggal mulai';
        }

        if ($errors !== []) {
            Response::error(400, 'Rentang tanggal laporan tidak valid', 'VALIDATION_ERROR', $errors);
        }

        return [$mulai, $akhir];
    }
}
