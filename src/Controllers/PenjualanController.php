<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Helpers\EnumMapper;
use App\Helpers\StockHelper;
use PDO;
use Throwable;

/**
 * Controller Transaksi Penjualan (REQ-JUAL-01 sampai REQ-JUAL-08).
 */
final class PenjualanController
{
    public function index(Request $request): void
    {
        $search = $request->queryString('search');
        $pdo = Database::getConnection();

        $baseSql = 'SELECT
                        pj.id,
                        pj.tanggal,
                        pj.pelanggan_id,
                        pl.nama AS pelanggan_nama,
                        pj.produk_id,
                        pr.nama AS produk_nama,
                        pj.jumlah,
                        pj.harga,
                        pj.total,
                        pj.status_bayar,
                        pj.foto_nota
                    FROM penjualan pj
                    JOIN pelanggan pl ON pl.id = pj.pelanggan_id
                    JOIN produk pr ON pr.id = pj.produk_id';

        if ($search !== '') {
            // REQ-JUAL-06: Cari berdasarkan sebagian nama pelanggan atau nama produk.
            $stmt = $pdo->prepare(
                $baseSql . ' WHERE pl.nama ILIKE :s1 OR pr.nama ILIKE :s2 ORDER BY pj.tanggal DESC, pj.id DESC'
            );
            $pattern = '%' . $search . '%';
            $stmt->execute([':s1' => $pattern, ':s2' => $pattern]);
        } else {
            $stmt = $pdo->query($baseSql . ' ORDER BY pj.tanggal DESC, pj.id DESC');
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        Response::json(array_map([$this, 'format'], $rows));
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID penjualan');
        $pdo = Database::getConnection();

        $row = $this->findJoinedById($pdo, $id);
        if ($row === null) {
            Response::error(404, 'Data penjualan tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    public function store(Request $request): void
    {
        $pdo = Database::getConnection();
        $validated = $this->validateInput($pdo, $request->body);

        $pdo->beginTransaction();
        try {
            // Kunci baris produk agar perhitungan stok aman dari race condition
            $lockStmt = $pdo->prepare('SELECT id FROM produk WHERE id = :id FOR UPDATE');
            $lockStmt->execute([':id' => $validated['produk_id']]);

            // REQ-JUAL-08 & REQ-STK-04: Tolak penjualan jika melebihi stok grade.
            $tersedia = StockHelper::getProductStock($pdo, $validated['produk_id']);
            if ($validated['jumlah'] > $tersedia) {
                $pdo->rollBack();
                $tersediaStr = StockHelper::formatKg($tersedia);
                Response::error(
                    422,
                    "Stok tidak cukup, tersedia {$tersediaStr} kg",
                    'STOK_KURANG',
                    null,
                    ['tersedia' => $tersedia]
                );
            }

            $total = (int) round($validated['jumlah'] * $validated['harga']);

            $stmt = $pdo->prepare(
                'INSERT INTO penjualan (pelanggan_id, produk_id, tanggal, jumlah, harga, total, status_bayar, foto_nota)
                 VALUES (:pelanggan_id, :produk_id, :tanggal, :jumlah, :harga, :total, :status_bayar, :foto_nota)
                 RETURNING id'
            );
            $stmt->execute([
                ':pelanggan_id' => $validated['pelanggan_id'],
                ':produk_id' => $validated['produk_id'],
                ':tanggal' => $validated['tanggal'],
                ':jumlah' => $validated['jumlah'],
                ':harga' => $validated['harga'],
                ':total' => $total,
                ':status_bayar' => $validated['status_bayar'],
                ':foto_nota' => $validated['foto_nota'],
            ]);

            $newId = (int) $stmt->fetchColumn();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $row = $this->findJoinedById($pdo, $newId);
        Response::json($this->format($row), 201);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID penjualan');
        $pdo = Database::getConnection();
        $validated = $this->validateInput($pdo, $request->body);

        $pdo->beginTransaction();
        try {
            $oldStmt = $pdo->prepare('SELECT id, produk_id, jumlah FROM penjualan WHERE id = :id FOR UPDATE');
            $oldStmt->execute([':id' => $id]);
            $old = $oldStmt->fetch(PDO::FETCH_ASSOC);

            if ($old === false) {
                $pdo->rollBack();
                Response::error(404, 'Data penjualan tidak ditemukan', 'NOT_FOUND');
            }

            $oldProdukId = (int) $old['produk_id'];
            $oldJumlah = (float) $old['jumlah'];
            $newProdukId = $validated['produk_id'];
            $newJumlah = $validated['jumlah'];

            // Kunci baris produk tujuan
            $lockStmt = $pdo->prepare('SELECT id FROM produk WHERE id = :id FOR UPDATE');
            $lockStmt->execute([':id' => $newProdukId]);

            // REQ-JUAL-08: Saat mengubah penjualan, stok tersedia dihitung tanpa jumlah penjualan itu sendiri.
            $currentStock = StockHelper::getProductStock($pdo, $newProdukId);
            $tersedia = ($oldProdukId === $newProdukId)
                ? round($currentStock + $oldJumlah, 2)
                : $currentStock;

            if ($newJumlah > $tersedia) {
                $pdo->rollBack();
                $tersediaStr = StockHelper::formatKg($tersedia);
                Response::error(
                    422,
                    "Stok tidak cukup, tersedia {$tersediaStr} kg",
                    'STOK_KURANG',
                    null,
                    ['tersedia' => $tersedia]
                );
            }

            $total = (int) round($newJumlah * $validated['harga']);

            $updStmt = $pdo->prepare(
                'UPDATE penjualan
                 SET pelanggan_id = :pelanggan_id,
                     produk_id = :produk_id,
                     tanggal = :tanggal,
                     jumlah = :jumlah,
                     harga = :harga,
                     total = :total,
                     status_bayar = :status_bayar,
                     foto_nota = :foto_nota
                 WHERE id = :id'
            );
            $updStmt->execute([
                ':id' => $id,
                ':pelanggan_id' => $validated['pelanggan_id'],
                ':produk_id' => $newProdukId,
                ':tanggal' => $validated['tanggal'],
                ':jumlah' => $newJumlah,
                ':harga' => $validated['harga'],
                ':total' => $total,
                ':status_bayar' => $validated['status_bayar'],
                ':foto_nota' => $validated['foto_nota'],
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $row = $this->findJoinedById($pdo, $id);
        Response::json($this->format($row));
    }

    /**
     * @param array<string, string> $params
     */
    public function destroy(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID penjualan');
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('DELETE FROM penjualan WHERE id = :id');
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            Response::error(404, 'Data penjualan tidak ditemukan', 'NOT_FOUND');
        }

        Response::noContent();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{
     *     pelanggan_id: int,
     *     produk_id: int,
     *     tanggal: string,
     *     jumlah: float,
     *     harga: int,
     *     status_bayar: string,
     *     foto_nota: ?string
     * }
     */
    private function validateInput(PDO $pdo, array $body): array
    {
        $rawPelangganId = $body['pelangganId'] ?? ($body['pelanggan_id'] ?? null);
        $rawProdukId = $body['produkId'] ?? ($body['produk_id'] ?? null);
        $rawTanggal = Validator::cleanOptionalString($body['tanggal'] ?? null) ?? Validator::todayWib();
        $rawJumlah = $body['jumlah'] ?? null;
        $rawHarga = $body['harga'] ?? null;
        $rawStatus = (string) ($body['statusBayar'] ?? ($body['status_bayar'] ?? ''));
        $fotoNota = Validator::cleanOptionalString($body['fotoNota'] ?? ($body['foto_nota'] ?? null));

        $errors = [];

        $pelangganId = is_bool($rawPelangganId) ? false : filter_var($rawPelangganId, FILTER_VALIDATE_INT);
        if ($pelangganId === false || $pelangganId <= 0) {
            $errors['pelangganId'] = 'Pelanggan wajib dipilih';
        }

        $produkId = is_bool($rawProdukId) ? false : filter_var($rawProdukId, FILTER_VALIDATE_INT);
        if ($produkId === false || $produkId <= 0) {
            $errors['produkId'] = 'Produk wajib dipilih';
        }

        if (!Validator::isValidDate($rawTanggal)) {
            $errors['tanggal'] = 'Format tanggal harus yyyy-MM-dd';
        } elseif (!Validator::isNotFutureDate($rawTanggal)) {
            $errors['tanggal'] = 'Tanggal penjualan tidak boleh melebihi hari ini';
        }

        if (!Validator::isNumericInput($rawJumlah) || round((float) $rawJumlah, 2) <= 0) {
            $errors['jumlah'] = 'Jumlah penjualan harus lebih dari 0 kg';
        } elseif ((float) $rawJumlah > Validator::MAX_JUMLAH) {
            $errors['jumlah'] = 'Jumlah penjualan melebihi batas maksimum';
        }

        if (!Validator::isNumericInput($rawHarga) || (float) $rawHarga < 0) {
            $errors['harga'] = 'Harga per kilogram tidak boleh negatif';
        } elseif ((float) $rawHarga > Validator::MAX_MONEY) {
            $errors['harga'] = 'Harga per kilogram melebihi batas maksimum';
        }

        if (
            !isset($errors['jumlah'], $errors['harga'])
            && round((float) $rawJumlah, 2) * (int) round((float) $rawHarga) > Validator::MAX_MONEY
        ) {
            $errors['total'] = 'Total penjualan melebihi batas maksimum';
        }

        $statusDb = EnumMapper::statusBayarToDb($rawStatus);
        if ($statusDb === null) {
            $errors['statusBayar'] = 'Status bayar harus LUNAS atau BELUM_LUNAS';
        }

        if ($fotoNota !== null && mb_strlen($fotoNota) > 255) {
            $errors['fotoNota'] = 'Nama file foto nota maksimal 255 karakter';
        }

        if ($errors !== []) {
            Response::error(400, 'Data penjualan tidak valid', 'VALIDATION_ERROR', $errors);
        }

        $cekPelanggan = $pdo->prepare('SELECT id FROM pelanggan WHERE id = :id LIMIT 1');
        $cekPelanggan->execute([':id' => $pelangganId]);
        if ($cekPelanggan->fetchColumn() === false) {
            Response::error(
                400,
                'Pelanggan tidak ditemukan',
                'VALIDATION_ERROR',
                ['pelangganId' => 'Pelanggan tidak ditemukan']
            );
        }

        $cekProduk = $pdo->prepare('SELECT id FROM produk WHERE id = :id LIMIT 1');
        $cekProduk->execute([':id' => $produkId]);
        if ($cekProduk->fetchColumn() === false) {
            Response::error(
                400,
                'Produk tidak ditemukan',
                'VALIDATION_ERROR',
                ['produkId' => 'Produk tidak ditemukan']
            );
        }

        return [
            'pelanggan_id' => (int) $pelangganId,
            'produk_id' => (int) $produkId,
            'tanggal' => $rawTanggal,
            'jumlah' => round((float) $rawJumlah, 2),
            'harga' => (int) round((float) $rawHarga),
            'status_bayar' => $statusDb,
            'foto_nota' => $fotoNota,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findJoinedById(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT
                pj.id,
                pj.tanggal,
                pj.pelanggan_id,
                pl.nama AS pelanggan_nama,
                pj.produk_id,
                pr.nama AS produk_nama,
                pj.jumlah,
                pj.harga,
                pj.total,
                pj.status_bayar,
                pj.foto_nota
             FROM penjualan pj
             JOIN pelanggan pl ON pl.id = pj.pelanggan_id
             JOIN produk pr ON pr.id = pj.produk_id
             WHERE pj.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'tanggal' => (string) $row['tanggal'],
            'pelangganId' => (int) $row['pelanggan_id'],
            'pelangganNama' => (string) $row['pelanggan_nama'],
            'produkId' => (int) $row['produk_id'],
            'produkNama' => (string) $row['produk_nama'],
            'jumlah' => round((float) $row['jumlah'], 2),
            'harga' => (int) round((float) $row['harga']),
            'total' => (int) round((float) $row['total']),
            'statusBayar' => EnumMapper::statusBayarToApi((string) $row['status_bayar']),
            'fotoNota' => $row['foto_nota'] !== null ? (string) $row['foto_nota'] : null,
        ];
    }
}
