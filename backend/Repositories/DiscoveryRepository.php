<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Database;
use PDO;

/**
 * PDO repository phục vụ phân hệ Discovery & Swipes (DATE-8, DATE-9).
 * Phụ trách: TV3.
 *
 * Lưu ý: Database bật PDO::ATTR_EMULATE_PREPARES => false nên mọi tham số
 * trong cùng 1 câu SQL đều đặt tên duy nhất (hoặc dùng positional `?` cho IN (...)).
 */
class DiscoveryRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function getDb(): PDO
    {
        return $this->db;
    }

    /**
     * Lấy cấu hình gợi ý mặc định từ hồ sơ của user hiện tại.
     */
    public function getUserDiscoveryPreferences(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT
                user_id,
                looking_for,
                min_age_pref,
                max_age_pref,
                max_distance_km,
                city,
                latitude,
                longitude,
                interests
             FROM profiles
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Truy vấn danh sách ứng viên phù hợp cho GET /discovery:
     * - Loại trừ chính mình
     * - Loại trừ tài khoản bị khóa (users.is_active = 0)
     * - Loại trừ người đã được user hiện tại swipe (bất kỳ action nào)
     * - Loại trừ người có quan hệ blocks 2 chiều
     * - Lọc theo khoảng birth_date (tận dụng idx_profiles_birth_date), gender, city
     *
     * @param array{
     *   min_birth_date: string,
     *   max_birth_date: string,
     *   gender: ?string,
     *   city: ?string,
     *   pool_limit: int
     * } $filters
     */
    public function findCandidates(int $currentUserId, array $filters): array
    {
        $conditions = [
            'u.id <> :uid_self',
            'u.is_active = 1',
            'p.birth_date BETWEEN :min_birth_date AND :max_birth_date',
            'NOT EXISTS (
                SELECT 1
                FROM swipes s
                WHERE s.swiper_id = :uid_swiper
                  AND s.target_id = u.id
            )',
            'NOT EXISTS (
                SELECT 1
                FROM blocks b
                WHERE (b.blocker_id = :uid_blocker AND b.blocked_id = u.id)
                   OR (b.blocker_id = u.id AND b.blocked_id = :uid_blocked)
            )',
        ];

        $bindings = [
            'uid_self' => [$currentUserId, PDO::PARAM_INT],
            'min_birth_date' => [$filters['min_birth_date'], PDO::PARAM_STR],
            'max_birth_date' => [$filters['max_birth_date'], PDO::PARAM_STR],
            'uid_swiper' => [$currentUserId, PDO::PARAM_INT],
            'uid_blocker' => [$currentUserId, PDO::PARAM_INT],
            'uid_blocked' => [$currentUserId, PDO::PARAM_INT],
        ];

        if (!empty($filters['gender'])) {
            $conditions[] = 'p.gender = :gender';
            $bindings['gender'] = [(string) $filters['gender'], PDO::PARAM_STR];
        }

        if (!empty($filters['city'])) {
            $conditions[] = 'p.city = :city';
            $bindings['city'] = [(string) $filters['city'], PDO::PARAM_STR];
        }

        $sql = 'SELECT
                    u.id AS user_id,
                    u.last_active_at,
                    p.display_name,
                    p.birth_date,
                    p.gender,
                    p.city,
                    p.occupation,
                    p.bio,
                    p.interests,
                    p.latitude,
                    p.longitude
                FROM users u
                INNER JOIN profiles p ON p.user_id = u.id
                WHERE ' . implode(' AND ', $conditions) . '
                ORDER BY u.last_active_at DESC, u.id DESC
                LIMIT :limit';

        $stmt = $this->db->prepare($sql);
        foreach ($bindings as $param => [$value, $type]) {
            $stmt->bindValue(':' . $param, $value, $type);
        }
        $stmt->bindValue(':limit', max(1, min(500, (int) $filters['pool_limit'])), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Lấy toàn bộ ảnh của danh sách user trong 1 truy vấn IN (...) duy nhất để tránh N+1 query.
     *
     * @param int[] $userIds
     * @return array<int, array<int, array{id: int, image_url: string, is_primary: bool}>>
     */
    public function getPhotosByUserIds(array $userIds): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($uniqueIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($uniqueIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT id, user_id, image_url, is_primary
             FROM user_photos
             WHERE user_id IN ({$placeholders})
             ORDER BY is_primary DESC, sort_order ASC, id ASC"
        );

        foreach ($uniqueIds as $index => $userId) {
            $stmt->bindValue($index + 1, $userId, PDO::PARAM_INT);
        }
        $stmt->execute();

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $uid = (int) $row['user_id'];
            $grouped[$uid][] = [
                'id' => (int) $row['id'],
                'image_url' => (string) $row['image_url'],
                'is_primary' => (int) $row['is_primary'] === 1,
            ];
        }

        return $grouped;
    }

    /**
     * Kiểm tra sự tồn tại và trạng thái hoạt động của user đích khi swipe.
     */
    public function findTargetUserStatus(int $targetId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, is_active
             FROM users
             WHERE id = :target_id
             LIMIT 1'
        );
        $stmt->bindValue(':target_id', $targetId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Kiểm tra 2 user có quan hệ chặn nhau (theo bất kỳ chiều nào) hay không.
     * Viết độc lập tại đây để tránh phụ thuộc nhánh chưa merge SafetyRepository.
     */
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

    /**
     * Lưu hoặc cập nhật lượt swipe (idempotent theo UNIQUE KEY uk_swipes_pair).
     */
    public function upsertSwipe(int $swiperId, int $targetId, string $action): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO swipes (swiper_id, target_id, action, created_at)
             VALUES (:swiper_id, :target_id, :action, NOW())
             ON DUPLICATE KEY UPDATE
                action = VALUES(action),
                created_at = NOW()'
        );
        $stmt->bindValue(':swiper_id', $swiperId, PDO::PARAM_INT);
        $stmt->bindValue(':target_id', $targetId, PDO::PARAM_INT);
        $stmt->bindValue(':action', $action, PDO::PARAM_STR);
        $stmt->execute();
    }

    /**
     * Kiểm tra đối phương đã quẹt `like` hoặc `super_like` với mình trước đó hay chưa.
     */
    public function hasPositiveSwipe(int $swiperId, int $targetId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1
             FROM swipes
             WHERE swiper_id = :swiper_id
               AND target_id = :target_id
               AND action IN ('like', 'super_like')
             LIMIT 1"
        );
        $stmt->bindValue(':swiper_id', $swiperId, PDO::PARAM_INT);
        $stmt->bindValue(':target_id', $targetId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Lấy thông tin rút gọn của partner để trả về trong response khi tạo Match mới.
     */
    public function getPartnerSummary(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT
                u.id AS user_id,
                p.display_name,
                (
                    SELECT up.image_url
                    FROM user_photos up
                    WHERE up.user_id = u.id
                    ORDER BY up.is_primary DESC, up.sort_order ASC, up.id ASC
                    LIMIT 1
                ) AS avatar_url
             FROM users u
             INNER JOIN profiles p ON p.user_id = u.id
             WHERE u.id = :user_id
             LIMIT 1'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'user_id' => (int) $row['user_id'],
            'display_name' => (string) $row['display_name'],
            'avatar_url' => $row['avatar_url'],
        ];
    }
}
