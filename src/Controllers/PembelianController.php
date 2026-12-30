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
 * Controller Transaksi Pembelian (REQ-BLI-01 sampai REQ-BLI-08).
 */
final class PembelianController
{
    public function index(Request $request): void
    {
        $search = $request->queryString('search');
        $pdo = Database::getConnection();

        $baseSql = 'SELECT
                        pb.id,
                        pb.tanggal,
                        pb.petani_id,
                        pt.nama AS petani_nama,
                        pb.produk_id,
                        pr.nama AS produk_nama,
                        pb.jumlah,
                        pb.harga,
                        pb.total,
                        pb.status_bayar,
                        pb.foto_nota
                    FROM pembelian pb
                    JOIN petani pt ON pt.id = pb.petani_id
                    JOIN produk pr ON pr.id = pb.produk_id';

        if ($search !== '') {
            // REQ-BLI-06: Cari berdasarkan sebagian nama petani atau nama produk.
            $stmt = $pdo->prepare(
                $baseSql . ' WHERE pt.nama ILIKE :s1 OR pr.nama ILIKE :s2 ORDER BY pb.tanggal DESC, pb.id DESC'
            );
            $pattern = '%' . $search . '%';
            $stmt->execute([':s1' => $pattern, ':s2' => $pattern]);
        } else {
            $stmt = $pdo->query($baseSql . ' ORDER BY pb.tanggal DESC, pb.id DESC');
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        Response::json(array_map([$this, 'format'], $rows));
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pembelian');
        $pdo = Database::getConnection();

        $row = $this->findJoinedById($pdo, $id);
        if ($row === null) {
            Response::error(404, 'Data pembelian tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    public function store(Request $request): void
    {
        $pdo = Database::getConnection();
        $validated = $this->validateInput($pdo, $request->body);

        // REQ-BLI-02: Total dihitung otomatis di server (jumlah x harga).
        $total = (int) round($validated['jumlah'] * $validated['harga']);

        $stmt = $pdo->prepare(
            'INSERT INTO pembelian (petani_id, produk_id, tanggal, jumlah, harga, total, status_bayar, foto_nota)
             VALUES (:petani_id, :produk_id, :tanggal, :jumlah, :harga, :total, :status_bayar, :foto_nota)
             RETURNING id'
        );
        $stmt->execute([
            ':petani_id' => $validated['petani_id'],
            ':produk_id' => $validated['produk_id'],
            ':tanggal' => $validated['tanggal'],
            ':jumlah' => $validated['jumlah'],
            ':harga' => $validated['harga'],
            ':total' => $total,
            ':status_bayar' => $validated['status_bayar'],
            ':foto_nota' => $validated['foto_nota'],
        ]);

        $newId = (int) $stmt->fetchColumn();
        $row = $this->findJoinedById($pdo, $newId);

        Response::json($this->format($row), 201);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pembelian');
        $pdo = Database::getConnection();
        $validated = $this->validateInput($pdo, $request->body);

        $pdo->beginTransaction();
        try {
            $oldStmt = $pdo->prepare('SELECT id, produk_id, jumlah FROM pembelian WHERE id = :id FOR UPDATE');
            $oldStmt->execute([':id' => $id]);
            $old = $oldStmt->fetch(PDO::FETCH_ASSOC);

            if ($old === false) {
                $pdo->rollBack();
                Response::error(404, 'Data pembelian tidak ditemukan', 'NOT_FOUND');
            }

            $oldProdukId = (int) $old['produk_id'];
            $oldJumlah = (float) $old['jumlah'];
            $newProdukId = $validated['produk_id'];
            $newJumlah = $validated['jumlah'];

            // Kunci baris produk untuk mencegah race condition saat pengecekan stok
            $lockStmt = $pdo->prepare('SELECT id FROM produk WHERE id = :id FOR UPDATE');
            $lockStmt->execute([':id' => $oldProdukId]);
            if ($newProdukId !== $oldProdukId) {
                $lockStmt->execute([':id' => $newProdukId]);
            }

            // REQ-BLI-08: Tolak jika perubahan pembelian membuat stok suatu grade menjadi < 0.
            $currentOldStock = StockHelper::getProductStock($pdo, $oldProdukId);
            if ($oldProdukId === $newProdukId) {
                $projectedStock = round($currentOldStock - $oldJumlah + $newJumlah, 2);
                if ($projectedStock < 0) {
                    $pdo->rollBack();
                    $sisaStr = StockHelper::formatKg($currentOldStock);
                    Response::error(
                        422,
                        "Stok grade ini hanya tersisa {$sisaStr} kg, sudah terpakai untuk penjualan",
                        'STOK_NEGATIF'
                    );
                }
            } else {
                $projectedOldStock = round($currentOldStock - $oldJumlah, 2);
                if ($projectedOldStock < 0) {
                    $pdo->rollBack();
                    $sisaStr = StockHelper::formatKg($currentOldStock);
                    Response::error(
                        422,
                        "Stok grade sebelumnya hanya tersisa {$sisaStr} kg, sudah terpakai untuk penjualan",
                        'STOK_NEGATIF'
                    );
                }
            }

            $total = (int) round($newJumlah * $validated['harga']);

            $updStmt = $pdo->prepare(
                'UPDATE pembelian
                 SET petani_id = :petani_id,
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
                ':petani_id' => $validated['petani_id'],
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
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pembelian');
        $pdo = Database::getConnection();

        $pdo->beginTransaction();
        try {
            $oldStmt = $pdo->prepare('SELECT id, produk_id, jumlah FROM pembelian WHERE id = :id FOR UPDATE');
            $oldStmt->execute([':id' => $id]);
            $old = $oldStmt->fetch(PDO::FETCH_ASSOC);

            if ($old === false) {
                $pdo->rollBack();
                Response::error(404, 'Data pembelian tidak ditemukan', 'NOT_FOUND');
            }

            $produkId = (int) $old['produk_id'];
            $oldJumlah = (float) $old['jumlah'];

            // Kunci baris produk untuk mencegah race condition saat pengecekan stok
            $lockStmt = $pdo->prepare('SELECT id FROM produk WHERE id = :id FOR UPDATE');
            $lockStmt->execute([':id' => $produkId]);

            // REQ-BLI-08: Tolak penghapusan pembelian jika membuat stok grade menjadi negatif.
            $currentStock = StockHelper::getProductStock($pdo, $produkId);
            $projectedStock = round($currentStock - $oldJumlah, 2);
            if ($projectedStock < 0) {
                $pdo->rollBack();
                $sisaStr = StockHelper::formatKg($currentStock);
                Response::error(
                    422,
                    "Stok grade ini hanya tersisa {$sisaStr} kg, sudah terpakai untuk penjualan",
                    'STOK_NEGATIF'
                );
            }

            $delStmt = $pdo->prepare('DELETE FROM pembelian WHERE id = :id');
            $delStmt->execute([':id' => $id]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        Response::noContent();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{
     *     petani_id: int,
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
        $rawPetaniId = $body['petaniId'] ?? ($body['petani_id'] ?? null);
        $rawProdukId = $body['produkId'] ?? ($body['produk_id'] ?? null);
        $rawTanggal = Validator::cleanOptionalString($body['tanggal'] ?? null) ?? Validator::todayWib();
        $rawJumlah = $body['jumlah'] ?? null;
        $rawHarga = $body['harga'] ?? null;
        $rawStatus = (string) ($body['statusBayar'] ?? ($body['status_bayar'] ?? ''));
        $fotoNota = Validator::cleanOptionalString($body['fotoNota'] ?? ($body['foto_nota'] ?? null));

        $errors = [];

        $petaniId = is_bool($rawPetaniId) ? false : filter_var($rawPetaniId, FILTER_VALIDATE_INT);
        if ($petaniId === false || $petaniId <= 0) {
            $errors['petaniId'] = 'Petani wajib dipilih';
        }

        $produkId = is_bool($rawProdukId) ? false : filter_var($rawProdukId, FILTER_VALIDATE_INT);
        if ($produkId === false || $produkId <= 0) {
            $errors['produkId'] = 'Produk wajib dipilih';
        }

        if (!Validator::isValidDate($rawTanggal)) {
            $errors['tanggal'] = 'Format tanggal harus yyyy-MM-dd';
        } elseif (!Validator::isNotFutureDate($rawTanggal)) {
            $errors['tanggal'] = 'Tanggal pembelian tidak boleh melebihi hari ini';
        }

        if (!Validator::isNumericInput($rawJumlah) || round((float) $rawJumlah, 2) <= 0) {
            $errors['jumlah'] = 'Jumlah pembelian harus lebih dari 0 kg';
        } elseif ((float) $rawJumlah > Validator::MAX_JUMLAH) {
            $errors['jumlah'] = 'Jumlah pembelian melebihi batas maksimum';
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
            $errors['total'] = 'Total pembelian melebihi batas maksimum';
        }

        $statusDb = EnumMapper::statusBayarToDb($rawStatus);
        if ($statusDb === null) {
            $errors['statusBayar'] = 'Status bayar harus LUNAS atau BELUM_LUNAS';
        }

        if ($fotoNota !== null && mb_strlen($fotoNota) > 255) {
            $errors['fotoNota'] = 'Nama file foto nota maksimal 255 karakter';
        }

        if ($errors !== []) {
            Response::error(400, 'Data pembelian tidak valid', 'VALIDATION_ERROR', $errors);
        }

        // Pastikan petani dan produk ada di database
        $cekPetani = $pdo->prepare('SELECT id FROM petani WHERE id = :id LIMIT 1');
        $cekPetani->execute([':id' => $petaniId]);
        if ($cekPetani->fetchColumn() === false) {
            Response::error(400, 'Petani tidak ditemukan', 'VALIDATION_ERROR', ['petaniId' => 'Petani tidak ditemukan']);
        }

        $cekProduk = $pdo->prepare('SELECT id FROM produk WHERE id = :id LIMIT 1');
        $cekProduk->execute([':id' => $produkId]);
        if ($cekProduk->fetchColumn() === false) {
            Response::error(400, 'Produk tidak ditemukan', 'VALIDATION_ERROR', ['produkId' => 'Produk tidak ditemukan']);
        }

        return [
            'petani_id' => (int) $petaniId,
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
                pb.id,
                pb.tanggal,
                pb.petani_id,
                pt.nama AS petani_nama,
                pb.produk_id,
                pr.nama AS produk_nama,
                pb.jumlah,
                pb.harga,
                pb.total,
                pb.status_bayar,
                pb.foto_nota
             FROM pembelian pb
             JOIN petani pt ON pt.id = pb.petani_id
             JOIN produk pr ON pr.id = pb.produk_id
             WHERE pb.id = :id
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
            'petaniId' => (int) $row['petani_id'],
            'petaniNama' => (string) $row['petani_nama'],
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
