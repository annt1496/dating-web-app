<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\MatchRepository;
use App\Services\DiscoveryService;
use App\Utils\ApiException;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Discovery, Swipes & Matches endpoints.
 * Phụ trách: TV3 (xem docs/TASKS.md).
 * `GET /discovery`, `POST /swipes`, `GET /matches` đã hoàn thiện; `DELETE /matches/{matchId}` thuộc Sprint 2 (DATE-20).
 */
class DiscoveryController
{
    private DiscoveryService $discoveryService;

    public function __construct(?DiscoveryService $discoveryService = null)
    {
        $this->discoveryService = $discoveryService ?? new DiscoveryService();
    }

    /** GET /discovery (DATE-8) */
    public function candidates(array $params, array $authUser): void
    {
        if (isset($_GET['gender']) && !is_string($_GET['gender'])) {
            throw new ApiException('BAD_REQUEST', 'Tham số gender phải là chuỗi', 400);
        }
        if (isset($_GET['city']) && !is_string($_GET['city'])) {
            throw new ApiException('BAD_REQUEST', 'Tham số city phải là chuỗi', 400);
        }

        $queryParams = [
            'min_age' => Request::queryInt('min_age'),
            'max_age' => Request::queryInt('max_age'),
            'gender' => isset($_GET['gender']) ? $_GET['gender'] : null,
            'city' => isset($_GET['city']) ? $_GET['city'] : null,
            'limit' => Request::queryInt('limit', 20, 1, 50),
        ];

        $data = $this->discoveryService->getCandidates((int) $authUser['user_id'], $queryParams);
        Response::success($data, 'Lấy danh sách gợi ý thành công');
    }

    /** POST /swipes (DATE-9) */
    public function swipe(array $params, array $authUser): void
    {
        $input = Request::jsonBody();
        $result = $this->discoveryService->swipe((int) $authUser['user_id'], $input);

        $message = $result['matched']
            ? 'Chúc mừng! Bạn đã có một Match mới'
            : 'Đã ghi nhận lượt tương tác';

        Response::success($result, $message);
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
