<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Config\Env;
use App\Utils\Response;
use Throwable;

/**
 * Health check endpoint to verify PHP API and MySQL connectivity.
 */
class HealthController
{
    public function index(): void
    {
        try {
            Database::getConnection()->query('SELECT 1');
        } catch (Throwable $e) {
            // Chỉ lộ chi tiết lỗi khi APP_DEBUG=true (môi trường dev)
            $message = Env::getBool('APP_DEBUG', false)
                ? 'API chạy nhưng không kết nối được MySQL: ' . $e->getMessage()
                : 'API chạy nhưng không kết nối được cơ sở dữ liệu';
            Response::error('INTERNAL_SERVER_ERROR', $message, 500);
        }

        Response::success([
            'status' => 'ok',
            'database' => 'connected',
            'timestamp' => date(DATE_ATOM),
        ], 'API is running');
    }
}
