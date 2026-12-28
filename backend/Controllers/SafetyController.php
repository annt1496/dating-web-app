<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\SafetyService;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Safety endpoints for blocking and reporting users (DATE-2, DATE-3).
 * Phụ trách: TV1.
 */
class SafetyController
{
    private SafetyService $safetyService;

    public function __construct()
    {
        $this->safetyService = new SafetyService();
    }

    /** GET /api/v1/blocks */
    public function listBlocks(array $params, array $authUser): void
    {
        $result = $this->safetyService->listBlocks((int) $authUser['user_id']);
        Response::success($result, 'Lấy danh sách người dùng đã chặn thành công');
    }

    /** POST /api/v1/blocks */
    public function blockUser(array $params, array $authUser): void
    {
        $result = $this->safetyService->blockUser((int) $authUser['user_id'], Request::jsonBody());
        Response::success($result, 'Đã chặn người dùng thành công', 201);
    }

    /** DELETE /api/v1/blocks/{blockedId} */
    public function unblockUser(array $params, array $authUser): void
    {
        $blockedId = Request::routeId($params, 'blockedId');
        $result = $this->safetyService->unblockUser((int) $authUser['user_id'], $blockedId);
        Response::success($result, 'Đã bỏ chặn người dùng thành công');
    }

    /** POST /api/v1/reports */
    public function reportUser(array $params, array $authUser): void
    {
        $result = $this->safetyService->reportUser((int) $authUser['user_id'], Request::jsonBody());
        Response::success($result, 'Đã gửi tố cáo vi phạm thành công', 201);
    }
}
