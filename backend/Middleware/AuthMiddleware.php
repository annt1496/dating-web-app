<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Services\JwtService;
use App\Utils\ApiException;

/**
 * Extracts and verifies the JWT Bearer token from the Authorization header.
 */
final class AuthMiddleware
{
    /**
     * @return array{user_id:int, email:string, role:string}
     */
    public static function authenticate(): array
    {
        $header = self::getAuthorizationHeader();
        if ($header === null || !preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            throw new ApiException('UNAUTHORIZED', 'Thiếu token xác thực (Authorization: Bearer <token>)', 401);
        }

        $payload = (new JwtService())->verifyToken(trim($matches[1]));
        $userId = (int) ($payload->sub ?? 0);
        if ($userId <= 0) {
            throw new ApiException('UNAUTHORIZED', 'Token xác thực không hợp lệ', 401);
        }

        return [
            'user_id' => $userId,
            'email' => (string) ($payload->email ?? ''),
            'role' => (string) ($payload->role ?? 'user'),
        ];
    }

    /** Dùng trong Controller của khu vực quản trị. */
    public static function requireAdmin(?array $authUser): void
    {
        if (($authUser['role'] ?? 'user') !== 'admin') {
            throw new ApiException('FORBIDDEN', 'Chức năng này chỉ dành cho quản trị viên', 403);
        }
    }

    private static function getAuthorizationHeader(): ?string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (!empty($_SERVER[$key])) {
                return trim((string) $_SERVER[$key]);
            }
        }

        if (function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $key => $value) {
                if (strtolower((string) $key) === 'authorization') {
                    return trim((string) $value);
                }
            }
        }

        return null;
    }
}
