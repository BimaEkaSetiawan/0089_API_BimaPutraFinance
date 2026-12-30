<?php

declare(strict_types=1);

/**
 * Unit test mandiri (tanpa PHPUnit dan tanpa koneksi DB) untuk menguji
 * komponen inti: Jwt, Validator, EnumMapper, dan StockHelper::formatKg.
 *
 * Jalankan: php tests/run_unit_tests.php
 */

date_default_timezone_set('Asia/Jakarta');

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Core\Jwt;
use App\Core\Validator;
use App\Helpers\EnumMapper;
use App\Helpers\StockHelper;

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Pengujian JWT HS256
$secret = 'kunci-pengujian-rahasia-2026';
$token = Jwt::encode(['sub' => 1, 'role' => 'Owner', 'type' => 'access'], $secret, 300);
$decoded = Jwt::decode($token, $secret);
assertTrue($decoded !== null && (int) $decoded['sub'] === 1 && $decoded['role'] === 'Owner', 'JWT encode & decode valid');
assertTrue(Jwt::decode($token, 'kunci-salah') === null, 'JWT ditolak jika secret berbeda');

$expiredToken = Jwt::encode(['sub' => 1, 'type' => 'access'], $secret, -10);
assertTrue(Jwt::decode($expiredToken, $secret) === null, 'JWT kedaluwarsa ditolak');

// 2. Pengujian Validator (nomor HP 11-12 digit & tanggal yyyy-MM-dd)
assertTrue(Validator::isValidPhone(null), 'Nomor HP null diizinkan (opsional)');
assertTrue(Validator::isValidPhone('08123456789'), 'Nomor HP 11 digit valid');
assertTrue(Validator::isValidPhone('081234567890'), 'Nomor HP 12 digit valid');
assertTrue(!Validator::isValidPhone('0812345678'), 'Nomor HP 10 digit ditolak');
assertTrue(!Validator::isValidPhone('0812345678901'), 'Nomor HP 13 digit ditolak');
assertTrue(!Validator::isValidPhone('0812345678a'), 'Nomor HP non-angka ditolak');
assertTrue(!Validator::isValidPhone('00000000000'), 'Nomor HP semua nol ditolak');

assertTrue(Validator::isValidDate('2026-12-13'), 'Tanggal valid yyyy-MM-dd');
assertTrue(!Validator::isValidDate('13-12-2026'), 'Tanggal dd-MM-yyyy ditolak');
assertTrue(!Validator::isValidDate('2026-02-30'), 'Tanggal kalender tidak valid ditolak');
assertTrue(Validator::isNotFutureDate(Validator::todayWib()), 'Tanggal hari ini diizinkan');
assertTrue(!Validator::isNotFutureDate('2099-01-01'), 'Tanggal masa depan ditolak');

assertTrue(Validator::isNumericInput(1500), 'Angka integer valid');
assertTrue(Validator::isNumericInput('12.5'), 'Angka string desimal valid');
assertTrue(!Validator::isNumericInput(true), 'Boolean ditolak sebagai angka');
assertTrue(!Validator::isNumericInput(['10']), 'Array ditolak sebagai angka');
assertTrue(!Validator::isScalarString(['abc']), 'Array ditolak sebagai string');

// 3. Pengujian EnumMapper
assertTrue(EnumMapper::statusBayarToDb('LUNAS') === 'Lunas', 'Mapping LUNAS -> Lunas');
assertTrue(EnumMapper::statusBayarToDb('BELUM_LUNAS') === 'Belum Lunas', 'Mapping BELUM_LUNAS -> Belum Lunas');
assertTrue(EnumMapper::statusBayarToDb('CICIL') === null, 'Status bayar tidak dikenal ditolak');
assertTrue(EnumMapper::statusBayarToApi('Belum Lunas') === 'BELUM_LUNAS', 'Mapping Belum Lunas -> BELUM_LUNAS');

assertTrue(EnumMapper::kategoriToDb('ANGKUT') === 'Angkut', 'Mapping ANGKUT -> Angkut');
assertTrue(EnumMapper::kategoriToDb('UPAH') === 'Upah', 'Mapping UPAH -> Upah');
assertTrue(EnumMapper::kategoriToDb('PAJAK') === null, 'Kategori tidak dikenal ditolak');
assertTrue(EnumMapper::kategoriToApi('Kemasan') === 'KEMASAN', 'Mapping Kemasan -> KEMASAN');

// 4. Pengujian format angka kg
assertTrue(StockHelper::formatKg(1200.0) === '1200', 'Format kg bulat tanpa desimal');
assertTrue(StockHelper::formatKg(12.5) === '12.5', 'Format kg desimal satu angka');
assertTrue(StockHelper::formatKg(12.25) === '12.25', 'Format kg desimal dua angka');

echo "\nRingkasan: {$passed} lulus, {$failed} gagal.\n";
exit($failed > 0 ? 1 : 0);
