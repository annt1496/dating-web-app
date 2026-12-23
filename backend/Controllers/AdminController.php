<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Utils\ApiException;
use App\Utils\Request;

/**
 * Admin moderation endpoints (xử lý tố cáo). Chỉ tài khoản role = 'admin' được truy cập.
 * Phụ trách: TV1 (xem docs/TASKS.md).
 */
class AdminController
{
    /** GET /admin/reports?status=pending */
    public function listReports(array $params, array $authUser): void
    {
        AuthMiddleware::requireAdmin($authUser);
        throw ApiException::notImplemented('GET /admin/reports', 'TV1');
    }

    /** PATCH /admin/reports/{reportId} — body: { status, lock_user } */
    public function updateReport(array $params, array $authUser): void
    {
        AuthMiddleware::requireAdmin($authUser);
        Request::routeId($params, 'reportId');
        throw ApiException::notImplemented('PATCH /admin/reports/{reportId}', 'TV1');
    }
}
