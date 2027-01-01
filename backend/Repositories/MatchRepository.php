<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Database;
use App\Utils\DateFormatter;
use PDO;

/**
 * PDO repository for `matches` (dùng chung cho Discovery, Chat REST và WebSocket).
 * Phụ trách: TV3 (logic tạo/hủy match). Format output khớp docs/API_SPEC.md (GET /matches).
 */
class MatchRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Danh sách match đang active của user, kèm partner, tin nhắn cuối và số tin chưa đọc.
     * Sắp xếp: cuộc trò chuyện có hoạt động gần nhất lên đầu.
     */
    public function getMatchesForUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                m.id AS match_id,
                m.matched_at,
                x.partner_id,
                p.display_name AS partner_display_name,
                u.last_active_at AS partner_last_active_at,
                (
                    SELECT up.image_url
                    FROM user_photos up
                    WHERE up.user_id = x.partner_id
                    ORDER BY up.is_primary DESC, up.sort_order ASC, up.id ASC
                    LIMIT 1
                ) AS partner_avatar_url,
                lm.id AS last_message_id,
                lm.sender_id AS last_message_sender_id,
                lm.content AS last_message_content,
                lm.message_type AS last_message_type,
                lm.created_at AS last_message_created_at,
                (
                    SELECT COUNT(*)
                    FROM messages um
                    WHERE um.match_id = m.id
                      AND um.sender_id <> :uid_unread
                      AND um.is_read = 0
                ) AS unread_count
             FROM (
                SELECT id, CASE WHEN user_one_id = :uid_case THEN user_two_id ELSE user_one_id END AS partner_id
                FROM matches
                WHERE (user_one_id = :uid_one OR user_two_id = :uid_two)
                  AND status = 'active'
             ) x
             INNER JOIN matches m ON m.id = x.id
             INNER JOIN users u ON u.id = x.partner_id AND u.is_active = 1
             INNER JOIN profiles p ON p.user_id = x.partner_id
             LEFT JOIN messages lm ON lm.id = (
                SELECT MAX(m2.id) FROM messages m2 WHERE m2.match_id = m.id
             )
             ORDER BY COALESCE(lm.created_at, m.matched_at) DESC, m.id DESC"
        );
        $stmt->execute([
            'uid_unread' => $userId,
            'uid_case' => $userId,
            'uid_one' => $userId,
            'uid_two' => $userId,
        ]);

        return array_map([self::class, 'formatMatchRow'], $stmt->fetchAll());
    }

    /** Trả về row match theo id (mọi trạng thái), hoặc null nếu không tồn tại. */
    public function findById(int $matchId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_one_id, user_two_id, status, matched_at
             FROM matches
             WHERE id = :match_id
             LIMIT 1'
        );
        $stmt->bindValue(':match_id', $matchId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** Trả về row match nếu user là thành viên của match đang active, ngược lại null. */
    public function isUserInActiveMatch(int $matchId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id, user_one_id, user_two_id, status
             FROM matches
             WHERE id = :match_id
               AND status = 'active'
               AND (user_one_id = :uid_one OR user_two_id = :uid_two)
             LIMIT 1"
        );
        $stmt->execute([
            'match_id' => $matchId,
            'uid_one' => $userId,
            'uid_two' => $userId,
        ]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Hủy kết đôi (chuyển status sang 'unmatched') nếu user thuộc match đang active.
     */
    public function unmatch(int $matchId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE matches
             SET status = 'unmatched'
             WHERE id = :match_id
               AND status = 'active'
               AND (user_one_id = :uid_one OR user_two_id = :uid_two)"
        );
        $stmt->bindValue(':match_id', $matchId, PDO::PARAM_INT);
        $stmt->bindValue(':uid_one', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':uid_two', $userId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    /**
     * Tìm bản ghi match giữa 2 user theo quy ước chuẩn user_one_id < user_two_id.
     */
    public function findByPair(int $userA, int $userB): ?array
    {
        $userOne = min($userA, $userB);
        $userTwo = max($userA, $userB);

        $stmt = $this->db->prepare(
            'SELECT id, user_one_id, user_two_id, status, matched_at
             FROM matches
             WHERE user_one_id = :user_one_id
               AND user_two_id = :user_two_id
             LIMIT 1'
        );
        $stmt->bindValue(':user_one_id', $userOne, PDO::PARAM_INT);
        $stmt->bindValue(':user_two_id', $userTwo, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Tạo mới hoặc kích hoạt lại bản ghi match (nếu trước đó đang 'unmatched').
     * Luôn chuẩn hóa user_one_id = LEAST(a, b), user_two_id = GREATEST(a, b).
     * Lưu ý: Không tự mở transaction để có thể chạy bên trong transaction của DiscoveryService::swipe().
     */
    public function createOrReactivateMatch(int $userA, int $userB): array
    {
        $userOne = min($userA, $userB);
        $userTwo = max($userA, $userB);

        // Thứ tự gán cột quan trọng: cập nhật matched_at trước khi đổi status -> giữ nguyên matched_at nếu đã active.
        $stmt = $this->db->prepare(
            "INSERT INTO matches (user_one_id, user_two_id, status, matched_at)
             VALUES (:user_one_id, :user_two_id, 'active', NOW())
             ON DUPLICATE KEY UPDATE
                matched_at = IF(status = 'unmatched', NOW(), matched_at),
                status = 'active'"
        );
        $stmt->bindValue(':user_one_id', $userOne, PDO::PARAM_INT);
        $stmt->bindValue(':user_two_id', $userTwo, PDO::PARAM_INT);
        $stmt->execute();

        $match = $this->findByPair($userOne, $userTwo);
        if ($match === null) {
            throw new \RuntimeException('Không thể khởi tạo hoặc truy xuất bản ghi match');
        }

        return $match;
    }

    private static function formatMatchRow(array $row): array
    {
        return [
            'match_id' => (int) $row['match_id'],
            'matched_at' => DateFormatter::iso($row['matched_at']),
            'unread_count' => (int) $row['unread_count'],
            'partner' => [
                'user_id' => (int) $row['partner_id'],
                'display_name' => (string) $row['partner_display_name'],
                'avatar_url' => $row['partner_avatar_url'],
                'last_active_at' => DateFormatter::iso($row['partner_last_active_at']),
            ],
            'last_message' => $row['last_message_id'] === null ? null : [
                'id' => (int) $row['last_message_id'],
                'sender_id' => (int) $row['last_message_sender_id'],
                'content' => (string) $row['last_message_content'],
                'message_type' => (string) $row['last_message_type'],
                'created_at' => DateFormatter::iso($row['last_message_created_at']),
            ],
        ];
    }
}
