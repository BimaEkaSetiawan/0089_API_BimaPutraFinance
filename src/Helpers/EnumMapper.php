<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Konversi nilai enum antara format JSON Kontrak API (UPPER_SNAKE_CASE)
 * dan format CHECK constraint PostgreSQL (Title Case).
 */
final class EnumMapper
{
    /** @var array<string, string> */
    private const STATUS_TO_DB = [
        'LUNAS' => 'Lunas',
        'BELUM_LUNAS' => 'Belum Lunas',
        'BELUM LUNAS' => 'Belum Lunas',
    ];

    /** @var array<string, string> */
    private const STATUS_TO_API = [
        'Lunas' => 'LUNAS',
        'Belum Lunas' => 'BELUM_LUNAS',
    ];

    /** @var array<string, string> */
    private const KATEGORI_TO_DB = [
        'ANGKUT' => 'Angkut',
        'KEMASAN' => 'Kemasan',
        'UPAH' => 'Upah',
        'LAINNYA' => 'Lainnya',
    ];

    /** @var array<string, string> */
    private const KATEGORI_TO_API = [
        'Angkut' => 'ANGKUT',
        'Kemasan' => 'KEMASAN',
        'Upah' => 'UPAH',
        'Lainnya' => 'LAINNYA',
    ];

    public static function statusBayarToDb(string $input): ?string
    {
        $normalized = strtoupper(trim($input));
        return self::STATUS_TO_DB[$normalized] ?? null;
    }

    public static function statusBayarToApi(string $dbValue): string
    {
        return self::STATUS_TO_API[$dbValue] ?? strtoupper(str_replace(' ', '_', $dbValue));
    }

    public static function kategoriToDb(string $input): ?string
    {
        $normalized = strtoupper(trim($input));
        return self::KATEGORI_TO_DB[$normalized] ?? null;
    }

    public static function kategoriToApi(string $dbValue): string
    {
        return self::KATEGORI_TO_API[$dbValue] ?? strtoupper($dbValue);
    }
}
