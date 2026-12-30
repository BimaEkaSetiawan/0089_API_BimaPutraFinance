<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Helpers\EnumMapper;
use PDO;

/**
 * Controller Pengeluaran Operasional (REQ-KLR-01 sampai REQ-KLR-06).
 */
final class PengeluaranController
{
    public function index(Request $request): void
    {
        $search = $request->queryString('search');
        $pdo = Database::getConnection();

        if ($search !== '') {
            $stmt = $pdo->prepare(
                'SELECT id, tanggal, kategori, nominal, keterangan
                 FROM pengeluaran
                 WHERE kategori ILIKE :s1 OR COALESCE(keterangan, \'\') ILIKE :s2
                 ORDER BY tanggal DESC, id DESC'
            );
            $pattern = '%' . $search . '%';
            $stmt->execute([':s1' => $pattern, ':s2' => $pattern]);
        } else {
            $stmt = $pdo->query(
                'SELECT id, tanggal, kategori, nominal, keterangan
                 FROM pengeluaran
                 ORDER BY tanggal DESC, id DESC'
            );
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        Response::json(array_map([$this, 'format'], $rows));
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pengeluaran');
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'SELECT id, tanggal, kategori, nominal, keterangan
             FROM pengeluaran
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            Response::error(404, 'Data pengeluaran tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    public function store(Request $request): void
    {
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'INSERT INTO pengeluaran (tanggal, kategori, nominal, keterangan)
             VALUES (:tanggal, :kategori, :nominal, :keterangan)
             RETURNING id, tanggal, kategori, nominal, keterangan'
        );
        $stmt->execute([
            ':tanggal' => $validated['tanggal'],
            ':kategori' => $validated['kategori'],
            ':nominal' => $validated['nominal'],
            ':keterangan' => $validated['keterangan'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        Response::json($this->format($row), 201);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pengeluaran');
        $validated = $this->validateInput($request->body);
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'UPDATE pengeluaran
             SET tanggal = :tanggal,
                 kategori = :kategori,
                 nominal = :nominal,
                 keterangan = :keterangan
             WHERE id = :id
             RETURNING id, tanggal, kategori, nominal, keterangan'
        );
        $stmt->execute([
            ':id' => $id,
            ':tanggal' => $validated['tanggal'],
            ':kategori' => $validated['kategori'],
            ':nominal' => $validated['nominal'],
            ':keterangan' => $validated['keterangan'],
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            Response::error(404, 'Data pengeluaran tidak ditemukan', 'NOT_FOUND');
        }

        Response::json($this->format($row));
    }

    /**
     * @param array<string, string> $params
     */
    public function destroy(Request $request, array $params): void
    {
        $id = Validator::requirePositiveId($params['id'] ?? '', 'ID pengeluaran');
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('DELETE FROM pengeluaran WHERE id = :id');
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            Response::error(404, 'Data pengeluaran tidak ditemukan', 'NOT_FOUND');
        }

        Response::noContent();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{tanggal: string, kategori: string, nominal: int, keterangan: ?string}
     */
    private function validateInput(array $body): array
    {
        $tanggal = Validator::cleanOptionalString($body['tanggal'] ?? null) ?? Validator::todayWib();
        $rawKategori = (string) ($body['kategori'] ?? '');
        $rawNominal = $body['nominal'] ?? null;
        $keterangan = Validator::cleanOptionalString($body['keterangan'] ?? null);

        $errors = [];
        if (!Validator::isValidDate($tanggal)) {
            $errors['tanggal'] = 'Format tanggal harus yyyy-MM-dd';
        } elseif (!Validator::isNotFutureDate($tanggal)) {
            $errors['tanggal'] = 'Tanggal pengeluaran tidak boleh melebihi hari ini';
        }

        $kategoriDb = EnumMapper::kategoriToDb($rawKategori);
        if ($kategoriDb === null) {
            $errors['kategori'] = 'Kategori harus salah satu dari ANGKUT, KEMASAN, UPAH, atau LAINNYA';
        }

        // REQ-KLR-06: Nominal harus lebih dari 0 dan kategori wajib dipilih.
        if (!Validator::isNumericInput($rawNominal) || (int) round((float) $rawNominal) <= 0) {
            $errors['nominal'] = 'Nominal pengeluaran harus lebih dari 0';
        } elseif ((float) $rawNominal > Validator::MAX_MONEY) {
            $errors['nominal'] = 'Nominal pengeluaran melebihi batas maksimum';
        }

        if ($keterangan !== null && mb_strlen($keterangan) > 255) {
            $errors['keterangan'] = 'Keterangan maksimal 255 karakter';
        }

        if ($errors !== []) {
            Response::error(400, 'Data pengeluaran tidak valid', 'VALIDATION_ERROR', $errors);
        }

        return [
            'tanggal' => $tanggal,
            'kategori' => $kategoriDb,
            'nominal' => (int) round((float) $rawNominal),
            'keterangan' => $keterangan,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, tanggal: string, kategori: string, nominal: int, keterangan: ?string}
     */
    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'tanggal' => (string) $row['tanggal'],
            'kategori' => EnumMapper::kategoriToApi((string) $row['kategori']),
            'nominal' => (int) round((float) $row['nominal']),
            'keterangan' => $row['keterangan'] !== null ? (string) $row['keterangan'] : null,
        ];
    }
}
