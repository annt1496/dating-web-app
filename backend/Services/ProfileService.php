<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ProfileRepository;
use App\Repositories\UserRepository;
use App\Utils\ApiException;
use App\Utils\DateFormatter;
use App\Utils\UserFormatter;

/**
 * Business logic & validation for Profile and Cloudinary Photos (DATE-5, DATE-6, DATE-7).
 */
class ProfileService
{
    private const LOOKING_FOR = ['male', 'female', 'everyone'];
    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];
    private const MAX_FILE_SIZE = 5 * 1024 * 1024;
    private const MAX_PHOTOS = 6;

    private ProfileRepository $profileRepo;
    private UserRepository $userRepo;
    private CloudinaryService $cloudinaryService;

    public function __construct(
        ?ProfileRepository $profileRepo = null,
        ?UserRepository $userRepo = null,
        ?CloudinaryService $cloudinaryService = null
    ) {
        $this->profileRepo = $profileRepo ?? new ProfileRepository();
        $this->userRepo = $userRepo ?? new UserRepository();
        $this->cloudinaryService = $cloudinaryService ?? new CloudinaryService();
    }

    public function getMyProfile(int $userId): array
    {
        return $this->loadUser($userId);
    }

    public function updateMyProfile(int $userId, array $body): array
    {
        $existing = $this->profileRepo->findByUserId($userId);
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

        $this->profileRepo->updateProfile($userId, $payload);

        return $this->loadUser($userId);
    }

    public function getPublicProfile(int $viewerId, int $targetUserId): array
    {
        $row = $this->profileRepo->findPublicUserWithProfile($targetUserId);
        if ($row === null || (int) $row['is_active'] !== 1) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy hồ sơ người dùng', 404);
        }

        if ($viewerId !== $targetUserId && $this->profileRepo->isBlockedEitherWay($viewerId, $targetUserId)) {
            throw new ApiException('FORBIDDEN', 'Bạn không thể xem hồ sơ này', 403);
        }

        $photos = array_map(
            [self::class, 'formatPhoto'],
            $this->profileRepo->getPhotosByUserId($targetUserId)
        );

        return [
            'id' => (int) $row['id'],
            'is_active' => true,
            'last_active_at' => DateFormatter::iso($row['last_active_at'] ?? null),
            'profile' => [
                'display_name' => (string) ($row['display_name'] ?? ''),
                'age' => UserFormatter::age($row['birth_date'] ?? null),
                'gender' => $row['gender'] ?? null,
                'looking_for' => $row['looking_for'] ?? 'everyone',
                'bio' => $row['bio'] ?? null,
                'interests' => UserFormatter::decodeInterests($row['interests'] ?? null),
                'city' => (string) ($row['city'] ?? ''),
                'occupation' => $row['occupation'] ?? null,
            ],
            'photos' => $photos,
        ];
    }

    public function uploadPhoto(int $userId, mixed $file, bool $isPrimaryRequested): array
    {
        $currentCount = $this->validateUploadPhoto($userId, $file);
        $uploaded = $this->cloudinaryService->uploadImage($file['tmp_name'], $userId);

        $isPrimary = $isPrimaryRequested || $currentCount === 0;
        $photoId = $this->profileRepo->addPhoto(
            $userId,
            $uploaded['image_url'],
            $uploaded['cloudinary_public_id'],
            $isPrimary,
            $currentCount
        );

        return [
            'id' => $photoId,
            'user_id' => $userId,
            'image_url' => $uploaded['image_url'],
            'cloudinary_public_id' => $uploaded['cloudinary_public_id'],
            'is_primary' => $isPrimary,
            'sort_order' => $currentCount,
        ];
    }

    public function setPrimaryPhoto(int $userId, int $photoId): array
    {
        $photo = $this->profileRepo->findPhotoById($photoId);
        if ($photo === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy ảnh', 404);
        }
        if ((int) $photo['user_id'] !== $userId) {
            throw new ApiException('FORBIDDEN', 'Bạn không có quyền thao tác với ảnh này', 403);
        }

        $this->profileRepo->setPrimaryPhoto($userId, $photoId);

        $updatedPhoto = $this->profileRepo->findPhotoById($photoId) ?? $photo;
        $updatedPhoto['is_primary'] = 1;
        $photos = array_map(
            [self::class, 'formatPhoto'],
            $this->profileRepo->getPhotosByUserId($userId)
        );

        return [
            'photo' => self::formatPhoto($updatedPhoto),
            'photos' => $photos,
        ];
    }

    public function deletePhoto(int $userId, int $photoId): array
    {
        $photo = $this->profileRepo->findPhotoById($photoId);
        if ($photo === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy ảnh', 404);
        }
        if ((int) $photo['user_id'] !== $userId) {
            throw new ApiException('FORBIDDEN', 'Bạn không có quyền xóa ảnh này', 403);
        }

        $newPrimaryPhotoId = $this->profileRepo->deletePhotoAndPromoteNext($userId, $photoId, (int) $photo['is_primary'] === 1);

        $publicId = (string) ($photo['cloudinary_public_id'] ?? '');
        if ($publicId !== '') {
            $this->cloudinaryService->deleteImage($publicId);
        }

        $photos = array_map(
            [self::class, 'formatPhoto'],
            $this->profileRepo->getPhotosByUserId($userId)
        );

        return [
            'deleted_photo_id' => $photoId,
            'new_primary_photo_id' => $newPrimaryPhotoId,
            'photos' => $photos,
        ];
    }

    private function loadUser(int $userId): array
    {
        $user = $this->userRepo->findByIdWithProfile($userId);
        if ($user === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy hồ sơ', 404);
        }

        return UserFormatter::format($user);
    }

    private function validateUploadPhoto(int $userId, mixed $file): int
    {
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new ApiException('VALIDATION_ERROR', 'Vui lòng chọn file ảnh (field: photo)', 422, ['photo' => 'Bắt buộc']);
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) ($file['size'] ?? 0) > self::MAX_FILE_SIZE) {
            throw new ApiException('VALIDATION_ERROR', 'Ảnh vượt quá dung lượng cho phép (tối đa 5MB)', 422, ['photo' => 'Tối đa 5MB']);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new ApiException('BAD_REQUEST', 'Upload ảnh thất bại, vui lòng thử lại', 400);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            throw new ApiException('VALIDATION_ERROR', 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP', 422, ['photo' => 'Định dạng không hợp lệ']);
        }

        $currentCount = $this->profileRepo->countPhotos($userId);
        if ($currentCount >= self::MAX_PHOTOS) {
            throw new ApiException('VALIDATION_ERROR', 'Bạn chỉ được tải lên tối đa 6 ảnh', 422, ['photo' => 'Đã đạt giới hạn 6 ảnh']);
        }

        return $currentCount;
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

    private static function formatPhoto(array $photo): array
    {
        return [
            'id' => (int) $photo['id'],
            'image_url' => (string) $photo['image_url'],
            'is_primary' => (int) $photo['is_primary'] === 1,
            'sort_order' => (int) $photo['sort_order'],
        ];
    }
}
