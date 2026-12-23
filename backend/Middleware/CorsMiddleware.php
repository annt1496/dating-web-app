<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Config\Env;

/**
 * Handles CORS headers and OPTIONS preflight requests for the React frontend.
 */
final class CorsMiddleware
{
    public static function handle(): void
    {
        $rawOrigins = Env::get('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173');
        $allowedOrigins = array_values(array_filter(array_map('trim', explode(',', (string) $rawOrigins))));
        $requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';

        $allowWildcard = in_array('*', $allowedOrigins, true);
        $originToSend = '';

        if ($requestOrigin !== '' && ($allowWildcard || in_array($requestOrigin, $allowedOrigins, true))) {
            $originToSend = $requestOrigin;
        } elseif ($allowWildcard) {
            $originToSend = '*';
        } elseif ($allowedOrigins !== []) {
            $originToSend = $allowedOrigins[0];
        }

        if ($originToSend !== '') {
            header("Access-Control-Allow-Origin: {$originToSend}");
            if ($originToSend !== '*') {
                header('Vary: Origin');
                header('Access-Control-Allow-Credentials: true');
            }
        }

        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Access-Control-Max-Age: 86400');

        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }
}
