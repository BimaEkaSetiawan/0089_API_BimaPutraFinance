<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Helpers\StockHelper;
use PDO;
use PDOException;

/**
 * Controller Data Produk / Grade Granola (REQ-PRD-01 sampai REQ-PRD-06).
 */
final class ProdukController
{
    public function index(Request $request): void
    {
        $search = $request->queryString('search');
        $pdo = Database::getConnection();

        $baseSql = 'SELECT
                        p.id,
                        p.nama,
                        p.satuan,
                        p.harga_beli,
                        p.harga_jual,
                        COALESCE(pb.total_beli, 0) - COALESCE(pj.total_jual, 0) AS stok
                    FROM produk p
                    LEFT JOIN (
                        SELECT produk_id, SUM(jumlah) AS total_beli
                        FROM pembelian
                        GROUP BY produk_id
                    ) pb ON pb.produk_id = p.id
                    LEFT JOIN (
                        SELECT produk_id, SUM(jumlah) AS total_jual
                        FROM penjualan
                        GROUP BY produk_id
                    ) pj ON pj.produk_id = p.id';

        if ($search !== '') {
            $stmt = $pdo->prepare($baseSql . ' WHERE p.nama ILIKE :search ORDER BY p.id ASC');
            $stmt->execute([':search' => '%' . $search . '%']);
        } else {
            $stmt = $pdo->query($baseSql . ' ORDER BY p.id ASC');
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $data = array_map([$this, 'format'], $rows);

        Response::json($data);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID produk');
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT id, nama, satuan, harga_beli, harga_jual FROM produk WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            Response::error(404, 'Data produk tidak ditemukan', 'NOT_FOUND');
        }

        $row['stok'] = StockHelper::getProductStock($pdo, $id);
        Response::json($this->format($row));
    }

