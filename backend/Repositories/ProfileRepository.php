<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Database;
use PDO;

/**
 * PDO repository for `profiles` and `user_photos`.
 * Phụ trách: TV2.
 */
class ProfileRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT
                user_id, display_name, birth_date, gender, looking_for,
                bio, interests, city, latitude, longitude,
                min_age_pref, max_age_pref, max_distance_km, occupation,
                created_at, updated_at
             FROM profiles
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function updateProfile(int $userId, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE profiles
             SET display_name = :display_name,
                 looking_for = :looking_for,
                 bio = :bio,
                 interests = :interests,
                 city = :city,
                 occupation = :occupation,
                 min_age_pref = :min_age_pref,
                 max_age_pref = :max_age_pref,
                 max_distance_km = :max_distance_km
             WHERE user_id = :user_id'
        );

        return $stmt->execute([
            'user_id' => $userId,
            'display_name' => $data['display_name'],
            'looking_for' => $data['looking_for'],
            'bio' => $data['bio'] ?? null,
            'interests' => json_encode($data['interests'] ?? [], JSON_UNESCAPED_UNICODE),
            'city' => $data['city'] ?? '',
            'occupation' => $data['occupation'] ?? null,
            'min_age_pref' => (int) ($data['min_age_pref'] ?? 18),
            'max_age_pref' => (int) ($data['max_age_pref'] ?? 45),
            'max_distance_km' => (int) ($data['max_distance_km'] ?? 50),
        ]);
    }

    public function countPhotos(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM user_photos WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    public function addPhoto(int $userId, string $imageUrl, string $publicId, bool $isPrimary = false, int $sortOrder = 0): int
    {
        $this->db->beginTransaction();
        try {
            if ($isPrimary) {
                $resetStmt = $this->db->prepare('UPDATE user_photos SET is_primary = 0 WHERE user_id = :user_id');
                $resetStmt->execute(['user_id' => $userId]);
            }

            $stmt = $this->db->prepare(
                'INSERT INTO user_photos (user_id, image_url, cloudinary_public_id, is_primary, sort_order)
                 VALUES (:user_id, :image_url, :cloudinary_public_id, :is_primary, :sort_order)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'image_url' => $imageUrl,
                'cloudinary_public_id' => $publicId,
                'is_primary' => $isPrimary ? 1 : 0,
                'sort_order' => max(0, min(255, $sortOrder)),
            ]);

            $photoId = (int) $this->db->lastInsertId();
            $this->db->commit();

            return $photoId;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
