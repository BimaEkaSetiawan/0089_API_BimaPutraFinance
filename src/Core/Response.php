<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Helper standar untuk mengirim respons JSON sesuai KONTRAK_API.md.
 */
final class Response
{
    /**
     * @param mixed $data
     */
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function noContent(): never
    {
        http_response_code(204);
        exit;
    }

    /**
     * @param array<string, string>|null $errors
     * @param array<string, mixed> $extra
     */
    public static function error(
        int $status,
        string $message,
        ?string $code = null,
        ?array $errors = null,
        array $extra = []
    ): never {
        $payload = ['message' => $message];

        if ($code !== null && $code !== '') {
            $payload['code'] = $code;
        }

        if ($errors !== null && $errors !== []) {
            $payload['errors'] = $errors;
        }

        foreach ($extra as $key => $value) {
            $payload[$key] = $value;
        }

        self::json($payload, $status);
    }
}
