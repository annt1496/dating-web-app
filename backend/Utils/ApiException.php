<?php

declare(strict_types=1);

namespace App\Utils;

use Exception;

/**
 * Domain exception carrying HTTP status code, machine-readable error code, and validation details.
 */
class ApiException extends Exception
{
    private string $errorCode;
    private int $statusCode;
    private array $details;

    public function __construct(
        string $errorCode,
        string $message,
        int $statusCode = 400,
        array $details = []
    ) {
        parent::__construct($message, $statusCode);
        $this->errorCode = $errorCode;
        $this->statusCode = $statusCode;
        $this->details = $details;
    }

    /**
     * Dùng cho các endpoint đã đăng ký route nhưng chưa được thành viên phụ trách hiện thực.
     * Trả 501 rõ ràng thay vì dữ liệu giả để Frontend không hiểu nhầm là API đã chạy.
     */
    public static function notImplemented(string $endpoint, string $owner): self
    {
        return new self(
            'NOT_IMPLEMENTED',
            "Endpoint {$endpoint} chưa được triển khai (phụ trách: {$owner}). Xem docs/TASKS.md",
            501
        );
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getDetails(): array
    {
        return $this->details;
    }
}
