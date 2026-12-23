<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuthService;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Handles Auth endpoints: register, login, and current user inspection.
 */
class AuthController
{
    private AuthService $authService;

    public function __construct()
    {
        $this->authService = new AuthService();
    }

    public function register(): void
    {
        $result = $this->authService->register(Request::jsonBody());
        Response::success($result, 'Đăng ký tài khoản thành công', 201);
    }

    public function login(): void
    {
        $result = $this->authService->login(Request::jsonBody());
        Response::success($result, 'Đăng nhập thành công');
    }

    public function me(array $params, array $authUser): void
    {
        $result = $this->authService->getCurrentUser((int) $authUser['user_id']);
        Response::success($result, 'Lấy thông tin người dùng thành công');
    }
}
