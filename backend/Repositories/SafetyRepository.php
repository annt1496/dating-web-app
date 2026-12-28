<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Database;
use App\Utils\DateFormatter;
use PDO;
use Throwable;

/**
 * PDO repository for `blocks` and `reports` tables (DATE-2, DATE-3).
 * Phụ trách: TV1.
 */
class SafetyRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function userExists(int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);

        return $stmt->fetchColumn() !== false;
    }

    public function isBlocked(int $blockerId, int $blockedId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1
             FROM blocks
             WHERE blocker_id = :blocker_id
               AND blocked_id = :blocked_id
             LIMIT 1'
        );
        $stmt->execute([
            'blocker_id' => $blockerId,
            'blocked_id' => $blockedId,
        ]);

        return $stmt->fetchColumn() !== false;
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

    /**
     * Lấy danh sách người bị chặn của $blockerId.
     * Dùng LEFT JOIN với profiles và user_photos (is_primary = 1) để không mất bản ghi
     * khi người bị chặn chưa tải ảnh đại diện.
     */
    public function listBlockedUsers(int $blockerId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                b.id,
                b.blocked_id,
                b.reason,
                b.created_at,
                p.display_name,
                p.city,
                MAX(up.image_url) AS avatar_url
             FROM blocks b
             LEFT JOIN profiles p
                ON p.user_id = b.blocked_id
             LEFT JOIN user_photos up
                ON up.user_id = b.blocked_id AND up.is_primary = 1
             WHERE b.blocker_id = :blocker_id
             GROUP BY b.id, b.blocked_id, b.reason, b.created_at, p.display_name, p.city
             ORDER BY b.created_at DESC, b.id DESC'
        );
        $stmt->execute(['blocker_id' => $blockerId]);

        return array_map([self::class, 'formatBlockRow'], $stmt->fetchAll());
    }

    public function findBlockById(int $blockId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT
                b.id,
                b.blocked_id,
                b.reason,
                b.created_at,
                p.display_name,
                p.city,
                MAX(up.image_url) AS avatar_url
             FROM blocks b
             LEFT JOIN profiles p
                ON p.user_id = b.blocked_id
             LEFT JOIN user_photos up
                ON up.user_id = b.blocked_id AND up.is_primary = 1
             WHERE b.id = :id
             GROUP BY b.id, b.blocked_id, b.reason, b.created_at, p.display_name, p.city
             LIMIT 1'
        );
        $stmt->execute(['id' => $blockId]);
        $row = $stmt->fetch();

        return $row !== false ? self::formatBlockRow($row) : null;
    }

    /**
     * Chặn người dùng và tự động chuyển match (nếu đang active) sang 'unmatched' trong 1 PDO transaction.
     *
     * @return array{block: array, unmatched_match: bool}
     */
    public function createBlockAndUnmatch(int $blockerId, int $blockedId, ?string $reason): array
    {
        $this->db->beginTransaction();

        try {
            $insertStmt = $this->db->prepare(
                'INSERT INTO blocks (blocker_id, blocked_id, reason)
                 VALUES (:blocker_id, :blocked_id, :reason)'
            );
            $insertStmt->execute([
                'blocker_id' => $blockerId,
                'blocked_id' => $blockedId,
                'reason' => $reason,
            ]);

            $blockId = (int) $this->db->lastInsertId();

            $userOne = min($blockerId, $blockedId);
            $userTwo = max($blockerId, $blockedId);

            $matchStmt = $this->db->prepare(
                "UPDATE matches
                 SET status = 'unmatched'
                 WHERE user_one_id = :user_one_id
                   AND user_two_id = :user_two_id
                   AND status = 'active'"
            );
            $matchStmt->execute([
                'user_one_id' => $userOne,
                'user_two_id' => $userTwo,
            ]);
            $unmatchedMatch = $matchStmt->rowCount() > 0;

            $this->db->commit();

            return [
                'block' => $this->findBlockById($blockId) ?? [
                    'id' => $blockId,
                    'blocked_id' => $blockedId,
                    'display_name' => '',
                    'city' => '',
                    'avatar_url' => null,
                    'reason' => $reason,
                    'created_at' => date(DATE_ATOM),
                ],
                'unmatched_match' => $unmatchedMatch,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function deleteBlock(int $blockerId, int $blockedId): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM blocks
             WHERE blocker_id = :blocker_id
               AND blocked_id = :blocked_id'
        );
        $stmt->execute([
            'blocker_id' => $blockerId,
            'blocked_id' => $blockedId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function createReport(int $reporterId, int $reportedId, string $reason, ?string $description): array
    {
        $stmt = $this->db->prepare(
            "INSERT INTO reports (reporter_id, reported_id, reason, description, status)
             VALUES (:reporter_id, :reported_id, :reason, :description, 'pending')"
        );
        $stmt->execute([
            'reporter_id' => $reporterId,
            'reported_id' => $reportedId,
            'reason' => $reason,
            'description' => $description,
        ]);

        $reportId = (int) $this->db->lastInsertId();

        $fetchStmt = $this->db->prepare(
            'SELECT id, reporter_id, reported_id, reason, description, status, created_at
             FROM reports
             WHERE id = :id
             LIMIT 1'
        );
        $fetchStmt->execute(['id' => $reportId]);
        $row = $fetchStmt->fetch();

        return $row !== false ? self::formatReportRow($row) : [
            'id' => $reportId,
            'reporter_id' => $reporterId,
            'reported_id' => $reportedId,
            'reason' => $reason,
            'description' => $description,
            'status' => 'pending',
            'created_at' => date(DATE_ATOM),
        ];
    }

    private static function formatBlockRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'blocked_id' => (int) $row['blocked_id'],
            'display_name' => (string) ($row['display_name'] ?? ''),
            'city' => (string) ($row['city'] ?? ''),
            'avatar_url' => $row['avatar_url'],
            'reason' => $row['reason'],
            'created_at' => DateFormatter::iso($row['created_at']),
        ];
    }

    private static function formatReportRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'reporter_id' => (int) $row['reporter_id'],
            'reported_id' => (int) $row['reported_id'],
            'reason' => (string) $row['reason'],
            'description' => $row['description'],
            'status' => (string) $row['status'],
            'created_at' => DateFormatter::iso($row['created_at']),
        ];
    }
}
