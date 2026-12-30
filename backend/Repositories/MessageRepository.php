<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Database;
use App\Utils\DateFormatter;
use PDO;

/**
 * PDO repository for chat messages shared by REST ChatController and Ratchet ChatServer.
 * Mọi message trả ra đều qua normalize() để kiểu dữ liệu khớp docs/API_SPEC.md (int, bool, ISO 8601).
 * Phụ trách: TV5.
 */
class MessageRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function create(int $matchId, int $senderId, string $content, string $type = 'text'): array
    {
        $stmt = $this->db->prepare(
            'INSERT INTO messages (match_id, sender_id, content, message_type, is_read)
             VALUES (:match_id, :sender_id, :content, :message_type, 0)'
        );
        $stmt->execute([
            'match_id' => $matchId,
            'sender_id' => $senderId,
            'content' => $content,
            'message_type' => $type,
        ]);

        return $this->findById((int) $this->db->lastInsertId()) ?? [];
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, match_id, sender_id, content, message_type, is_read, read_at, created_at
             FROM messages
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? self::normalize($row) : null;
    }

    /** Lịch sử tin nhắn (cũ -> mới), cursor pagination bằng before_id. */
    public function getByMatchId(int $matchId, int $limit = 50, ?int $beforeId = null): array
    {
        $sql = 'SELECT id, match_id, sender_id, content, message_type, is_read, read_at, created_at
                FROM messages
                WHERE match_id = :match_id';

        if ($beforeId !== null) {
            $sql .= ' AND id < :before_id';
        }
        $sql .= ' ORDER BY id DESC LIMIT :limit';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':match_id', $matchId, PDO::PARAM_INT);
        if ($beforeId !== null) {
            $stmt->bindValue(':before_id', $beforeId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return array_reverse(array_map([self::class, 'normalize'], $stmt->fetchAll()));
    }

    public function markAsRead(int $matchId, int $readerId): int
    {
        $stmt = $this->db->prepare(
            'UPDATE messages
             SET is_read = 1, read_at = NOW()
             WHERE match_id = :match_id
               AND sender_id <> :reader_id
               AND is_read = 0'
        );
        $stmt->execute([
            'match_id' => $matchId,
            'reader_id' => $readerId,
        ]);

        return $stmt->rowCount();
    }

    /** Kiểm tra 2 user có đang chặn nhau (2 chiều) trong bảng blocks hay không. */
    public function isBlockedBetween(int $userA, int $userB): bool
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

    /** Cập nhật thời điểm hoạt động gần nhất của user. */
    public function touchLastActive(int $userId): void
    {
        $stmt = $this->db->prepare('UPDATE users SET last_active_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $userId]);
    }

    public static function normalize(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'match_id' => (int) $row['match_id'],
            'sender_id' => (int) $row['sender_id'],
            'content' => (string) $row['content'],
            'message_type' => (string) $row['message_type'],
            'is_read' => (int) $row['is_read'] === 1,
            'read_at' => DateFormatter::iso($row['read_at']),
            'created_at' => DateFormatter::iso($row['created_at']),
        ];
    }
}
