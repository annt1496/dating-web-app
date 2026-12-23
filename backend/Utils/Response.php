<?php

declare(strict_types=1);

namespace App\Utils;

/**
 * Standardized JSON response helpers matching docs/API_SPEC.md.
 */
final class Response
{
    public static function success(
        mixed $data = null,
        string $message = 'Thành công',
        int $statusCode = 200
    ): void {
        self::send([
            'success' => true,
            'message' => $message,
            'data' => $data ?? (object) [],
        ], $statusCode);
    }

    public static function error(
        string $code,
        string $message,
        int $statusCode = 400,
        array $details = []
    ): void {
        $errorBody = [
            'code' => $code,
            'message' => $message,
        ];

        if ($details !== []) {
            $errorBody['details'] = $details;
        }

        self::send([
            'success' => false,
            'error' => $errorBody,
        ], $statusCode);
    }

    private static function send(array $payload, int $statusCode): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
