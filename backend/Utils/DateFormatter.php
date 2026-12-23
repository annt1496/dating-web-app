<?php

declare(strict_types=1);

namespace App\Utils;

use DateTimeImmutable;
use Throwable;

/**
 * Chuyển chuỗi DATETIME/TIMESTAMP từ MySQL ("Y-m-d H:i:s") sang ISO 8601 có offset (VD: 2026-12-16T11:40:00+07:00)
 * đúng như docs/API_SPEC.md.
 */
final class DateFormatter
{
    public static function iso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable((string) $value))->format(DATE_ATOM);
        } catch (Throwable) {
            return (string) $value;
        }
    }
}
