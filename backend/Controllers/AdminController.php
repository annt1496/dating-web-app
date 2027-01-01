<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Services\SafetyService;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Admin moderation endpoints (xử lý tố cáo & khóa tài khoản vi phạm — DATE-17).
 * Chỉ tài khoản role = 'admin' được truy cập.
 * Phụ trách: TV1 (xem docs/TASKS.md).
 */
class AdminController
{
    private SafetyService $safetyService;

    public function __construct()
    {
        $this->safetyService = new SafetyService();
    }

    /** GET /api/v1/admin/reports?status=pending&limit=50&offset=0 */
    public function listReports(array $params, array $authUser): void
    {
        AuthMiddleware::requireAdmin($authUser);

        $status = isset($_GET['status']) ? (string) $_GET['status'] : null;
        $limit = Request::queryInt('limit', 50, 1, 100);
        $offset = Request::queryInt('offset', 0, 0);

        $result = $this->safetyService->listReportsForAdmin(
            (int) $authUser['user_id'],
            $status,
            $limit,
            $offset
        );

        Response::success($result, 'Lấy danh sách tố cáo thành công');
    }

    /** PATCH /api/v1/admin/reports/{reportId} — body: { status, lock_user } */
    public function updateReport(array $params, array $authUser): void
    {
        AuthMiddleware::requireAdmin($authUser);

        $reportId = Request::routeId($params, 'reportId');
        $result = $this->safetyService->updateReportByAdmin(
            (int) $authUser['user_id'],
            $reportId,
            Request::jsonBody()
        );

        $message = $result['user_locked']
            ? 'Đã cập nhật tố cáo và khóa tài khoản vi phạm thành công'
            : 'Đã cập nhật trạng thái tố cáo thành công';

        Response::success($result, $message);
    }
}
