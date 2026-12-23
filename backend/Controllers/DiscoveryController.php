<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\MatchRepository;
use App\Utils\ApiException;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Discovery, Swipes & Matches endpoints.
 * Phụ trách: TV3 (xem docs/TASKS.md). `GET /matches` đã chạy thật, các endpoint còn lại trả 501 cho tới khi hoàn thiện.
 */
class DiscoveryController
{
    /** GET /discovery — TODO TV3 (tạo DiscoveryService + DiscoveryRepository) */
    public function candidates(array $params, array $authUser): void
    {
        throw ApiException::notImplemented('GET /discovery', 'TV3');
    }

    /** POST /swipes — TODO TV3 (transaction upsert swipes + tạo matches khi like 2 chiều) */
    public function swipe(array $params, array $authUser): void
    {
        throw ApiException::notImplemented('POST /swipes', 'TV3');
    }

    /** GET /matches */
    public function matches(array $params, array $authUser): void
    {
        $matches = (new MatchRepository())->getMatchesForUser((int) $authUser['user_id']);
        Response::success(['matches' => $matches], 'Lấy danh sách match thành công');
    }

    /** DELETE /matches/{matchId} — TODO TV3 (status = 'unmatched') */
    public function unmatch(array $params, array $authUser): void
    {
        Request::routeId($params, 'matchId');
        throw ApiException::notImplemented('DELETE /matches/{matchId}', 'TV3');
    }
}
