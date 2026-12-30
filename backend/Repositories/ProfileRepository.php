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

    public function findPublicUserWithProfile(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT
                u.id,
                u.is_active,
                u.last_active_at,
                p.display_name,
                p.birth_date,
                p.gender,
                p.looking_for,
                p.bio,
                p.interests,
                p.city,
                p.occupation
             FROM users u
             LEFT JOIN profiles p ON p.user_id = u.id
             WHERE u.id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function isBlockedEitherWay(int $userA, int $userB): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1
             FROM blocks
             WHERE (blocker_id = :a1 AND blocked_id = :b1)
                OR (blocker_id = :b2 AND blocked_id = :a2)
             LIMIT 1'
        );
        $stmt->execute([
            'a1' => $userA,
            'b1' => $userB,
            'b2' => $userB,
            'a2' => $userA,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    public function getPhotosByUserId(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id, image_url, cloudinary_public_id, is_primary, sort_order, created_at
             FROM user_photos
             WHERE user_id = :user_id
             ORDER BY is_primary DESC, sort_order ASC, id ASC'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetchAll();
    }

    public function findPhotoById(int $photoId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id, image_url, cloudinary_public_id, is_primary, sort_order, created_at
             FROM user_photos
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $photoId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function setPrimaryPhoto(int $userId, int $photoId): void
    {
        $this->db->beginTransaction();
        try {
            $resetStmt = $this->db->prepare('UPDATE user_photos SET is_primary = 0 WHERE user_id = :user_id');
            $resetStmt->execute(['user_id' => $userId]);

            $setStmt = $this->db->prepare(
                'UPDATE user_photos SET is_primary = 1 WHERE id = :id AND user_id = :user_id'
            );
            $setStmt->execute([
                'id' => $photoId,
                'user_id' => $userId,
            ]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function deletePhotoAndPromoteNext(int $userId, int $photoId, bool $wasPrimary): ?int
    {
        $this->db->beginTransaction();
        try {
            $deleteStmt = $this->db->prepare(
                'DELETE FROM user_photos WHERE id = :id AND user_id = :user_id'
            );
            $deleteStmt->execute([
                'id' => $photoId,
                'user_id' => $userId,
            ]);

            $newPrimaryId = null;
            if ($wasPrimary) {
                $nextStmt = $this->db->prepare(
                    'SELECT id
                     FROM user_photos
                     WHERE user_id = :user_id
                     ORDER BY sort_order ASC, id ASC
                     LIMIT 1'
                );
                $nextStmt->execute(['user_id' => $userId]);
                $nextId = $nextStmt->fetchColumn();

                if ($nextId !== false) {
                    $newPrimaryId = (int) $nextId;
                    $promoteStmt = $this->db->prepare(
                        'UPDATE user_photos SET is_primary = 1 WHERE id = :id AND user_id = :user_id'
                    );
                    $promoteStmt->execute([
                        'id' => $newPrimaryId,
                        'user_id' => $userId,
                    ]);
                }
            }

            $this->db->commit();

            return $newPrimaryId;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
