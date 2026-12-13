<?php

declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Koneksi singleton PDO ke database PostgreSQL.
 */
final class Database
{
    private static ?PDO $connection = null;

    public static function getConnection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $host = Env::get('DB_HOST', '127.0.0.1');
        $port = Env::get('DB_PORT', '5432');
        $dbName = Env::get('DB_NAME', 'bima_putra');
        $user = Env::get('DB_USER', 'postgres');
        $pass = Env::get('DB_PASS', '');

        $dsn = "pgsql:host={$host};port={$port};dbname={$dbName}";

        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
            self::$connection = $pdo;

            return self::$connection;
        } catch (PDOException $e) {
            throw new RuntimeException('Gagal terhubung ke database PostgreSQL.', 500, $e);
        }
    }
}
