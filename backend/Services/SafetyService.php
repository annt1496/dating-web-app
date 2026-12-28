<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SafetyRepository;
use App\Utils\ApiException;
use PDOException;

/**
 * Business logic & validation for user Blocking and Reporting (DATE-2, DATE-3).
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
}
