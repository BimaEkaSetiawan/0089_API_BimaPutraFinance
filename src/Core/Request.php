<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Representasi HTTP request yang masuk (method, path, query, JSON body, Bearer token).
 */
final class Request
{
    public string $method;
    public string $path;

    /** @var array<string, mixed> */
    public array $query;

    /** @var array<string, mixed> */
    public array $body;

    /** @var array<string, string> */
    public array $headers;

    /** @var array<string, mixed>|null */
    public ?array $authUser = null;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $parsedPath = parse_url($uri, PHP_URL_PATH);
        $path = is_string($parsedPath) ? $parsedPath : '/';

        // Normalisasi trailing slash (kecuali root "/")
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }
        $this->path = $path;

        $this->query = $_GET;
        $this->headers = $this->extractHeaders();
        $this->body = $this->parseJsonBody();
    }

    public function queryString(string $key, string $default = ''): string
    {
        $val = $this->query[$key] ?? $default;
        return is_scalar($val) ? trim((string) $val) : $default;
    }

    public function getBearerToken(): ?string
    {
        $authHeader = $this->headers['authorization'] ?? '';
        if ($authHeader === '') {
            return null;
        }

        if (preg_match('/^Bearer\s+(\S+)$/i', trim($authHeader), $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function extractHeaders(): array
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            $raw = getallheaders();
            if (is_array($raw)) {
                foreach ($raw as $k => $v) {
                    $headers[strtolower((string) $k)] = (string) $v;
                }
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }

        if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && !isset($headers['authorization'])) {
            $headers['authorization'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJsonBody(): array
    {
        if (!in_array($this->method, ['POST', 'PUT', 'PATCH'], true)) {
            return [];
        }

        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            Response::error(400, 'Format body JSON tidak valid', 'INVALID_JSON');
        }

        return $decoded;
    }
}
