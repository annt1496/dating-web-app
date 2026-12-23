<?php

declare(strict_types=1);

namespace App\Config;

use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Singleton PDO MySQL connection configured for utf8mb4_unicode_ci and real prepared statements.
 *
 * - HTTP API: mỗi request là 1 tiến trình ngắn -> dùng getConnection() là đủ.
 * - WebSocket (CLI chạy nhiều giờ): gọi reconnectIfGone() trước khi xử lý sự kiện để tránh lỗi
 *   "MySQL server has gone away" khi kết nối idle vượt quá wait_timeout.
 */
final class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $host = Env::get('DB_HOST', '127.0.0.1');
        $port = Env::get('DB_PORT', '3306');
        $dbName = Env::get('DB_NAME', 'dating_app');
        $user = Env::get('DB_USER', 'root');
        $pass = Env::get('DB_PASS', '');

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbName);

        // Đồng bộ múi giờ phiên MySQL với PHP (Env đã set APP_TIMEZONE) -> NOW()/TIMESTAMP khớp +07:00
        $offset = (new DateTimeImmutable('now'))->format('P');

        try {
            self::$instance = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '{$offset}'",
            ]);
            return self::$instance;
        } catch (PDOException $e) {
            throw new RuntimeException('Không thể kết nối cơ sở dữ liệu MySQL: ' . $e->getMessage(), 500, $e);
        }
    }

    /**
     * Kiểm tra kết nối hiện tại còn sống không; nếu đã bị MySQL đóng thì tạo kết nối mới.
     *
     * @return bool true nếu một kết nối PDO MỚI vừa được tạo (caller cần khởi tạo lại Repository).
     */
    public static function reconnectIfGone(): bool
    {
        if (self::$instance === null) {
            self::getConnection();
            return true;
        }

        try {
            // @ để tránh warning "Error while sending QUERY packet" in ra STDERR khi kết nối đã chết
            @self::$instance->query('SELECT 1');
            return false;
        } catch (Throwable) {
            self::$instance = null;
            self::getConnection();
            return true;
        }
    }

    /** Đóng kết nối hiện tại (dùng cho test hoặc khi cần reset). */
    public static function disconnect(): void
    {
        self::$instance = null;
    }
}
