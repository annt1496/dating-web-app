<?php

declare(strict_types=1);

namespace App\Config;

use App\Utils\ApiException;
use Cloudinary\Cloudinary;

/**
 * Factory for Cloudinary SDK instance configured via CLOUDINARY_URL.
 */
final class CloudinaryConfig
{
    private static ?Cloudinary $instance = null;

    public static function getClient(): Cloudinary
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $cloudinaryUrl = trim((string) Env::get('CLOUDINARY_URL', ''));
        if (!str_starts_with($cloudinaryUrl, 'cloudinary://') || str_contains($cloudinaryUrl, 'your_api_key')) {
            throw new ApiException(
                'INTERNAL_SERVER_ERROR',
                'Máy chủ chưa cấu hình CLOUDINARY_URL hợp lệ trong backend/.env (định dạng cloudinary://API_KEY:API_SECRET@CLOUD_NAME)',
                500
            );
        }

        self::$instance = new Cloudinary($cloudinaryUrl);
        return self::$instance;
    }
}