    public function store(Request $request): void
    {
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        // Cek keunikan nama grade (case-insensitive)
        $dupStmt = $pdo->prepare('SELECT id FROM produk WHERE LOWER(nama) = LOWER(:nama) LIMIT 1');
        $dupStmt->execute([':nama' => $validated['nama']]);
        if ($dupStmt->fetchColumn() !== false) {
            Response::error(
                409,
                'Nama produk sudah terdaftar',
                'DUPLICATE_PRODUK',
                ['nama' => 'Nama grade sudah digunakan']
            );
        }

        $stmt = $pdo->prepare(
            'INSERT INTO produk (nama, satuan, harga_beli, harga_jual)
             VALUES (:nama, :satuan, :harga_beli, :harga_jual)
             RETURNING id, nama, satuan, harga_beli, harga_jual'
        );
        $stmt->execute([
            ':nama' => $validated['nama'],
            ':satuan' => $validated['satuan'],
            ':harga_beli' => $validated['harga_beli'],
            ':harga_jual' => $validated['harga_jual'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $row['stok'] = 0.0;

        Response::json($this->format($row), 201);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID produk');
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        $existsStmt = $pdo->prepare('SELECT id FROM produk WHERE id = :id LIMIT 1');
        $existsStmt->execute([':id' => $id]);
        if ($existsStmt->fetchColumn() === false) {
            Response::error(404, 'Data produk tidak ditemukan', 'NOT_FOUND');
        }

        $dupStmt = $pdo->prepare('SELECT id FROM produk WHERE LOWER(nama) = LOWER(:nama) AND id <> :id LIMIT 1');
        $dupStmt->execute([
            ':nama' => $validated['nama'],
            ':id' => $id,
        ]);
        if ($dupStmt->fetchColumn() !== false) {
            Response::error(
                409,
                'Nama produk sudah terdaftar',
                'DUPLICATE_PRODUK',
                ['nama' => 'Nama grade sudah digunakan']
            );
        }

        $stmt = $pdo->prepare(
            'UPDATE produk
             SET nama = :nama, satuan = :satuan, harga_beli = :harga_beli, harga_jual = :harga_jual
             WHERE id = :id
             RETURNING id, nama, satuan, harga_beli, harga_jual'
        );
        $stmt->execute([
            ':id' => $id,
            ':nama' => $validated['nama'],
            ':satuan' => $validated['satuan'],
            ':harga_beli' => $validated['harga_beli'],
            ':harga_jual' => $validated['harga_jual'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $row['stok'] = StockHelper::getProductStock($pdo, $id);

        Response::json($this->format($row));
    }

    /**
     * @param array<string, string> $params
     */
    public function destroy(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID produk');
        $pdo = Database::getConnection();

        $existsStmt = $pdo->prepare('SELECT id FROM produk WHERE id = :id LIMIT 1');
        $existsStmt->execute([':id' => $id]);
        if ($existsStmt->fetchColumn() === false) {
            Response::error(404, 'Data produk tidak ditemukan', 'NOT_FOUND');
        }

        // REQ-PRD-04: Produk yang sudah dipakai di transaksi harus ditolak penghapusannya.
        $usedStmt = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM pembelian WHERE produk_id = :id1)
                + (SELECT COUNT(*) FROM penjualan WHERE produk_id = :id2)'
        );
        $usedStmt->execute([':id1' => $id, ':id2' => $id]);
        if ((int) $usedStmt->fetchColumn() > 0) {
            Response::error(
                409,
                'Produk tidak dapat dihapus karena sudah dipakai pada transaksi',
                'DATA_IN_USE'
            );
        }

        try {
            $delStmt = $pdo->prepare('DELETE FROM produk WHERE id = :id');
            $delStmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23503') {
                Response::error(
                    409,
                    'Produk tidak dapat dihapus karena sudah dipakai pada transaksi',
                    'DATA_IN_USE'
                );
            }
            throw $e;
        }

        Response::noContent();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{nama: string, satuan: string, harga_beli: int, harga_jual: int}
     */
    private function validateInput(array $body): array
    {
        $rawNama = $body['nama'] ?? '';
        $rawSatuan = $body['satuan'] ?? 'kg';
        $rawHargaBeli = $body['hargaBeli'] ?? ($body['harga_beli'] ?? 0);
        $rawHargaJual = $body['hargaJual'] ?? ($body['harga_jual'] ?? 0);

        $errors = [];
        if (!Validator::isScalarString($rawNama)) {
            $errors['nama'] = 'Format nama produk tidak valid';
            $nama = '';
        } else {
            $nama = trim((string) $rawNama);
            if ($nama === '') {
                $errors['nama'] = 'Nama grade produk wajib diisi';
            } elseif (mb_strlen($nama) > 100) {
                $errors['nama'] = 'Nama produk maksimal 100 karakter';
            }
        }

        if (!Validator::isScalarString($rawSatuan)) {
            $errors['satuan'] = 'Format satuan tidak valid';
            $satuan = 'kg';
        } else {
            $satuan = trim((string) $rawSatuan);
            if ($satuan === '') {
                $satuan = 'kg';
            } elseif (mb_strlen($satuan) > 20) {
                $errors['satuan'] = 'Satuan maksimal 20 karakter';
            }
        }

        if (!Validator::isNumericInput($rawHargaBeli) || (float) $rawHargaBeli < 0) {
            $errors['hargaBeli'] = 'Harga beli harus berupa angka tidak negatif';
        } elseif ((float) $rawHargaBeli > Validator::MAX_MONEY) {
            $errors['hargaBeli'] = 'Harga beli melebihi batas maksimum';
        }

        if (!Validator::isNumericInput($rawHargaJual) || (float) $rawHargaJual < 0) {
            $errors['hargaJual'] = 'Harga jual harus berupa angka tidak negatif';
        } elseif ((float) $rawHargaJual > Validator::MAX_MONEY) {
            $errors['hargaJual'] = 'Harga jual melebihi batas maksimum';
        }

        if ($errors !== []) {
            Response::error(400, 'Data produk tidak valid', 'VALIDATION_ERROR', $errors);
        }

        return [
            'nama' => $nama,
            'satuan' => $satuan,
            'harga_beli' => (int) round((float) $rawHargaBeli),
            'harga_jual' => (int) round((float) $rawHargaJual),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, nama: string, satuan: string, hargaBeli: int, hargaJual: int, stok: float}
     */
    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nama' => (string) $row['nama'],
            'satuan' => (string) $row['satuan'],
            'hargaBeli' => (int) round((float) $row['harga_beli']),
            'hargaJual' => (int) round((float) $row['harga_jual']),
            'stok' => round((float) ($row['stok'] ?? 0), 2),
        ];
    }
}
