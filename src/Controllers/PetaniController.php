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
 * Controller Data Petani (REQ-PTN-01 sampai REQ-PTN-06).
 */
final class PetaniController
{
    public function index(Request $request): void
    {
        $search = $request->queryString('search');
        $pdo = Database::getConnection();

        if ($search !== '') {
            $stmt = $pdo->prepare(
                'SELECT id, nama, alamat, no_hp, catatan
                 FROM petani
                 WHERE nama ILIKE :search
                 ORDER BY nama ASC, id ASC'
            );
            $stmt->execute([':search' => '%' . $search . '%']);
        } else {
            $stmt = $pdo->query(
                'SELECT id, nama, alamat, no_hp, catatan
                 FROM petani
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
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID petani');
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT id, nama, alamat, no_hp, catatan FROM petani WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            Response::error(404, 'Data petani tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    public function store(Request $request): void
    {
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        if ($validated['no_hp'] !== null) {
            $dupStmt = $pdo->prepare('SELECT id FROM petani WHERE no_hp = :no_hp LIMIT 1');
            $dupStmt->execute([':no_hp' => $validated['no_hp']]);
            if ($dupStmt->fetchColumn() !== false) {
                Response::error(
                    409,
                    'Nomor HP sudah terdaftar pada petani lain',
                    'DUPLICATE_NO_HP',
                    ['noHp' => 'Nomor HP sudah digunakan oleh petani lain']
                );
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO petani (nama, alamat, no_hp, catatan)
             VALUES (:nama, :alamat, :no_hp, :catatan)
             RETURNING id, nama, alamat, no_hp, catatan'
        );
        $stmt->execute([
            ':nama' => $validated['nama'],
            ':alamat' => $validated['alamat'],
            ':no_hp' => $validated['no_hp'],
            ':catatan' => $validated['catatan'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        Response::json($this->format($row), 201);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID petani');
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        $existsStmt = $pdo->prepare('SELECT id FROM petani WHERE id = :id LIMIT 1');
        $existsStmt->execute([':id' => $id]);
        if ($existsStmt->fetchColumn() === false) {
            Response::error(404, 'Data petani tidak ditemukan', 'NOT_FOUND');
        }

        if ($validated['no_hp'] !== null) {
            $dupStmt = $pdo->prepare('SELECT id FROM petani WHERE no_hp = :no_hp AND id <> :id LIMIT 1');
            $dupStmt->execute([
                ':no_hp' => $validated['no_hp'],
                ':id' => $id,
            ]);
            if ($dupStmt->fetchColumn() !== false) {
                Response::error(
                    409,
                    'Nomor HP sudah terdaftar pada petani lain',
                    'DUPLICATE_NO_HP',
                    ['noHp' => 'Nomor HP sudah digunakan oleh petani lain']
                );
            }
        }

        $stmt = $pdo->prepare(
            'UPDATE petani
             SET nama = :nama, alamat = :alamat, no_hp = :no_hp, catatan = :catatan
             WHERE id = :id
             RETURNING id, nama, alamat, no_hp, catatan'
        );
        $stmt->execute([
            ':id' => $id,
            ':nama' => $validated['nama'],
            ':alamat' => $validated['alamat'],
            ':no_hp' => $validated['no_hp'],
            ':catatan' => $validated['catatan'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            Response::error(404, 'Data petani tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    /**
     * @param array<string, string> $params
     */
    public function destroy(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID petani');
        $pdo = Database::getConnection();

        $existsStmt = $pdo->prepare('SELECT id FROM petani WHERE id = :id LIMIT 1');
        $existsStmt->execute([':id' => $id]);
        if ($existsStmt->fetchColumn() === false) {
            Response::error(404, 'Data petani tidak ditemukan', 'NOT_FOUND');
        }

        // REQ-PTN-04: Tolak penghapusan jika petani sudah punya transaksi pembelian.
        $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM pembelian WHERE petani_id = :id');
        $usedStmt->execute([':id' => $id]);
        if ((int) $usedStmt->fetchColumn() > 0) {
            Response::error(
                409,
                'Petani tidak dapat dihapus karena sudah dipakai pada transaksi pembelian',
                'DATA_IN_USE'
            );
        }

        try {
            $delStmt = $pdo->prepare('DELETE FROM petani WHERE id = :id');
            $delStmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23503') {
                Response::error(
                    409,
                    'Petani tidak dapat dihapus karena sudah dipakai pada transaksi pembelian',
                    'DATA_IN_USE'
                );
            }
            throw $e;
        }

        Response::noContent();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{nama: string, alamat: ?string, no_hp: ?string, catatan: ?string}
     */
    private function validateInput(array $body): array
    {
        $rawNama = $body['nama'] ?? '';
        $rawAlamat = $body['alamat'] ?? null;
        $rawNoHp = $body['noHp'] ?? ($body['no_hp'] ?? null);
        $rawCatatan = $body['catatan'] ?? null;

        $errors = [];
        if (!Validator::isScalarString($rawNama)) {
            $errors['nama'] = 'Format nama petani tidak valid';
            $nama = '';
        } else {
            $nama = trim((string) $rawNama);
            if ($nama === '') {
                $errors['nama'] = 'Nama petani wajib diisi';
            } elseif (mb_strlen($nama) > 150) {
                $errors['nama'] = 'Nama petani maksimal 150 karakter';
            }
        }

        if (!Validator::isScalarString($rawAlamat)) {
            $errors['alamat'] = 'Format alamat tidak valid';
            $alamat = null;
        } else {
            $alamat = Validator::cleanOptionalString($rawAlamat);
            if ($alamat !== null && mb_strlen($alamat) > 255) {
                $errors['alamat'] = 'Alamat maksimal 255 karakter';
            }
        }

        if (!Validator::isScalarString($rawNoHp)) {
            $errors['noHp'] = 'Format nomor HP tidak valid';
            $noHp = null;
        } else {
            $noHp = Validator::cleanOptionalString($rawNoHp);
            // REQ-PTN-06: Nomor HP, bila diisi, hanya boleh angka sepanjang 11 sampai 12 digit.
            if (!Validator::isValidPhone($noHp)) {
                $errors['noHp'] = 'Nomor HP harus berupa angka valid sepanjang 11 sampai 12 digit';
            }
        }

        if (!Validator::isScalarString($rawCatatan)) {
            $errors['catatan'] = 'Format catatan tidak valid';
            $catatan = null;
        } else {
            $catatan = Validator::cleanOptionalString($rawCatatan);
        }

        if ($errors !== []) {
            Response::error(400, 'Data petani tidak valid', 'VALIDATION_ERROR', $errors);
        }

        return [
            'nama' => $nama,
            'alamat' => $alamat,
            'no_hp' => $noHp,
            'catatan' => $catatan,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, nama: string, alamat: ?string, noHp: ?string, catatan: ?string}
     */
    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nama' => (string) $row['nama'],
            'alamat' => $row['alamat'] !== null ? (string) $row['alamat'] : null,
            'noHp' => $row['no_hp'] !== null ? (string) $row['no_hp'] : null,
            'catatan' => $row['catatan'] !== null ? (string) $row['catatan'] : null,
        ];
    }
}
