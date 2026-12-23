<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ProfileRepository;
use App\Repositories\UserRepository;
use App\Services\CloudinaryService;
use App\Utils\ApiException;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\UserFormatter;

/**
 * Profile & Cloudinary Photo endpoints.
 * Phụ trách: TV2 (xem docs/TASKS.md). Validation cơ bản đã có sẵn để tránh lỗi 500 do dữ liệu sai ENUM/kiểu.
 */
class ProfileController
{
    private const LOOKING_FOR = ['male', 'female', 'everyone'];
    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];
    private const MAX_FILE_SIZE = 5 * 1024 * 1024;
    private const MAX_PHOTOS = 6;

    /** GET /profiles/me */
    public function myProfile(array $params, array $authUser): void
    {
        Response::success(['user' => $this->loadUser((int) $authUser['user_id'])], 'Lấy hồ sơ cá nhân thành công');
    }

    /** PUT /profiles/me */
    public function updateMyProfile(array $params, array $authUser): void
    {
        $userId = (int) $authUser['user_id'];
        $body = Request::jsonBody();
        $profileRepo = new ProfileRepository();

        $existing = $profileRepo->findByUserId($userId);
        if ($existing === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy hồ sơ', 404);
        }

        $payload = [
            'display_name' => trim((string) ($body['display_name'] ?? $existing['display_name'])),
            'looking_for' => (string) ($body['looking_for'] ?? $existing['looking_for']),
            'bio' => array_key_exists('bio', $body) ? $body['bio'] : $existing['bio'],
            'interests' => array_key_exists('interests', $body) ? $body['interests'] : UserFormatter::decodeInterests($existing['interests']),
            'city' => trim((string) ($body['city'] ?? $existing['city'])),
            'occupation' => array_key_exists('occupation', $body) ? $body['occupation'] : $existing['occupation'],
            'min_age_pref' => $body['min_age_pref'] ?? $existing['min_age_pref'],
            'max_age_pref' => $body['max_age_pref'] ?? $existing['max_age_pref'],
            'max_distance_km' => $body['max_distance_km'] ?? $existing['max_distance_km'],
        ];

        $errors = $this->validateProfile($payload);
        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu hồ sơ không hợp lệ', 422, $errors);
        }

        $payload['bio'] = $payload['bio'] !== null ? trim((string) $payload['bio']) : null;
        $payload['occupation'] = $payload['occupation'] !== null ? trim((string) $payload['occupation']) : null;
        $payload['interests'] = array_values(array_map(static fn ($tag): string => trim((string) $tag), $payload['interests']));

        $profileRepo->updateProfile($userId, $payload);

        Response::success(['user' => $this->loadUser($userId)], 'Cập nhật hồ sơ thành công');
    }

    /** GET /profiles/{userId} — TODO TV2 */
    public function publicProfile(array $params, array $authUser): void
    {
        Request::routeId($params, 'userId');
        throw ApiException::notImplemented('GET /profiles/{userId}', 'TV2');
    }

    /** POST /photos (multipart/form-data, field: photo, is_primary) */
    public function uploadPhoto(array $params, array $authUser): void
    {
        $userId = (int) $authUser['user_id'];
        $file = $_FILES['photo'] ?? null;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new ApiException('VALIDATION_ERROR', 'Vui lòng chọn file ảnh (field: photo)', 422, ['photo' => 'Bắt buộc']);
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $file['size'] > self::MAX_FILE_SIZE) {
            throw new ApiException('VALIDATION_ERROR', 'Ảnh vượt quá dung lượng cho phép (tối đa 5MB)', 422, ['photo' => 'Tối đa 5MB']);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new ApiException('BAD_REQUEST', 'Upload ảnh thất bại, vui lòng thử lại', 400);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            throw new ApiException('VALIDATION_ERROR', 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP', 422, ['photo' => 'Định dạng không hợp lệ']);
        }

        $profileRepo = new ProfileRepository();
        $currentCount = $profileRepo->countPhotos($userId);
        if ($currentCount >= self::MAX_PHOTOS) {
            throw new ApiException('VALIDATION_ERROR', 'Bạn chỉ được tải lên tối đa 6 ảnh', 422, ['photo' => 'Đã đạt giới hạn 6 ảnh']);
        }

        $uploaded = (new CloudinaryService())->uploadImage($file['tmp_name'], $userId);

        // Ảnh đầu tiên luôn là ảnh đại diện chính
        $isPrimary = ($_POST['is_primary'] ?? '0') === '1' || $currentCount === 0;
        $photoId = $profileRepo->addPhoto(
            $userId,
            $uploaded['image_url'],
            $uploaded['cloudinary_public_id'],
            $isPrimary,
            $currentCount
        );

        Response::success([
            'photo' => [
                'id' => $photoId,
                'user_id' => $userId,
                'image_url' => $uploaded['image_url'],
                'cloudinary_public_id' => $uploaded['cloudinary_public_id'],
                'is_primary' => $isPrimary,
                'sort_order' => $currentCount,
            ],
        ], 'Tải ảnh lên thành công', 201);
    }

    /** PATCH /photos/{photoId}/primary — TODO TV2 */
    public function setPrimaryPhoto(array $params, array $authUser): void
    {
        Request::routeId($params, 'photoId');
        throw ApiException::notImplemented('PATCH /photos/{photoId}/primary', 'TV2');
    }

    /** DELETE /photos/{photoId} — TODO TV2 (xóa DB + CloudinaryService::deleteImage) */
    public function deletePhoto(array $params, array $authUser): void
    {
        Request::routeId($params, 'photoId');
        throw ApiException::notImplemented('DELETE /photos/{photoId}', 'TV2');
    }

    private function loadUser(int $userId): array
    {
        $user = (new UserRepository())->findByIdWithProfile($userId);
        if ($user === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy hồ sơ', 404);
        }

        return UserFormatter::format($user);
    }

    private function validateProfile(array $data): array
    {
        $errors = [];

        $nameLength = mb_strlen($data['display_name']);
        if ($nameLength < 2 || $nameLength > 100) {
            $errors['display_name'] = 'Tên hiển thị phải từ 2 đến 100 ký tự';
        }

        if (!in_array($data['looking_for'], self::LOOKING_FOR, true)) {
            $errors['looking_for'] = 'Đối tượng tìm kiếm phải là male, female hoặc everyone';
        }

        if ($data['bio'] !== null && (!is_string($data['bio']) || mb_strlen($data['bio']) > 500)) {
            $errors['bio'] = 'Giới thiệu phải là chuỗi tối đa 500 ký tự';
        }

        if (mb_strlen($data['city']) > 100) {
            $errors['city'] = 'Khu vực tối đa 100 ký tự';
        }

        if ($data['occupation'] !== null && (!is_string($data['occupation']) || mb_strlen($data['occupation']) > 120)) {
            $errors['occupation'] = 'Nghề nghiệp phải là chuỗi tối đa 120 ký tự';
        }

        if (!is_array($data['interests']) || count($data['interests']) > 10) {
            $errors['interests'] = 'Sở thích phải là mảng tối đa 10 mục';
        } else {
            foreach ($data['interests'] as $tag) {
                if (!is_string($tag) || trim($tag) === '' || mb_strlen($tag) > 30) {
                    $errors['interests'] = 'Mỗi sở thích phải là chuỗi 1–30 ký tự';
                    break;
                }
            }
        }

        $minAge = filter_var($data['min_age_pref'], FILTER_VALIDATE_INT);
        $maxAge = filter_var($data['max_age_pref'], FILTER_VALIDATE_INT);
        if ($minAge === false || $minAge < 18 || $minAge > 100) {
            $errors['min_age_pref'] = 'Tuổi tối thiểu phải từ 18 đến 100';
        }
        if ($maxAge === false || $maxAge < 18 || $maxAge > 100) {
            $errors['max_age_pref'] = 'Tuổi tối đa phải từ 18 đến 100';
        }
        if ($minAge !== false && $maxAge !== false && $minAge > $maxAge) {
            $errors['max_age_pref'] = 'Tuổi tối đa phải lớn hơn hoặc bằng tuổi tối thiểu';
        }

        $distance = filter_var($data['max_distance_km'], FILTER_VALIDATE_INT);
        if ($distance === false || $distance < 1 || $distance > 500) {
            $errors['max_distance_km'] = 'Bán kính tìm kiếm phải từ 1 đến 500 km';
        }

        return $errors;
    }
}
