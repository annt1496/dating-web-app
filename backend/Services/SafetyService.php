<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SafetyRepository;
use App\Utils\ApiException;
use PDOException;

/**
 * Business logic & validation for user Blocking, Reporting & Admin Moderation (DATE-2, DATE-3, DATE-17).
 * Phụ trách: TV1.
 */
class SafetyService
{
    public const REPORT_REASONS = [
        'spam',
        'harassment',
        'fake_profile',
        'inappropriate_content',
        'other',
    ];

    public const REPORT_STATUSES = [
        'pending',
        'reviewed',
        'resolved',
        'dismissed',
    ];

    private const MAX_BLOCK_REASON_LENGTH = 255;
    private const MAX_REPORT_DESCRIPTION_LENGTH = 1000;

    private SafetyRepository $safetyRepo;

    public function __construct(?SafetyRepository $safetyRepo = null)
    {
        $this->safetyRepo = $safetyRepo ?? new SafetyRepository();
    }

    public function listBlocks(int $blockerId): array
    {
        return [
            'blocks' => $this->safetyRepo->listBlockedUsers($blockerId),
        ];
    }

    public function blockUser(int $blockerId, array $input): array
    {
        $errors = [];

        $blockedId = filter_var($input['blocked_id'] ?? null, FILTER_VALIDATE_INT);
        if ($blockedId === false || $blockedId <= 0) {
            $errors['blocked_id'] = 'blocked_id phải là số nguyên dương';
        } elseif ($blockedId === $blockerId) {
            $errors['blocked_id'] = 'Bạn không thể tự chặn chính mình';
        }

        $reason = null;
        if (array_key_exists('reason', $input) && $input['reason'] !== null) {
            if (!is_string($input['reason'])) {
                $errors['reason'] = 'Lý do chặn phải là chuỗi ký tự';
            } else {
                $trimmed = trim($input['reason']);
                if (mb_strlen($trimmed) > self::MAX_BLOCK_REASON_LENGTH) {
                    $errors['reason'] = 'Lý do chặn tối đa 255 ký tự';
                }
                $reason = $trimmed !== '' ? $trimmed : null;
            }
        }

        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu chặn người dùng không hợp lệ', 422, $errors);
        }

