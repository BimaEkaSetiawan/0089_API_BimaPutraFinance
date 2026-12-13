<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use PDO;
use PDOException;

/**
 * Controller Data Pelanggan/Pasar (REQ-PLG-01 sampai REQ-PLG-06).
 */
final class PelangganController
{
    public function index(Request $request): void
    {
        $search = $request->queryString('search');
        $pdo = Database::getConnection();

        if ($search !== '') {
            // REQ-PLG-05: Cari berdasarkan sebagian nama atau lokasi (case-insensitive).
            $stmt = $pdo->prepare(
                'SELECT id, nama, lokasi, kontak, jenis
                 FROM pelanggan
                 WHERE nama ILIKE :search1 OR COALESCE(lokasi, \'\') ILIKE :search2
                 ORDER BY nama ASC, id ASC'
            );
            $pattern = '%' . $search . '%';
            $stmt->execute([
                ':search1' => $pattern,
                ':search2' => $pattern,
            ]);
        } else {
            $stmt = $pdo->query(
                'SELECT id, nama, lokasi, kontak, jenis
                 FROM pelanggan
                 ORDER BY nama ASC, id ASC'
            );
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
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pelanggan');
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT id, nama, lokasi, kontak, jenis FROM pelanggan WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            Response::error(404, 'Data pelanggan tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    public function store(Request $request): void
    {
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'INSERT INTO pelanggan (nama, lokasi, kontak, jenis)
             VALUES (:nama, :lokasi, :kontak, :jenis)
             RETURNING id, nama, lokasi, kontak, jenis'
        );
        $stmt->execute([
            ':nama' => $validated['nama'],
            ':lokasi' => $validated['lokasi'],
            ':kontak' => $validated['kontak'],
            ':jenis' => $validated['jenis'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        Response::json($this->format($row), 201);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pelanggan');
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'UPDATE pelanggan
             SET nama = :nama, lokasi = :lokasi, kontak = :kontak, jenis = :jenis
             WHERE id = :id
             RETURNING id, nama, lokasi, kontak, jenis'
        );
        $stmt->execute([
            ':id' => $id,
            ':nama' => $validated['nama'],
            ':lokasi' => $validated['lokasi'],
            ':kontak' => $validated['kontak'],
            ':jenis' => $validated['jenis'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            Response::error(404, 'Data pelanggan tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    /**
     * @param array<string, string> $params
     */
    public function destroy(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pelanggan');
        $pdo = Database::getConnection();

        $existsStmt = $pdo->prepare('SELECT id FROM pelanggan WHERE id = :id LIMIT 1');
        $existsStmt->execute([':id' => $id]);
        if ($existsStmt->fetchColumn() === false) {
            Response::error(404, 'Data pelanggan tidak ditemukan', 'NOT_FOUND');
        }

        // REQ-PLG-04: Tolak penghapusan jika pelanggan sudah punya penjualan.
        $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM penjualan WHERE pelanggan_id = :id');
        $usedStmt->execute([':id' => $id]);
        if ((int) $usedStmt->fetchColumn() > 0) {
            Response::error(
                409,
                'Pelanggan tidak dapat dihapus karena sudah dipakai pada transaksi penjualan',
                'DATA_IN_USE'
            );
        }

        try {
            $delStmt = $pdo->prepare('DELETE FROM pelanggan WHERE id = :id');
            $delStmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23503') {
                Response::error(
                    409,
                    'Pelanggan tidak dapat dihapus karena sudah dipakai pada transaksi penjualan',
                    'DATA_IN_USE'
                );
            }
            throw $e;
        }

        Response::noContent();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{nama: string, lokasi: ?string, kontak: ?string, jenis: ?string}
     */
    private function validateInput(array $body): array
    {
        $nama = trim((string) ($body['nama'] ?? ''));
        $lokasi = Validator::cleanOptionalString($body['lokasi'] ?? null);
        $kontak = Validator::cleanOptionalString($body['kontak'] ?? null);
        $jenis = Validator::cleanOptionalString($body['jenis'] ?? null);

        $errors = [];
        if ($nama === '') {
            $errors['nama'] = 'Nama pelanggan wajib diisi';
        } elseif (mb_strlen($nama) > 150) {
            $errors['nama'] = 'Nama pelanggan maksimal 150 karakter';
        }

        if ($lokasi !== null && mb_strlen($lokasi) > 255) {
            $errors['lokasi'] = 'Lokasi maksimal 255 karakter';
        }

        // REQ-PLG-06: Kontak, bila diisi, hanya boleh angka sepanjang 11 sampai 12 digit.
        if (!Validator::isValidPhone($kontak)) {
            $errors['kontak'] = 'Kontak harus berupa angka sepanjang 11 sampai 12 digit';
        }

        if ($jenis !== null && mb_strlen($jenis) > 50) {
            $errors['jenis'] = 'Jenis maksimal 50 karakter';
        }

        if ($errors !== []) {
            Response::error(400, 'Data pelanggan tidak valid', 'VALIDATION_ERROR', $errors);
        }

        return [
            'nama' => $nama,
            'lokasi' => $lokasi,
            'kontak' => $kontak,
            'jenis' => $jenis,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, nama: string, lokasi: ?string, kontak: ?string, jenis: ?string}
     */
    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nama' => (string) $row['nama'],
            'lokasi' => $row['lokasi'] !== null ? (string) $row['lokasi'] : null,
            'kontak' => $row['kontak'] !== null ? (string) $row['kontak'] : null,
            'jenis' => $row['jenis'] !== null ? (string) $row['jenis'] : null,
        ];
    }
}
