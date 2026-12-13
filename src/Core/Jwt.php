<?php

declare(strict_types=1);

namespace App\Core;

use App\Config\Env;
use RuntimeException;

/**
 * Implementasi JWT HS256 (RFC 7519) murni PHP 8 tanpa dependensi eksternal.
 */
final class Jwt
{
    /**
     * @param array<string, mixed> $claims
     */
    public static function encode(array $claims, string $secret, int $ttlSeconds): string
    {
        $now = time();
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = array_merge($claims, [
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
        ]);

        $encodedHeader = self::base64UrlEncode((string) json_encode($header, JSON_UNESCAPED_SLASHES));
        $encodedPayload = self::base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));

        $signingInput = $encodedHeader . '.' . $encodedPayload;
        $signature = hash_hmac('sha256', $signingInput, $secret, true);
        $encodedSignature = self::base64UrlEncode($signature);

        return $signingInput . '.' . $encodedSignature;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function decode(string $token, string $secret): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $headerJson = self::base64UrlDecode($encodedHeader);
        $payloadJson = self::base64UrlDecode($encodedPayload);
        $signature = self::base64UrlDecode($encodedSignature);

        if ($headerJson === null || $payloadJson === null || $signature === null) {
            return null;
        }

        $header = json_decode($headerJson, true);
        $payload = json_decode($payloadJson, true);

        if (!is_array($header) || !is_array($payload)) {
            return null;
        }

        if (($header['alg'] ?? null) !== 'HS256') {
            return null;
        }

        $expectedSignature = hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $secret, true);
        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $exp = $payload['exp'] ?? null;
        if (!is_int($exp) && !is_numeric($exp)) {
            return null;
        }

        if ((int) $exp < time()) {
            return null;
        }

        return $payload;
    }

    public static function accessSecret(): string
    {
        $secret = Env::get('JWT_ACCESS_SECRET', '');
        if ($secret === null || trim($secret) === '') {
            throw new RuntimeException('JWT_ACCESS_SECRET belum diatur di file .env.');
        }

        return $secret;
    }

    public static function refreshSecret(): string
    {
        $secret = Env::get('JWT_REFRESH_SECRET', '');
        if ($secret === null || trim($secret) === '') {
            throw new RuntimeException('JWT_REFRESH_SECRET belum diatur di file .env.');
        }

        return $secret;
    }

    public static function accessTtl(): int
    {
        return Env::getInt('ACCESS_TOKEN_TTL', 900);
    }

    public static function refreshTtl(): int
    {
        return Env::getInt('REFRESH_TOKEN_TTL', 604800);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }
}
