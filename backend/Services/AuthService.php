<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use App\Utils\ApiException;
use App\Utils\UserFormatter;
use DateTimeImmutable;
use PDOException;

/**
 * Business logic for user registration, login, and authenticated profile hydration.
 */
class AuthService
{
    private const GENDERS = ['male', 'female', 'non_binary', 'other'];
    private const LOOKING_FOR = ['male', 'female', 'everyone'];

    private UserRepository $userRepo;
    private JwtService $jwtService;

    public function __construct(?UserRepository $userRepo = null, ?JwtService $jwtService = null)
    {
        $this->userRepo = $userRepo ?? new UserRepository();
        $this->jwtService = $jwtService ?? new JwtService();
    }

    public function register(array $input): array
    {
        $errors = $this->validateRegisterInput($input);
        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu đăng ký không hợp lệ', 422, $errors);
        }

        $email = strtolower(trim((string) $input['email']));
        if ($this->userRepo->findByEmail($email) !== null) {
            throw $this->emailConflict();
        }

        try {
            $userId = $this->userRepo->createUserWithProfile(
                [
                    'email' => $email,
                    'password_hash' => password_hash((string) $input['password'], PASSWORD_BCRYPT),
                    'role' => 'user',
                ],
                [
                    'display_name' => trim((string) $input['display_name']),
                    'birth_date' => trim((string) $input['birth_date']),
                    'gender' => (string) $input['gender'],
                    'looking_for' => (string) ($input['looking_for'] ?? 'everyone'),
                    'city' => trim((string) ($input['city'] ?? '')),
                    'interests' => [],
                ]
            );
        } catch (PDOException $e) {
            // 23000 = vi phạm UNIQUE (2 request đăng ký cùng email gần như đồng thời)
            if ($e->getCode() === '23000') {
                throw $this->emailConflict();
            }
            throw $e;
        }

        $userRow = $this->userRepo->findByIdWithProfile($userId);
        if ($userRow === null) {
            throw new ApiException('INTERNAL_SERVER_ERROR', 'Không thể khởi tạo hồ sơ người dùng', 500);
        }

        return $this->buildAuthPayload($userRow);
    }

    public function login(array $input): array
    {
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        $errors = [];
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không hợp lệ';
        }
        if ($password === '') {
            $errors['password'] = 'Vui lòng nhập mật khẩu';
        }
        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu đăng nhập không hợp lệ', 422, $errors);
        }

        $user = $this->userRepo->findByEmail($email);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            throw new ApiException('UNAUTHORIZED', 'Email hoặc mật khẩu không chính xác', 401);
        }

        if ((int) $user['is_active'] !== 1) {
            throw new ApiException('FORBIDDEN', 'Tài khoản của bạn đã bị tạm khóa', 403);
        }

        $userId = (int) $user['id'];
        $this->userRepo->updateLastActive($userId);

        $fullUser = $this->userRepo->findByIdWithProfile($userId);
        if ($fullUser === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy thông tin người dùng', 404);
        }

        return $this->buildAuthPayload($fullUser);
    }

    public function getCurrentUser(int $userId): array
    {
        $userRow = $this->userRepo->findByIdWithProfile($userId);
        if ($userRow === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy người dùng', 404);
        }
        if ((int) $userRow['is_active'] !== 1) {
            throw new ApiException('FORBIDDEN', 'Tài khoản của bạn đã bị tạm khóa', 403);
        }

        return ['user' => UserFormatter::format($userRow)];
    }

    private function buildAuthPayload(array $userRow): array
    {
        return [
            'token' => $this->jwtService->generateToken((int) $userRow['id'], (string) $userRow['email'], (string) $userRow['role']),
            'token_type' => 'Bearer',
            'expires_in' => $this->jwtService->getExpiresIn(),
            'user' => UserFormatter::format($userRow),
        ];
    }

    private function emailConflict(): ApiException
    {
        return new ApiException('CONFLICT', 'Email này đã được sử dụng', 409, [
            'email' => 'Email đã tồn tại trong hệ thống',
        ]);
    }

    private function validateRegisterInput(array $input): array
    {
        $errors = [];

        $email = trim((string) ($input['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không đúng định dạng';
        } elseif (mb_strlen($email) > 255) {
            $errors['email'] = 'Email tối đa 255 ký tự';
        }

        $password = (string) ($input['password'] ?? '');
        if (mb_strlen($password) < 8) {
            $errors['password'] = 'Mật khẩu phải có ít nhất 8 ký tự';
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'Mật khẩu tối đa 72 ký tự';
        }

        $displayName = trim((string) ($input['display_name'] ?? ''));
        if (mb_strlen($displayName) < 2 || mb_strlen($displayName) > 100) {
            $errors['display_name'] = 'Tên hiển thị phải từ 2 đến 100 ký tự';
        }

        $birthDateRaw = trim((string) ($input['birth_date'] ?? ''));
        if ($birthDateRaw === '') {
            $errors['birth_date'] = 'Vui lòng chọn ngày sinh';
        } else {
            $dob = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDateRaw);
            if ($dob === false || $dob->format('Y-m-d') !== $birthDateRaw) {
                $errors['birth_date'] = 'Ngày sinh phải theo định dạng YYYY-MM-DD';
            } else {
                $age = $dob->diff(new DateTimeImmutable('today'))->y;
                if ($age < 18 || $age > 100) {
                    $errors['birth_date'] = 'Bạn phải từ 18 tuổi trở lên để sử dụng dịch vụ';
                }
            }
        }

        if (!in_array((string) ($input['gender'] ?? ''), self::GENDERS, true)) {
            $errors['gender'] = 'Giới tính phải là male, female, non_binary hoặc other';
        }

        if (isset($input['looking_for']) && !in_array($input['looking_for'], self::LOOKING_FOR, true)) {
            $errors['looking_for'] = 'Đối tượng tìm kiếm phải là male, female hoặc everyone';
        }

        if (isset($input['city']) && mb_strlen(trim((string) $input['city'])) > 100) {
            $errors['city'] = 'Khu vực tối đa 100 ký tự';
        }

        return $errors;
    }
}
