<?php

declare(strict_types=1);

namespace App\WebSocket;

use App\Config\Database;
use App\Repositories\MatchRepository;
use App\Repositories\MessageRepository;
use App\Services\JwtService;
use Ratchet\ConnectionInterface;
use Ratchet\MessageComponentInterface;
use Throwable;

/**
 * Ratchet WebSocket server handling real-time 1-1 chat between matched users.
 * Phụ trách: TV5 (xem docs/TASKS.md).
 *
 * TODO TV5: chặn chat:send khi 2 người có quan hệ `blocks`; phát event `match:new` khi có match mới.
 */
class ChatServer implements MessageComponentInterface
{
    /** @var array<int, array<int, ConnectionInterface>> Map user_id => [resourceId => ConnectionInterface] */
    private array $userConnections = [];

    /** @var array<int, int> Map resourceId => user_id */
    private array $connUserMap = [];

    private JwtService $jwtService;
    private MatchRepository $matchRepo;
    private MessageRepository $messageRepo;
    private string $logFile;

    public function __construct()
    {
        $this->jwtService = new JwtService();
        $this->matchRepo = new MatchRepository();
        $this->messageRepo = new MessageRepository();
        $this->logFile = dirname(__DIR__) . '/storage/logs/ws.log';
    }

    public function onOpen(ConnectionInterface $conn): void
    {
        $queryString = $conn->httpRequest->getUri()->getQuery();
        parse_str($queryString, $queryParams);
        $token = trim((string) ($queryParams['token'] ?? ''));

        if ($token === '') {
            $this->sendEvent($conn, 'error', [
                'code' => 'UNAUTHORIZED',
                'message' => 'Thiếu JWT token khi kết nối WebSocket',
            ]);
            $conn->close(4001);
            return;
        }

        try {
            $payload = $this->jwtService->verifyToken($token);
            $userId = (int) ($payload->sub ?? 0);
            if ($userId <= 0) {
                throw new \RuntimeException('Invalid user ID');
            }

            $resourceId = $conn->resourceId;
            $this->connUserMap[$resourceId] = $userId;
            $this->userConnections[$userId][$resourceId] = $conn;

            $this->ensureDatabaseConnection();
            $this->messageRepo->touchLastActive($userId);
            $this->writeLog('INFO', "User #{$userId} connected (conn #{$resourceId})");

            $this->sendEvent($conn, 'auth:connected', [
                'user_id' => $userId,
                'connected_at' => date(DATE_ATOM),
            ]);
        } catch (Throwable) {
            $this->writeLog('WARN', "Unauthorized WebSocket connection rejected (conn #{$conn->resourceId})");
            $this->sendEvent($conn, 'error', [
                'code' => 'UNAUTHORIZED',
                'message' => 'Token WebSocket không hợp lệ hoặc đã hết hạn',
            ]);
            $conn->close(4001);
        }
    }

    public function onMessage(ConnectionInterface $from, $msg): void
    {
        $userId = $this->connUserMap[$from->resourceId] ?? null;
        if ($userId === null) {
            return;
        }

        $data = json_decode((string) $msg, true);
        if (!is_array($data) || empty($data['event'])) {
            $this->sendEvent($from, 'error', [
                'code' => 'BAD_REQUEST',
                'message' => 'Payload WebSocket phải chứa field event',
            ]);
            return;
        }

        $event = (string) $data['event'];
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];

        if ($event === 'ping') {
            $this->sendEvent($from, 'pong', ['timestamp' => time()]);
            return;
        }

