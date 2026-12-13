<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Helper validasi input sesuai aturan SRS v0.4.
 */
final class Validator
{
    public static function requirePositiveId(string $raw, string $label = 'ID'): int
    {
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            Response::error(400, "{$label} tidak valid", 'INVALID_ID');
        }

        return (int) $raw;
    }

    public static function cleanOptionalString(mixed $value): ?string
    {
        if ($value === null) {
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

        return preg_match('/^\d{11,12}$/', $value) === 1;
    }

    public static function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $dt !== false && $dt->format('Y-m-d') === $value;
    }

    public static function todayWib(): string
    {
        return (new DateTimeImmutable('now'))->format('Y-m-d');
    }
}
