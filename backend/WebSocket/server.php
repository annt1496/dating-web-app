<?php

declare(strict_types=1);

/*
 * Ratchet WebSocket Chat Server (chạy CLI, terminal riêng):
 *   C:\xampp\php\php.exe backend/WebSocket/server.php      (từ thư mục gốc dự án)
 *   C:\xampp\php\php.exe WebSocket/server.php              (từ thư mục backend/)
 */

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    fwrite(STDERR, "[WebSocket] Thiếu backend/vendor. Hãy chạy 'composer install' trong thư mục backend/ trước.\n");
    exit(1);
}
require_once $autoload;

use App\Config\Env;
use App\WebSocket\ChatServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;

Env::load(dirname(__DIR__));

// Ẩn deprecation notice của thư viện Ratchet trên PHP 8.2+ để log terminal dễ đọc
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$host = Env::get('WS_HOST', '0.0.0.0') ?: '0.0.0.0';
$port = Env::getInt('WS_PORT', 8080);

try {
    $server = IoServer::factory(
        new HttpServer(
            new WsServer(
                new ChatServer()
            )
        ),
        $port,
        $host
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[WebSocket] Không thể khởi động tại {$host}:{$port} — {$e->getMessage()}\n");
    fwrite(STDERR, "[WebSocket] Kiểm tra cổng {$port} có đang bị chương trình khác chiếm không (WS_PORT trong backend/.env).\n");
    exit(1);
}

echo "[WebSocket] Ratchet Chat Server đang lắng nghe tại ws://{$host}:{$port}\n";
$server->run();
