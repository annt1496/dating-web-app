<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ProfileService;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Profile & Cloudinary Photo endpoints.
 * Phụ trách: TV2 (xem docs/TASKS.md).
 */
class ProfileController
{
    private ProfileService $profileService;

    public function __construct(?ProfileService $profileService = null)
    {
        $this->profileService = $profileService ?? new ProfileService();
    }

    /** GET /profiles/me */
    public function myProfile(array $params, array $authUser): void
    {
        $user = $this->profileService->getMyProfile((int) $authUser['user_id']);
        Response::success(['user' => $user], 'Lấy hồ sơ cá nhân thành công');
    }

    /** PUT /profiles/me */
    public function updateMyProfile(array $params, array $authUser): void
    {
        $user = $this->profileService->updateMyProfile((int) $authUser['user_id'], Request::jsonBody());
        Response::success(['user' => $user], 'Cập nhật hồ sơ thành công');
    }

    /** GET /profiles/{userId} */
    public function publicProfile(array $params, array $authUser): void
    {
        $targetUserId = Request::routeId($params, 'userId');
        $user = $this->profileService->getPublicProfile((int) $authUser['user_id'], $targetUserId);
        Response::success(['user' => $user], 'Lấy hồ sơ người dùng thành công');
    }

    /** POST /photos (multipart/form-data, field: photo, is_primary) */
    public function uploadPhoto(array $params, array $authUser): void
    {
        $photo = $this->profileService->uploadPhoto(
            (int) $authUser['user_id'],
            $_FILES['photo'] ?? null,
            ($_POST['is_primary'] ?? '0') === '1'
        );

        Response::success(['photo' => $photo], 'Tải ảnh lên thành công', 201);
    }

    /** PATCH /photos/{photoId}/primary */
    public function setPrimaryPhoto(array $params, array $authUser): void
    {
        $photoId = Request::routeId($params, 'photoId');
        $result = $this->profileService->setPrimaryPhoto((int) $authUser['user_id'], $photoId);
        Response::success($result, 'Đặt ảnh đại diện chính thành công');
    }

    /** DELETE /photos/{photoId} */
    public function deletePhoto(array $params, array $authUser): void
    {
        $photoId = Request::routeId($params, 'photoId');
        $result = $this->profileService->deletePhoto((int) $authUser['user_id'], $photoId);
        Response::success($result, 'Xóa ảnh thành công');
    }
}
