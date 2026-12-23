<?php

declare(strict_types=1);

namespace App\Config;

use Dotenv\Dotenv;

/**
 * Loads environment variables from backend/.env into $_ENV and provides typed access.
 * Also applies the application timezone (APP_TIMEZONE) so PHP dates match MySQL session time.
 */
final class Env
{
    private const DEFAULT_TIMEZONE = 'Asia/Ho_Chi_Minh';

    private static bool $loaded = false;

    public static function load(?string $basePath = null): void
    {
        if (self::$loaded) {
            return;
        }

        $root = $basePath ?? dirname(__DIR__);
        if (file_exists($root . DIRECTORY_SEPARATOR . '.env')) {
            Dotenv::createImmutable($root)->safeLoad();
        }

        self::$loaded = true;

        // XAMPP php.ini mặc định dùng Europe/Berlin -> ép về múi giờ ứng dụng để thời gian trả về đúng +07:00
        $timezone = self::get('APP_TIMEZONE', self::DEFAULT_TIMEZONE) ?: self::DEFAULT_TIMEZONE;
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = self::DEFAULT_TIMEZONE;
        }
        date_default_timezone_set($timezone);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        self::load();
        if (array_key_exists($key, $_ENV)) {
            return (string) $_ENV[$key];
        }
        $val = getenv($key);
        return $val !== false ? (string) $val : $default;
    }

    public static function getInt(string $key, int $default): int
    {
        $val = self::get($key);
        return ($val !== null && $val !== '') ? (int) $val : $default;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = self::get($key);
        if ($val === null || $val === '') {
            return $default;
        }
        return in_array(strtolower($val), ['1', 'true', 'yes', 'on'], true);
    }

    public static function isProduction(): bool
    {
        return strtolower((string) self::get('APP_ENV', 'development')) === 'production';
    }
}
