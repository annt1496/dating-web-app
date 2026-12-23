<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\CloudinaryConfig;
use App\Utils\ApiException;

/**
 * Wrapper around cloudinary/cloudinary_php for profile photo uploads and deletion.
 */
class CloudinaryService
{
    public function uploadImage(string $tmpFilePath, int $userId): array
    {
        if (!is_file($tmpFilePath)) {
            throw new ApiException('VALIDATION_ERROR', 'File ảnh không hợp lệ', 422);
        }

        $client = CloudinaryConfig::getClient();
        $result = $client->uploadApi()->upload($tmpFilePath, [
            'folder' => "dating_app/users/{$userId}",
            'resource_type' => 'image',
            'transformation' => [
                'width' => 1080,
                'height' => 1350,
                'crop' => 'limit',
                'quality' => 'auto',
                'fetch_format' => 'auto',
            ],
        ]);

        return [
            'image_url' => (string) ($result['secure_url'] ?? ''),
            'cloudinary_public_id' => (string) ($result['public_id'] ?? ''),
        ];
    }

    public function deleteImage(string $publicId): void
    {
        if ($publicId === '') {
            return;
        }
        $client = CloudinaryConfig::getClient();
        $client->uploadApi()->destroy($publicId, ['resource_type' => 'image']);
    }
}
