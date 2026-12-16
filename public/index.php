<?php

declare(strict_types=1);

use App\Config\Env;
use App\Controllers\AuthController;
use App\Controllers\LaporanController;
use App\Controllers\PelangganController;
use App\Controllers\PembelianController;
use App\Controllers\PengeluaranController;
use App\Controllers\PenjualanController;
use App\Controllers\PetaniController;
use App\Controllers\ProdukController;
use App\Controllers\StokController;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\AuthMiddleware;

// Zona waktu resmi sesuai SRS v0.4 (WIB / Asia/Jakarta)
date_default_timezone_set('Asia/Jakarta');

// Autoloader PSR-4 sederhana untuk namespace App\ -> src/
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

// Header CORS untuk pengujian lokal dan klien mobile
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Penanganan error global agar selalu mengembalikan JSON bersih
set_exception_handler(static function (Throwable $e): void {
    Logger::error($e);
    Response::error(500, 'Terjadi kesalahan pada server', 'INTERNAL_SERVER_ERROR');
});

// Muat konfigurasi .env
Env::load(dirname(__DIR__) . '/.env');

$request = new Request();
$router = new Router();

// Health check sederhana
$router->add('GET', '/api/health', static function (): void {
    Response::json([
        'status' => 'ok',
        'service' => 'API UD. Bima Putra Finance',
        'timezone' => date_default_timezone_get(),
    ]);
});

// === Autentikasi (tanpa Bearer token) ===
$authController = new AuthController();
$router->add('POST', '/api/auth/register', [$authController, 'register']);
$router->add('POST', '/api/auth/login', [$authController, 'login']);
$router->add('POST', '/api/auth/refresh', [$authController, 'refresh']);

$auth = [[AuthMiddleware::class, 'requireAuth']];
$router->add('GET', '/api/auth/me', [$authController, 'me'], $auth);

// === Data Master: Petani ===
$petaniController = new PetaniController();
$router->add('GET', '/api/petani', [$petaniController, 'index'], $auth);
$router->add('GET', '/api/petani/{id}', [$petaniController, 'show'], $auth);
$router->add('POST', '/api/petani', [$petaniController, 'store'], $auth);
$router->add('PUT', '/api/petani/{id}', [$petaniController, 'update'], $auth);
$router->add('DELETE', '/api/petani/{id}', [$petaniController, 'destroy'], $auth);

// === Data Master: Pelanggan/Pasar ===
$pelangganController = new PelangganController();
$router->add('GET', '/api/pelanggan', [$pelangganController, 'index'], $auth);
$router->add('GET', '/api/pelanggan/{id}', [$pelangganController, 'show'], $auth);
$router->add('POST', '/api/pelanggan', [$pelangganController, 'store'], $auth);
$router->add('PUT', '/api/pelanggan/{id}', [$pelangganController, 'update'], $auth);
$router->add('DELETE', '/api/pelanggan/{id}', [$pelangganController, 'destroy'], $auth);

// === Data Master: Produk (Grade Granola) ===
$produkController = new ProdukController();
$router->add('GET', '/api/produk', [$produkController, 'index'], $auth);
$router->add('GET', '/api/produk/{id}', [$produkController, 'show'], $auth);
$router->add('POST', '/api/produk', [$produkController, 'store'], $auth);
$router->add('PUT', '/api/produk/{id}', [$produkController, 'update'], $auth);
$router->add('DELETE', '/api/produk/{id}', [$produkController, 'destroy'], $auth);

// === Transaksi: Pembelian ===
$pembelianController = new PembelianController();
$router->add('GET', '/api/pembelian', [$pembelianController, 'index'], $auth);
$router->add('GET', '/api/pembelian/{id}', [$pembelianController, 'show'], $auth);
$router->add('POST', '/api/pembelian', [$pembelianController, 'store'], $auth);
$router->add('PUT', '/api/pembelian/{id}', [$pembelianController, 'update'], $auth);
$router->add('DELETE', '/api/pembelian/{id}', [$pembelianController, 'destroy'], $auth);

// === Transaksi: Penjualan ===
$penjualanController = new PenjualanController();
$router->add('GET', '/api/penjualan', [$penjualanController, 'index'], $auth);
$router->add('GET', '/api/penjualan/{id}', [$penjualanController, 'show'], $auth);
$router->add('POST', '/api/penjualan', [$penjualanController, 'store'], $auth);
$router->add('PUT', '/api/penjualan/{id}', [$penjualanController, 'update'], $auth);
$router->add('DELETE', '/api/penjualan/{id}', [$penjualanController, 'destroy'], $auth);

// === Stok Otomatis ===
$stokController = new StokController();
$router->add('GET', '/api/stok', [$stokController, 'index'], $auth);

// === Pengeluaran Operasional ===
$pengeluaranController = new PengeluaranController();
$router->add('GET', '/api/pengeluaran', [$pengeluaranController, 'index'], $auth);
$router->add('GET', '/api/pengeluaran/{id}', [$pengeluaranController, 'show'], $auth);
$router->add('POST', '/api/pengeluaran', [$pengeluaranController, 'store'], $auth);
$router->add('PUT', '/api/pengeluaran/{id}', [$pengeluaranController, 'update'], $auth);
$router->add('DELETE', '/api/pengeluaran/{id}', [$pengeluaranController, 'destroy'], $auth);

// === Laporan Laba Rugi & Rincian Transaksi CSV ===
$laporanController = new LaporanController();
$router->add('GET', '/api/laporan', [$laporanController, 'index'], $auth);
$router->add('GET', '/api/laporan/transaksi', [$laporanController, 'transaksi'], $auth);

$router->dispatch($request);
