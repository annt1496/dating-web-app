<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\Utils\ApiException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Issues and verifies HS256 JWT tokens using firebase/php-jwt (v7).
 */
class JwtService
{
    private const MIN_SECRET_LENGTH = 32;
    private const DEV_FALLBACK_SECRET = 'dev_only_insecure_fallback_secret_change_me_in_backend_env_file';

    private string $secret;
    private int $ttl;

    public function __construct()
    {
        $secret = (string) Env::get('JWT_SECRET', '');

        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            if (Env::isProduction()) {
                throw new RuntimeException('JWT_SECRET trong backend/.env phải dài tối thiểu 32 ký tự khi APP_ENV=production');
            }
            // Môi trường dev: dùng secret dự phòng để không chặn team, nhưng KHÔNG dùng cho production
            $secret = self::DEV_FALLBACK_SECRET;
        }

        $this->secret = $secret;
        $this->ttl = max(60, Env::getInt('JWT_EXPIRES_IN', 86400));
    }

    public function getExpiresIn(): int
    {
        return $this->ttl;
    }

    public function generateToken(int $userId, string $email, string $role = 'user'): string
    {
        $now = time();
        $payload = [
            'iss' => Env::get('APP_URL', 'http://localhost:8000'),
            'iat' => $now,
            'exp' => $now + $this->ttl,
            'sub' => $userId,
            'email' => $email,
            'role' => $role,
        ];

        return JWT::encode($payload, $this->secret, 'HS256');
    }

    public function verifyToken(string $token): stdClass
    {
        try {
            return JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (ExpiredException) {
            throw new ApiException('UNAUTHORIZED', 'Phiên đăng nhập đã hết hạn, vui lòng đăng nhập lại', 401);
        } catch (Throwable) {
            throw new ApiException('UNAUTHORIZED', 'Token xác thực không hợp lệ', 401);
        }
    }
}
