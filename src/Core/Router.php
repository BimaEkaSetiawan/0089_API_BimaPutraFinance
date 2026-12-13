<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Router REST sederhana yang mendukung parameter path (mis. /api/petani/{id}) dan middleware.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: callable, middleware: array<int, callable>}> */
    private array $routes = [];

    /**
     * @param array<int, callable> $middleware
     */
    public function add(string $method, string $path, callable $handler, array $middleware = []): void
    {
        $pattern = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $path);
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => '#^' . $pattern . '$#',
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method) {
                continue;
            }

            if (preg_match($route['pattern'], $request->path, $matches) !== 1) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            foreach ($route['middleware'] as $mw) {
                $mw($request);
            }

            ($route['handler'])($request, $params);
            return;
        }

        Response::error(404, 'Endpoint tidak ditemukan', 'ENDPOINT_NOT_FOUND');
    }
}
