<?php

declare(strict_types=1);

/*
 * HTTP entry point cho toàn bộ REST API: /api/v1/*
 * Chạy dev: C:\xampp\php\php.exe -S localhost:8000 -t public   (tại thư mục backend/)
 *
 * QUY ƯỚC NHÓM: File này do Nhóm trưởng (TV1) quản lý. Toàn bộ route trong docs/API_SPEC.md
 * đã được đăng ký sẵn -> các thành viên chỉ cần hiện thực Controller của mình, KHÔNG cần sửa file này.
 */

// Không in warning/notice ra response (XAMPP bật display_errors mặc định) -> tránh làm hỏng JSON
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', dirname(__DIR__) . '/storage/logs/php-error.log');

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    echo json_encode([
        'success' => false,
        'error' => [
            'code' => 'INTERNAL_SERVER_ERROR',
            'message' => 'Thiếu thư mục backend/vendor. Hãy chạy "composer install" (hoặc "php composer.phar install") trong thư mục backend/.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
require_once $autoload;

use App\Config\Env;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\ChatController;
use App\Controllers\DiscoveryController;
use App\Controllers\HealthController;
use App\Controllers\ProfileController;
use App\Controllers\SafetyController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Utils\ApiException;
use App\Utils\Response;
use App\Utils\Router;

Env::load(dirname(__DIR__));
CorsMiddleware::handle();

// Chuyển warning/notice thành exception để trả về JSON 500 chuẩn (bỏ qua deprecation của thư viện vendor)
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity) || ($severity & (E_DEPRECATED | E_USER_DEPRECATED))) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    $router = new Router();

    // ===== System =====
    $router->add('GET', '/api/v1/health', [HealthController::class, 'index']);

    // ===== Auth (✅ đã chạy) =====
    $router->add('POST', '/api/v1/auth/register', [AuthController::class, 'register']);
    $router->add('POST', '/api/v1/auth/login', [AuthController::class, 'login']);
    $router->add('GET', '/api/v1/auth/me', [AuthController::class, 'me'], true);

    // ===== Profile & Photos (TV2) — /profiles/me phải đứng trước /profiles/{userId} =====
    $router->add('GET', '/api/v1/profiles/me', [ProfileController::class, 'myProfile'], true);
    $router->add('PUT', '/api/v1/profiles/me', [ProfileController::class, 'updateMyProfile'], true);
    $router->add('GET', '/api/v1/profiles/{userId}', [ProfileController::class, 'publicProfile'], true);
    $router->add('POST', '/api/v1/photos', [ProfileController::class, 'uploadPhoto'], true);
    $router->add('PATCH', '/api/v1/photos/{photoId}/primary', [ProfileController::class, 'setPrimaryPhoto'], true);
    $router->add('DELETE', '/api/v1/photos/{photoId}', [ProfileController::class, 'deletePhoto'], true);

    // ===== Discovery & Matching (TV3) =====
    $router->add('GET', '/api/v1/discovery', [DiscoveryController::class, 'candidates'], true);
    $router->add('POST', '/api/v1/swipes', [DiscoveryController::class, 'swipe'], true);
    $router->add('GET', '/api/v1/matches', [DiscoveryController::class, 'matches'], true);
    $router->add('DELETE', '/api/v1/matches/{matchId}', [DiscoveryController::class, 'unmatch'], true);

    // ===== Chat REST (TV5) =====
    $router->add('GET', '/api/v1/matches/{matchId}/messages', [ChatController::class, 'messages'], true);
    $router->add('POST', '/api/v1/matches/{matchId}/messages', [ChatController::class, 'sendMessage'], true);
    $router->add('PATCH', '/api/v1/matches/{matchId}/messages/read', [ChatController::class, 'markRead'], true);

    // ===== Safety (TV1) =====
    $router->add('GET', '/api/v1/blocks', [SafetyController::class, 'listBlocks'], true);
    $router->add('POST', '/api/v1/blocks', [SafetyController::class, 'blockUser'], true);
    $router->add('DELETE', '/api/v1/blocks/{blockedId}', [SafetyController::class, 'unblockUser'], true);
    $router->add('POST', '/api/v1/reports', [SafetyController::class, 'reportUser'], true);

    // ===== Admin moderation (TV1) =====
    $router->add('GET', '/api/v1/admin/reports', [AdminController::class, 'listReports'], true);
    $router->add('PATCH', '/api/v1/admin/reports/{reportId}', [AdminController::class, 'updateReport'], true);

    // Chuẩn hóa path cho cả `php -S` và Apache (XAMPP/Laragon chạy trong thư mục con)
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $apiPos = strpos($requestPath, '/api/');
    if ($apiPos !== false) {
        $requestPath = substr($requestPath, $apiPos);
    }
    $requestPath = rtrim($requestPath, '/') ?: '/';

    $router->dispatch(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $requestPath,
        static fn (): array => AuthMiddleware::authenticate()
    );
} catch (ApiException $e) {
    Response::error($e->getErrorCode(), $e->getMessage(), $e->getStatusCode(), $e->getDetails());
} catch (Throwable $e) {
    error_log('[API] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $message = Env::getBool('APP_DEBUG', false) ? $e->getMessage() : 'Đã xảy ra lỗi hệ thống nội bộ';
    Response::error('INTERNAL_SERVER_ERROR', $message, 500);
}
