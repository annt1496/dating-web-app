<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\MatchRepository;
use App\Repositories\MessageRepository;
use App\Utils\ApiException;

/**
 * Business logic cho Chat REST API.
 * Phụ trách: TV5 (DATE-12).
 */
class ChatService
{
    private const ALLOWED_TYPES = ['text', 'image', 'icebreaker'];
    private const MAX_CONTENT_LENGTH = 2000;

    private MatchRepository $matchRepo;
    private MessageRepository $messageRepo;

    public function __construct(?MatchRepository $matchRepo = null, ?MessageRepository $messageRepo = null)
    {
        $this->matchRepo = $matchRepo ?? new MatchRepository();
        $this->messageRepo = $messageRepo ?? new MessageRepository();
    }

    /**
     * Gửi tin nhắn qua REST fallback (hỗ trợ text, image, icebreaker).
     */
    public function sendMessage(int $matchId, int $senderId, array $body): array
    {
        $content = trim((string) ($body['content'] ?? ''));
        $messageType = (string) ($body['message_type'] ?? 'text');

        $errors = [];
        if ($content === '') {
            $errors['content'] = 'Nội dung tin nhắn không được để trống';
        } elseif (mb_strlen($content) > self::MAX_CONTENT_LENGTH) {
            $errors['content'] = 'Tin nhắn tối đa ' . self::MAX_CONTENT_LENGTH . ' ký tự';
        }

        if (!in_array($messageType, self::ALLOWED_TYPES, true)) {
            $errors['message_type'] = 'Loại tin nhắn phải là text, image hoặc icebreaker';
        }

        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu tin nhắn không hợp lệ', 422, $errors);
        }

        $match = $this->matchRepo->isUserInActiveMatch($matchId, $senderId);
        if ($match === null) {
            throw new ApiException('FORBIDDEN', 'Bạn không thuộc cuộc trò chuyện này hoặc match đã bị hủy', 403);
        }

        $partnerId = ((int) $match['user_one_id'] === $senderId)
            ? (int) $match['user_two_id']
            : (int) $match['user_one_id'];

        if ($this->messageRepo->isBlockedBetween($senderId, $partnerId)) {
            throw new ApiException('FORBIDDEN', 'Không thể gửi tin nhắn vì một trong hai người đã chặn nhau', 403);
        }

        $message = $this->messageRepo->create($matchId, $senderId, $content, $messageType);
        $this->messageRepo->touchLastActive($senderId);

        return $message;
    }
}
