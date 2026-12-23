<?php

declare(strict_types=1);

namespace App\Utils;

/**
 * Lightweight REST router supporting exact routes and {param} path placeholders.
 * - Path không tồn tại           -> 404 NOT_FOUND
 * - Path tồn tại nhưng sai method -> 405 METHOD_NOT_ALLOWED (kèm header Allow)
 */
final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable|array $handler, bool $protected = false): void
    {
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $pattern);
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'protected' => $protected,
        ];
    }

    public function dispatch(string $method, string $uriPath, callable $authCallback): void
    {
        $method = strtoupper($method);
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $uriPath, $matches)) {
                continue;
            }

            if ($route['method'] !== $method) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = urldecode($value);
                }
            }

            $authUser = $route['protected'] ? $authCallback() : null;

            $handler = $route['handler'];
            if (is_array($handler)) {
                [$class, $action] = $handler;
                (new $class())->$action($params, $authUser);
                return;
            }

            $handler($params, $authUser);
            return;
        }

        if ($allowedMethods !== []) {
            $allowedMethods = array_values(array_unique($allowedMethods));
            if (!headers_sent()) {
                header('Allow: ' . implode(', ', array_merge($allowedMethods, ['OPTIONS'])));
            }
            Response::error(
                'METHOD_NOT_ALLOWED',
                "Phương thức {$method} không được hỗ trợ cho {$uriPath}. Cho phép: " . implode(', ', $allowedMethods),
                405
            );
        }

        Response::error('NOT_FOUND', "Endpoint không tồn tại: {$method} {$uriPath}", 404);
    }
}