        try {
            // Tiến trình CLI chạy nhiều giờ: đảm bảo kết nối MySQL còn sống trước khi query
            $this->ensureDatabaseConnection();

            switch ($event) {
                case 'chat:send':
                    $this->handleChatSend($from, $userId, $payload);
                    break;

                case 'chat:typing':
                    $this->handleChatTyping($from, $userId, $payload);
                    break;

                case 'chat:read':
                    $this->handleChatRead($from, $userId, $payload);
                    break;

                default:
                    $this->sendEvent($from, 'error', [
                        'code' => 'BAD_REQUEST',
                        'message' => "Sự kiện không được hỗ trợ: {$event}",
                    ]);
            }
        } catch (Throwable $e) {
            // Không để 1 lỗi đơn lẻ làm đóng kết nối của người dùng hoặc crash server
            $this->writeLog('ERROR', "Event {$event} failed for user #{$userId}: {$e->getMessage()}");
            fwrite(STDERR, '[WebSocket] Lỗi xử lý sự kiện ' . $event . ': ' . $e->getMessage() . PHP_EOL);
            $this->sendEvent($from, 'error', [
                'code' => 'INTERNAL_SERVER_ERROR',
                'message' => 'Máy chủ chat gặp lỗi khi xử lý yêu cầu, vui lòng thử lại',
            ]);
        }
    }

    private function ensureDatabaseConnection(): void
    {
        if (Database::reconnectIfGone()) {
            // Repository giữ tham chiếu PDO cũ -> khởi tạo lại với kết nối mới
            $this->matchRepo = new MatchRepository();
            $this->messageRepo = new MessageRepository();
        }
    }

    public function onClose(ConnectionInterface $conn): void
    {
        $resourceId = $conn->resourceId;
        $userId = $this->connUserMap[$resourceId] ?? null;
        if ($userId !== null) {
            unset($this->userConnections[$userId][$resourceId]);
            if (empty($this->userConnections[$userId])) {
                unset($this->userConnections[$userId]);
            }
            $this->writeLog('INFO', "User #{$userId} disconnected (conn #{$resourceId})");
        }
        unset($this->connUserMap[$resourceId]);
    }

    public function onError(ConnectionInterface $conn, \Exception $e): void
    {
        $this->writeLog('ERROR', "Connection error (conn #{$conn->resourceId}): {$e->getMessage()}");
        fwrite(STDERR, "[WebSocket Error] {$e->getMessage()}\n");
        $conn->close();
    }

    private function handleChatSend(ConnectionInterface $from, int $senderId, array $payload): void
    {
        $matchId = (int) ($payload['match_id'] ?? 0);
        $content = trim((string) ($payload['content'] ?? ''));
        $messageType = (string) ($payload['message_type'] ?? 'text');
        $clientTempId = $payload['client_temp_id'] ?? null;

        if ($matchId <= 0 || $content === '') {
            $this->sendEvent($from, 'error', [
                'code' => 'VALIDATION_ERROR',
                'message' => 'match_id và content là bắt buộc',
            ]);
            return;
        }

        if (!in_array($messageType, ['text', 'image', 'icebreaker'], true)) {
            $messageType = 'text';
        }

        $match = $this->matchRepo->isUserInActiveMatch($matchId, $senderId);
        if ($match === null) {
            $this->sendEvent($from, 'error', [
                'code' => 'FORBIDDEN',
                'message' => 'Bạn không thuộc cuộc trò chuyện này hoặc đã hủy match',
            ]);
            return;
        }

        $partnerId = ((int) $match['user_one_id'] === $senderId)
            ? (int) $match['user_two_id']
            : (int) $match['user_one_id'];

        if ($this->messageRepo->isBlockedBetween($senderId, $partnerId)) {
            $this->writeLog('WARN', "Blocked chat:send attempt from user #{$senderId} to user #{$partnerId} in match #{$matchId}");
            $this->sendEvent($from, 'error', [
                'code' => 'FORBIDDEN',
                'message' => 'Không thể gửi tin nhắn vì một trong hai người đã chặn nhau',
            ]);
            return;
        }

        if (mb_strlen($content) > 2000) {
            $this->sendEvent($from, 'error', [
                'code' => 'VALIDATION_ERROR',
                'message' => 'Tin nhắn tối đa 2000 ký tự',
            ]);
            return;
        }

        $savedMessage = $this->messageRepo->create($matchId, $senderId, $content, $messageType);
        $this->messageRepo->touchLastActive($senderId);
        if ($clientTempId !== null) {
            $savedMessage['client_temp_id'] = $clientTempId;
        }

        // Broadcast to both sender (all open tabs) and partner
        $this->sendToUser($senderId, 'chat:message', $savedMessage);
        $this->sendToUser($partnerId, 'chat:message', $savedMessage);
    }

    private function handleChatTyping(ConnectionInterface $from, int $senderId, array $payload): void
    {
        $matchId = (int) ($payload['match_id'] ?? 0);
        $isTyping = (bool) ($payload['is_typing'] ?? false);

        $match = $this->matchRepo->isUserInActiveMatch($matchId, $senderId);
        if ($match === null) {
            return;
        }

        $partnerId = ((int) $match['user_one_id'] === $senderId)
            ? (int) $match['user_two_id']
            : (int) $match['user_one_id'];

        $this->sendToUser($partnerId, 'chat:typing', [
            'match_id' => $matchId,
            'user_id' => $senderId,
            'is_typing' => $isTyping,
        ]);
    }

    private function handleChatRead(ConnectionInterface $from, int $readerId, array $payload): void
    {
        $matchId = (int) ($payload['match_id'] ?? 0);
        $match = $this->matchRepo->isUserInActiveMatch($matchId, $readerId);
        if ($match === null) {
            return;
        }

        $this->messageRepo->markAsRead($matchId, $readerId);
        $partnerId = ((int) $match['user_one_id'] === $readerId)
            ? (int) $match['user_two_id']
            : (int) $match['user_one_id'];

        $receiptPayload = [
            'match_id' => $matchId,
            'reader_id' => $readerId,
            'read_at' => date(DATE_ATOM),
        ];

        // Đồng bộ trạng thái đã xem tới cả đối phương và các tab khác của chính người đọc
        $this->sendToUser($partnerId, 'chat:read_receipt', $receiptPayload);
        $this->sendToUser($readerId, 'chat:read_receipt', $receiptPayload);
    }

    private function sendToUser(int $userId, string $event, array $payload): void
    {
        if (empty($this->userConnections[$userId])) {
            return;
        }
        foreach ($this->userConnections[$userId] as $conn) {
            $this->sendEvent($conn, $event, $payload);
        }
    }

    private function sendEvent(ConnectionInterface $conn, string $event, array $payload): void
    {
        $conn->send(json_encode([
            'event' => $event,
            'payload' => $payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function writeLog(string $level, string $message): void
    {
        $dir = dirname($this->logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $line = sprintf("[%s] [%s] %s%s", date('Y-m-d H:i:s'), $level, $message, PHP_EOL);
        @file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);
    }
}
