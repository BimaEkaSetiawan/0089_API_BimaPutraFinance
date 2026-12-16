<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Jwt;
use App\Core\Request;
use App\Core\Response;
use PDO;

/**
 * Controller autentikasi (REQ-AUTH-01 sampai REQ-AUTH-08).
 * Endpoint: POST /api/auth/register, /api/auth/login, /api/auth/refresh.
 */
final class AuthController
{
    public function register(Request $request): void
    {
        $nama = trim((string) ($request->body['nama'] ?? ''));
        $email = trim((string) ($request->body['email'] ?? ''));
        $password = (string) ($request->body['password'] ?? '');

        $errors = [];
        if ($nama === '') {
            $errors['nama'] = 'Nama wajib diisi';
        } elseif (mb_strlen($nama) > 150) {
            $errors['nama'] = 'Nama maksimal 150 karakter';
        }

        if ($email === '') {
            $errors['email'] = 'Email wajib diisi';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid';
        } elseif (mb_strlen($email) > 150) {
            $errors['email'] = 'Email maksimal 150 karakter';
        }

        if (trim($password) === '') {
            $errors['password'] = 'Password wajib diisi';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password minimal 8 karakter';
        }

        if ($errors !== []) {
            Response::error(400, 'Data registrasi tidak valid', 'VALIDATION_ERROR', $errors);
        }

        $pdo = Database::getConnection();

        // REQ-AUTH-02: Registrasi hanya boleh dilakukan sekali untuk membuat akun Owner pertama.
        $countStmt = $pdo->query('SELECT COUNT(*) FROM users');
        $existingCount = (int) $countStmt->fetchColumn();
        if ($existingCount > 0) {
            Response::error(403, 'Registrasi ditolak karena akun Owner sudah ada', 'OWNER_ALREADY_EXISTS');
        }

        $normalizedEmail = strtolower($email);
        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $pdo->prepare(
            'INSERT INTO users (nama, email, password_hash, role)
             VALUES (:nama, :email, :password_hash, :role)
             RETURNING id, nama, email, role'
        );
        $stmt->execute([
            ':nama' => $nama,
            ':email' => $normalizedEmail,
            ':password_hash' => $passwordHash,
            ':role' => 'Owner',
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        Response::json([
            'user' => $this->formatUser($user),
        ], 201);
    }

    public function login(Request $request): void
    {
        $email = trim((string) ($request->body['email'] ?? ''));
        $password = (string) ($request->body['password'] ?? '');

        $errors = [];
        if ($email === '') {
            $errors['email'] = 'Email wajib diisi';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid';
        }

        if ($password === '') {
            $errors['password'] = 'Password wajib diisi';
        }

        if ($errors !== []) {
            Response::error(400, 'Email dan password wajib diisi dengan benar', 'VALIDATION_ERROR', $errors);
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, nama, email, password_hash, role
             FROM users
             WHERE LOWER(email) = LOWER(:email)
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false || !password_verify($password, (string) $user['password_hash'])) {
            Response::error(401, 'Email atau password salah', 'INVALID_CREDENTIALS');
        }

        $tokens = $this->issueTokenPair($user);

        Response::json([
            'accessToken' => $tokens['accessToken'],
            'refreshToken' => $tokens['refreshToken'],
            'user' => $this->formatUser($user),
        ]);
    }

    public function refresh(Request $request): void
    {
        $refreshToken = trim((string) ($request->body['refreshToken'] ?? ''));
        if ($refreshToken === '') {
            Response::error(
                400,
                'Refresh token wajib diisi',
                'VALIDATION_ERROR',
                ['refreshToken' => 'Refresh token wajib diisi']
            );
        }

        $payload = Jwt::decode($refreshToken, Jwt::refreshSecret());
        if ($payload === null || ($payload['type'] ?? null) !== 'refresh') {
            Response::error(401, 'Refresh token tidak valid atau sudah kedaluwarsa', 'INVALID_REFRESH_TOKEN');
        }

        $userId = (int) ($payload['sub'] ?? 0);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, nama, email, role FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            Response::error(401, 'Akun pengguna tidak ditemukan', 'INVALID_REFRESH_TOKEN');
        }

        $tokens = $this->issueTokenPair($user);

        Response::json([
            'accessToken' => $tokens['accessToken'],
            'refreshToken' => $tokens['refreshToken'],
        ]);
    }

    public function me(Request $request): void
    {
        $userId = (int) ($request->authUser['id'] ?? 0);
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT id, nama, email, role FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            Response::error(401, 'Akun pengguna tidak ditemukan', 'TOKEN_INVALID');
        }

        Response::json([
            'user' => $this->formatUser($user),
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @return array{accessToken: string, refreshToken: string}
     */
    private function issueTokenPair(array $user): array
    {
        $claims = [
            'sub' => (int) $user['id'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];

        $accessToken = Jwt::encode(
            array_merge($claims, ['type' => 'access']),
            Jwt::accessSecret(),
            Jwt::accessTtl()
        );

        $refreshToken = Jwt::encode(
            array_merge($claims, ['type' => 'refresh']),
            Jwt::refreshSecret(),
            Jwt::refreshTtl()
        );

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, nama: string, email: string, role: string}
     */
    private function formatUser(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nama' => (string) $row['nama'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
        ];
    }
}
