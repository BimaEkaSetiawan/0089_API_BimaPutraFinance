<?php

declare(strict_types=1);

use App\Config\Env;
use App\Controllers\AuthController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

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
    error_log('[API ERROR] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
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

$router->dispatch($request);
