<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Logger sederhana untuk mencatat error server ke file storage/logs/api.log.
 */
final class Logger
{
    public static function error(Throwable $e): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $timestamp = date('Y-m-d H:i:s');
        $line = sprintf(
            "[%s] ERROR %s in %s:%d\n",
            $timestamp,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        );

        @file_put_contents($logDir . '/api.log', $line, FILE_APPEND | LOCK_EX);
    }
}
