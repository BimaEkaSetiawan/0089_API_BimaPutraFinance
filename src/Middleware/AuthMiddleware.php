<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Jwt;
use App\Core\Request;
use App\Core\Response;

/**
 * Middleware autentikasi Bearer JWT untuk semua endpoint terproteksi (REQ-AUTH-06).
 */
final class AuthMiddleware
{
    public static function requireAuth(Request $request): void
    {
        $token = $request->getBearerToken();
        if ($token === null) {
            Response::error(401, 'Token autentikasi tidak ditemukan', 'TOKEN_MISSING');
        }

        $payload = Jwt::decode($token, Jwt::accessSecret());
        if ($payload === null || ($payload['type'] ?? null) !== 'access') {
            Response::error(401, 'Token tidak valid atau sudah kedaluwarsa', 'TOKEN_INVALID');
        }

        $request->authUser = [
            'id' => (int) ($payload['sub'] ?? 0),
            'email' => (string) ($payload['email'] ?? ''),
            'role' => (string) ($payload['role'] ?? 'Owner'),
        ];
    }
}
