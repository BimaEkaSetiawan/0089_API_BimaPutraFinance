<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Helper validasi input sesuai aturan SRS v0.4 dan batas tipe data PostgreSQL.
 */
final class Validator
{
    /** Batas atas NUMERIC(12, 2) di database untuk kolom jumlah (kg). */
    public const MAX_JUMLAH = 9999999999.99;

    /** Batas atas NUMERIC(15, 2) di database untuk kolom harga, total, dan nominal (Rupiah). */
    public const MAX_MONEY = 9999999999999.0;

    public static function requirePositiveId(string $raw, string $label = 'ID'): int
    {
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            Response::error(400, "{$label} tidak valid", 'INVALID_ID');
        }

        return (int) $raw;
    }

    public static function isScalarString(mixed $value): bool
    {
        return $value === null || is_string($value) || is_int($value) || is_float($value);
    }

    public static function isNumericInput(mixed $value): bool
    {
        if (is_bool($value) || is_array($value) || is_object($value) || $value === null) {
            return false;
        }

        return is_numeric($value) && is_finite((float) $value);
    }

    public static function cleanOptionalString(mixed $value): ?string
    {
        if ($value === null || !self::isScalarString($value)) {
            return null;
        }

        $str = trim((string) $value);
        return $str === '' ? null : $str;
    }

    public static function isValidPhone(?string $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        // REQ-PTN-06 & REQ-PLG-06: hanya angka 11-12 digit, dan tolak angka anomali semua nol.
        if (preg_match('/^\d{11,12}$/', $value) !== 1) {
            return false;
        }

        return preg_match('/^0+$/', $value) !== 1;
    }

    public static function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $dt !== false && $dt->format('Y-m-d') === $value;
    }

    public static function isNotFutureDate(string $date): bool
    {
        return $date <= self::todayWib();
    }

    public static function todayWib(): string
    {
        return (new DateTimeImmutable('now'))->format('Y-m-d');
    }
}
