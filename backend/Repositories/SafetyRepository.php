<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Database;
use App\Utils\DateFormatter;
use PDO;
use Throwable;

/**
 * PDO repository for `blocks` and `reports` tables (DATE-2, DATE-3, DATE-17).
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

    /** Kiểm tra quyền & trạng thái hiện tại trong DB (tránh token admin cũ sau khi bị khóa/hạ quyền). */
    public function isActiveAdmin(int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1
             FROM users
             WHERE id = :id
               AND role = 'admin'
               AND is_active = 1
             LIMIT 1"
        );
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

    /**
     * Lấy danh sách tố cáo cho Admin (DATE-17), hỗ trợ lọc theo status + phân trang.
     * Dùng LEFT JOIN với users, profiles và user_photos (is_primary = 1) để không mất tố cáo
     * khi user chưa có ảnh đại diện hoặc thiếu hồ sơ.
     */
    public function listReportsForAdmin(?string $status = null, int $limit = 50, int $offset = 0): array
    {
        $sql = 'SELECT
                    r.id,
                    r.reporter_id,
                    r.reported_id,
                    r.reason,
                    r.description,
                    r.status,
                    r.created_at,
                    r.updated_at,
                    u_rep.email AS reporter_email,
                    p_rep.display_name AS reporter_display_name,
                    u_tar.email AS reported_email,
                    u_tar.role AS reported_role,
                    u_tar.is_active AS reported_is_active,
                    p_tar.display_name AS reported_display_name,
                    MAX(up_tar.image_url) AS reported_avatar_url
                FROM reports r
                LEFT JOIN users u_rep ON u_rep.id = r.reporter_id
                LEFT JOIN profiles p_rep ON p_rep.user_id = r.reporter_id
                LEFT JOIN users u_tar ON u_tar.id = r.reported_id
                LEFT JOIN profiles p_tar ON p_tar.user_id = r.reported_id
                LEFT JOIN user_photos up_tar ON up_tar.user_id = r.reported_id AND up_tar.is_primary = 1';

        if ($status !== null) {
            $sql .= ' WHERE r.status = :status';
        }

        $sql .= ' GROUP BY
                    r.id, r.reporter_id, r.reported_id, r.reason, r.description, r.status,
                    r.created_at, r.updated_at,
                    u_rep.email, p_rep.display_name,
                    u_tar.email, u_tar.role, u_tar.is_active, p_tar.display_name
                  ORDER BY r.created_at DESC, r.id DESC
                  LIMIT :limit OFFSET :offset';

        $stmt = $this->db->prepare($sql);
        if ($status !== null) {
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return array_map([self::class, 'formatAdminReportRow'], $stmt->fetchAll());
    }

    /** Đếm tổng số tố cáo theo từng trạng thái cho dashboard Admin. */
    public function getReportStatusSummary(): array
    {
        $summary = [
            'pending' => 0,
            'reviewed' => 0,
            'resolved' => 0,
            'dismissed' => 0,
            'total' => 0,
        ];

        $stmt = $this->db->query('SELECT status, COUNT(*) AS cnt FROM reports GROUP BY status');
        foreach ($stmt->fetchAll() as $row) {
            $key = (string) $row['status'];
            $count = (int) $row['cnt'];
            if (array_key_exists($key, $summary)) {
                $summary[$key] = $count;
            }
            $summary['total'] += $count;
        }

        return $summary;
    }

    public function findAdminReportById(int $reportId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT
                r.id,
                r.reporter_id,
                r.reported_id,
                r.reason,
                r.description,
                r.status,
                r.created_at,
                r.updated_at,
                u_rep.email AS reporter_email,
                p_rep.display_name AS reporter_display_name,
                u_tar.email AS reported_email,
                u_tar.role AS reported_role,
                u_tar.is_active AS reported_is_active,
                p_tar.display_name AS reported_display_name,
                MAX(up_tar.image_url) AS reported_avatar_url
             FROM reports r
             LEFT JOIN users u_rep ON u_rep.id = r.reporter_id
             LEFT JOIN profiles p_rep ON p_rep.user_id = r.reporter_id
             LEFT JOIN users u_tar ON u_tar.id = r.reported_id
             LEFT JOIN profiles p_tar ON p_tar.user_id = r.reported_id
             LEFT JOIN user_photos up_tar ON up_tar.user_id = r.reported_id AND up_tar.is_primary = 1
             WHERE r.id = :id
             GROUP BY
                r.id, r.reporter_id, r.reported_id, r.reason, r.description, r.status,
                r.created_at, r.updated_at,
                u_rep.email, p_rep.display_name,
                u_tar.email, u_tar.role, u_tar.is_active, p_tar.display_name
             LIMIT 1'
        );
        $stmt->execute(['id' => $reportId]);
        $row = $stmt->fetch();

        return $row !== false ? self::formatAdminReportRow($row) : null;
    }

    /**
     * Cập nhật trạng thái tố cáo và tùy chọn khóa tài khoản vi phạm (users.is_active = 0)
     * trong cùng 1 PDO transaction (DATE-17).
     *
     * @return array{report: array, user_locked: bool}
     */
    public function updateReportStatusAndLockUser(int $reportId, int $reportedUserId, string $status, bool $lockUser): array
    {
        $this->db->beginTransaction();

        try {
            $reportStmt = $this->db->prepare(
                'UPDATE reports
                 SET status = :status, updated_at = NOW()
                 WHERE id = :id'
            );
            $reportStmt->execute([
                'status' => $status,
                'id' => $reportId,
            ]);

            $userLocked = false;
            if ($lockUser) {
                $userStmt = $this->db->prepare(
                    'UPDATE users
                     SET is_active = 0, updated_at = NOW()
                     WHERE id = :reported_id'
                );
                $userStmt->execute(['reported_id' => $reportedUserId]);
                $userLocked = true;
            }

            $this->db->commit();

            return [
                'report' => $this->findAdminReportById($reportId) ?? [
                    'id' => $reportId,
                    'status' => $status,
                ],
                'user_locked' => $userLocked,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private static function formatAdminReportRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'reason' => (string) $row['reason'],
            'description' => $row['description'],
            'status' => (string) $row['status'],
            'created_at' => DateFormatter::iso($row['created_at']),
            'updated_at' => DateFormatter::iso($row['updated_at']),
            'reporter' => [
                'user_id' => (int) $row['reporter_id'],
                'email' => (string) ($row['reporter_email'] ?? ''),
                'display_name' => (string) ($row['reporter_display_name'] ?? ''),
            ],
            'reported' => [
                'user_id' => (int) $row['reported_id'],
                'email' => (string) ($row['reported_email'] ?? ''),
                'display_name' => (string) ($row['reported_display_name'] ?? ''),
                'role' => (string) ($row['reported_role'] ?? 'user'),
                'is_active' => (int) ($row['reported_is_active'] ?? 0) === 1,
                'avatar_url' => $row['reported_avatar_url'],
            ],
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
