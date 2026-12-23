<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Utils\ApiException;
use App\Utils\Request;

/**
 * Safety endpoints for blocking and reporting users.
 * Phụ trách: TV1 (xem docs/TASKS.md) — tạo SafetyService + SafetyRepository.
 */
class SafetyController
{
    /** GET /blocks */
    public function listBlocks(array $params, array $authUser): void
    {
        throw ApiException::notImplemented('GET /blocks', 'TV1');
    }

    /** POST /blocks — insert blocks + chuyển match giữa 2 người sang 'unmatched' trong 1 transaction */
    public function blockUser(array $params, array $authUser): void
    {
        throw ApiException::notImplemented('POST /blocks', 'TV1');
    }

    /** DELETE /blocks/{blockedId} */
    public function unblockUser(array $params, array $authUser): void
    {
        Request::routeId($params, 'blockedId');
        throw ApiException::notImplemented('DELETE /blocks/{blockedId}', 'TV1');
    }

    /** POST /reports */
    public function reportUser(array $params, array $authUser): void
    {
        throw ApiException::notImplemented('POST /reports', 'TV1');
    }
}
