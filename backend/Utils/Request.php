<?php

declare(strict_types=1);

namespace App\Utils;

/**
 * Helpers đọc dữ liệu request dùng chung cho mọi Controller.
 */
final class Request
{
    /** Đọc body JSON; body rỗng -> []; JSON sai cú pháp -> 400 BAD_REQUEST. */
    public static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new ApiException('BAD_REQUEST', 'Request body phải là JSON object hợp lệ', 400);
        }

        return $decoded;
    }

    /** Lấy tham số path dạng số nguyên dương (VD: {matchId}); sai định dạng -> 400. */
    public static function routeId(array $params, string $key): int
    {
        $value = (string) ($params[$key] ?? '');
        if ($value === '' || !ctype_digit($value) || (int) $value <= 0) {
            throw new ApiException('BAD_REQUEST', "Tham số đường dẫn {$key} phải là số nguyên dương", 400);
        }

        return (int) $value;
    }

    /** Lấy query string dạng số nguyên, giới hạn trong [min, max]. */
    public static function queryInt(string $key, ?int $default = null, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): ?int
    {
        if (!isset($_GET[$key]) || $_GET[$key] === '') {
            return $default;
        }

        $value = filter_var($_GET[$key], FILTER_VALIDATE_INT);
        if ($value === false) {
            throw new ApiException('BAD_REQUEST', "Tham số {$key} phải là số nguyên", 400);
        }

        return max($min, min($max, $value));
    }
}