        if (!$this->safetyRepo->userExists($blockedId)) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy người dùng cần chặn', 404);
        }

        if ($this->safetyRepo->isBlocked($blockerId, $blockedId)) {
            throw new ApiException('CONFLICT', 'Bạn đã chặn người dùng này trước đó rồi', 409);
        }

        try {
            return $this->safetyRepo->createBlockAndUnmatch($blockerId, $blockedId, $reason);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ApiException('CONFLICT', 'Bạn đã chặn người dùng này trước đó rồi', 409);
            }
            throw $e;
        }
    }

    public function unblockUser(int $blockerId, int $blockedId): array
    {
        if ($blockedId === $blockerId) {
            throw new ApiException('VALIDATION_ERROR', 'Không thể bỏ chặn chính mình', 422, [
                'blockedId' => 'blockedId không hợp lệ',
            ]);
        }

        if (!$this->safetyRepo->deleteBlock($blockerId, $blockedId)) {
            throw new ApiException('NOT_FOUND', 'Người dùng này không có trong danh sách đã chặn', 404);
        }

        return [
            'unblocked' => true,
            'blocked_id' => $blockedId,
        ];
    }

    public function reportUser(int $reporterId, array $input): array
    {
        $errors = [];

        $reportedId = filter_var($input['reported_id'] ?? null, FILTER_VALIDATE_INT);
        if ($reportedId === false || $reportedId <= 0) {
            $errors['reported_id'] = 'reported_id phải là số nguyên dương';
        } elseif ($reportedId === $reporterId) {
            $errors['reported_id'] = 'Bạn không thể tự tố cáo chính mình';
        }

        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if ($reason === '' || !in_array($reason, self::REPORT_REASONS, true)) {
            $errors['reason'] = 'Lý do tố cáo phải là một trong: ' . implode(', ', self::REPORT_REASONS);
        }

        $description = null;
        if (array_key_exists('description', $input) && $input['description'] !== null) {
            if (!is_string($input['description'])) {
                $errors['description'] = 'Mô tả chi tiết phải là chuỗi ký tự';
            } else {
                $trimmed = trim($input['description']);
                if (mb_strlen($trimmed) > self::MAX_REPORT_DESCRIPTION_LENGTH) {
                    $errors['description'] = 'Mô tả chi tiết tối đa 1000 ký tự';
                }
                $description = $trimmed !== '' ? $trimmed : null;
            }
        }

        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu tố cáo không hợp lệ', 422, $errors);
        }

        if (!$this->safetyRepo->userExists($reportedId)) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy người dùng bị tố cáo', 404);
        }

        $report = $this->safetyRepo->createReport($reporterId, $reportedId, $reason, $description);

        return [
            'report' => $report,
        ];
    }

    /**
     * Lấy danh sách tố cáo cho Admin (DATE-17).
     * Hỗ trợ lọc tùy chọn theo status (pending | reviewed | resolved | dismissed).
     */
    public function listReportsForAdmin(int $adminUserId, ?string $status = null, int $limit = 50, int $offset = 0): array
    {
        $this->assertActiveAdminInDb($adminUserId);

        $normalizedStatus = null;
        if ($status !== null && trim($status) !== '') {
            $normalizedStatus = trim($status);
            if (!in_array($normalizedStatus, self::REPORT_STATUSES, true)) {
                throw new ApiException(
                    'VALIDATION_ERROR',
                    'Tham số lọc status không hợp lệ',
                    422,
                    ['status' => 'Trạng thái phải là một trong: ' . implode(', ', self::REPORT_STATUSES)]
                );
            }
        }

        return [
            'reports' => $this->safetyRepo->listReportsForAdmin($normalizedStatus, $limit, $offset),
            'summary' => $this->safetyRepo->getReportStatusSummary(),
        ];
    }

    /**
     * Admin duyệt trạng thái tố cáo và tùy chọn khóa tài khoản vi phạm (DATE-17).
     */
    public function updateReportByAdmin(int $adminUserId, int $reportId, array $input): array
    {
        $this->assertActiveAdminInDb($adminUserId);

        $errors = [];

        $status = is_string($input['status'] ?? null) ? trim($input['status']) : '';
        if ($status === '' || !in_array($status, self::REPORT_STATUSES, true)) {
            $errors['status'] = 'Trạng thái xử lý phải là một trong: ' . implode(', ', self::REPORT_STATUSES);
        }

        $lockUser = false;
        if (array_key_exists('lock_user', $input)) {
            if (!is_bool($input['lock_user'])) {
                $errors['lock_user'] = 'lock_user phải là kiểu boolean (true hoặc false)';
            } else {
                $lockUser = $input['lock_user'];
            }
        }

        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu xử lý tố cáo không hợp lệ', 422, $errors);
        }

        $existingReport = $this->safetyRepo->findAdminReportById($reportId);
        if ($existingReport === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy đơn tố cáo này', 404);
        }

        $reportedUserId = (int) $existingReport['reported']['user_id'];
        $reportedRole = (string) ($existingReport['reported']['role'] ?? 'user');

        if ($lockUser && ($reportedRole === 'admin' || $reportedUserId === $adminUserId)) {
            throw new ApiException('FORBIDDEN', 'Không thể khóa tài khoản quản trị viên', 403);
        }

        return $this->safetyRepo->updateReportStatusAndLockUser($reportId, $reportedUserId, $status, $lockUser);
    }

    private function assertActiveAdminInDb(int $adminUserId): void
    {
        if (!$this->safetyRepo->isActiveAdmin($adminUserId)) {
            throw new ApiException('FORBIDDEN', 'Tài khoản quản trị không hợp lệ hoặc đã bị khóa', 403);
        }
    }
}
