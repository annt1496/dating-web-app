<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\MatchRepository;
use App\Repositories\MessageRepository;
use App\Services\ChatService;
use App\Utils\ApiException;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Chat history & read status REST endpoints.
 * Phụ trách: TV5 (xem docs/TASKS.md).
 */
class ChatController
{
    /** GET /matches/{matchId}/messages?limit=50&before_id= */
    public function messages(array $params, array $authUser): void
    {
        $matchId = Request::routeId($params, 'matchId');
        $this->assertMember($matchId, (int) $authUser['user_id']);

        $limit = Request::queryInt('limit', 50, 1, 100);
        $beforeId = Request::queryInt('before_id', null, 1);

        Response::success([
            'match_id' => $matchId,
            'messages' => (new MessageRepository())->getByMatchId($matchId, $limit, $beforeId),
        ], 'Lấy lịch sử tin nhắn thành công');
    }

    /** PATCH /matches/{matchId}/messages/read */
    public function markRead(array $params, array $authUser): void
    {
        $userId = (int) $authUser['user_id'];
        $matchId = Request::routeId($params, 'matchId');
        $this->assertMember($matchId, $userId);

        $updatedCount = (new MessageRepository())->markAsRead($matchId, $userId);
        Response::success(['updated_count' => $updatedCount], 'Đã đánh dấu tin nhắn đã đọc');
    }

    /** POST /matches/{matchId}/messages — fallback REST hoặc upload ảnh chat (multipart/form-data) */
    public function sendMessage(array $params, array $authUser): void
    {
        $matchId = Request::routeId($params, 'matchId');
        $userId = (int) $authUser['user_id'];
        $chatService = new ChatService();

        $file = $_FILES['image'] ?? $_FILES['photo'] ?? null;
        if (is_array($file)) {
            $message = $chatService->sendImageMessage($matchId, $userId, $file);
        } else {
            $message = $chatService->sendMessage($matchId, $userId, Request::jsonBody());
        }

        Response::success(['message' => $message], 'Gửi tin nhắn thành công', 201);
    }

    private function assertMember(int $matchId, int $userId): void
    {
        if ((new MatchRepository())->isUserInActiveMatch($matchId, $userId) === null) {
            throw new ApiException('FORBIDDEN', 'Bạn không thuộc cuộc trò chuyện này hoặc match đã bị hủy', 403);
        }
    }
}
