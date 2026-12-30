<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\DiscoveryRepository;
use App\Repositories\MatchRepository;
use App\Utils\ApiException;
use App\Utils\DateFormatter;
use App\Utils\UserFormatter;
use DateTimeImmutable;
use Throwable;

/**
 * Business logic cho Discovery & Swipes/Matching (DATE-8, DATE-9).
 * Phụ trách: TV3.
 */
class DiscoveryService
{
    private const ALLOWED_GENDERS = ['male', 'female', 'non_binary', 'other', 'all'];
    private const ALLOWED_ACTIONS = ['like', 'pass', 'super_like'];
    private const MIN_AGE_LIMIT = 18;
    private const MAX_AGE_LIMIT = 100;
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 50;

    private DiscoveryRepository $discoveryRepo;
    private MatchRepository $matchRepo;

    public function __construct(?DiscoveryRepository $discoveryRepo = null, ?MatchRepository $matchRepo = null)
    {
        $this->discoveryRepo = $discoveryRepo ?? new DiscoveryRepository();
        // Dùng chung PDO connection để transaction trong swipe() bao phủ cả swipes và matches.
        $this->matchRepo = $matchRepo ?? new MatchRepository($this->discoveryRepo->getDb());
    }

    /**
     * Lấy danh sách hồ sơ gợi ý cho GET /discovery.
     *
     * @param array{
     *   min_age?: ?int,
     *   max_age?: ?int,
     *   gender?: ?string,
     *   city?: ?string,
     *   limit?: ?int
     * } $queryParams
     */
    public function getCandidates(int $currentUserId, array $queryParams = []): array
    {
        $prefs = $this->discoveryRepo->getUserDiscoveryPreferences($currentUserId);
        if ($prefs === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy hồ sơ người dùng hiện tại', 404);
        }

        $filters = $this->resolveDiscoveryFilters($prefs, $queryParams);
        $rows = $this->discoveryRepo->findCandidates($currentUserId, $filters);

        if ($rows === []) {
            return ['candidates' => []];
        }

        $userIds = array_map(static fn (array $row): int => (int) $row['user_id'], $rows);
        $photosByUser = $this->discoveryRepo->getPhotosByUserIds($userIds);

        $candidates = [];
        foreach ($rows as $row) {
            $userId = (int) $row['user_id'];
            $candidates[] = [
                'user_id' => $userId,
                'display_name' => (string) $row['display_name'],
                'age' => UserFormatter::age($row['birth_date'] ?? null),
                'gender' => (string) $row['gender'],
                'city' => (string) ($row['city'] ?? ''),
                'occupation' => $row['occupation'],
                'bio' => $row['bio'],
                'interests' => UserFormatter::decodeInterests($row['interests'] ?? null),
                'photos' => $photosByUser[$userId] ?? [],
            ];
        }

        return ['candidates' => $candidates];
    }

    /**
     * Thực hiện lượt quẹt thẻ (like | pass | super_like) và tự động tạo Match khi thích nhau 2 chiều.
     */
    public function swipe(int $currentUserId, array $input): array
    {
        [$targetId, $action] = $this->validateSwipeInput($currentUserId, $input);

        $target = $this->discoveryRepo->findTargetUserStatus($targetId);
        if ($target === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy người dùng', 404);
        }

        if ((int) $target['is_active'] !== 1) {
            throw new ApiException('FORBIDDEN', 'Người dùng này hiện không khả dụng', 403);
        }

        if ($this->discoveryRepo->isBlockedEitherWay($currentUserId, $targetId)) {
            throw new ApiException(
                'FORBIDDEN',
                'Không thể tương tác do đã có trạng thái chặn giữa hai tài khoản',
                403
            );
        }

        $db = $this->discoveryRepo->getDb();
        $db->beginTransaction();

        try {
            $this->discoveryRepo->upsertSwipe($currentUserId, $targetId, $action);

            $matched = false;
            $matchPayload = null;

            if (
                in_array($action, ['like', 'super_like'], true)
                && $this->discoveryRepo->hasPositiveSwipe($targetId, $currentUserId)
            ) {
                $matchRow = $this->matchRepo->createOrReactivateMatch($currentUserId, $targetId);
                $partner = $this->discoveryRepo->getPartnerSummary($targetId);

                $matched = true;
                $matchPayload = [
                    'id' => (int) $matchRow['id'],
                    'matched_at' => DateFormatter::iso($matchRow['matched_at']),
                    'partner' => $partner,
                ];
            }

            $db->commit();

            return [
                'swipe' => [
                    'swiper_id' => $currentUserId,
                    'target_id' => $targetId,
                    'action' => $action,
                ],
                'matched' => $matched,
                'match' => $matchPayload,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Chuẩn hóa và validate bộ lọc GET /discovery.
     */
    private function resolveDiscoveryFilters(array $prefs, array $queryParams): array
    {
        $errors = [];

        $hasExplicitMinAge = array_key_exists('min_age', $queryParams) && $queryParams['min_age'] !== null;
        $hasExplicitMaxAge = array_key_exists('max_age', $queryParams) && $queryParams['max_age'] !== null;

        $minAge = $hasExplicitMinAge
            ? (int) $queryParams['min_age']
            : max(self::MIN_AGE_LIMIT, min(self::MAX_AGE_LIMIT, (int) ($prefs['min_age_pref'] ?? self::MIN_AGE_LIMIT)));

        $maxAge = $hasExplicitMaxAge
            ? (int) $queryParams['max_age']
            : max(self::MIN_AGE_LIMIT, min(self::MAX_AGE_LIMIT, (int) ($prefs['max_age_pref'] ?? 45)));

        if ($hasExplicitMinAge && ($minAge < self::MIN_AGE_LIMIT || $minAge > self::MAX_AGE_LIMIT)) {
            $errors['min_age'] = 'Độ tuổi tối thiểu phải từ 18 đến 100';
        }
        if ($hasExplicitMaxAge && ($maxAge < self::MIN_AGE_LIMIT || $maxAge > self::MAX_AGE_LIMIT)) {
            $errors['max_age'] = 'Độ tuổi tối đa phải từ 18 đến 100';
        }
        if (!$hasExplicitMinAge && !$hasExplicitMaxAge && $minAge > $maxAge) {
            $minAge = self::MIN_AGE_LIMIT;
            $maxAge = 45;
        } elseif ($minAge > $maxAge) {
            $errors['max_age'] = 'Độ tuổi tối đa phải lớn hơn hoặc bằng độ tuổi tối thiểu';
        }

        $genderFilter = null;
        $rawGender = trim((string) ($queryParams['gender'] ?? ''));
        if ($rawGender !== '') {
            if (!in_array($rawGender, self::ALLOWED_GENDERS, true)) {
                $errors['gender'] = 'Giới tính phải thuộc: male, female, non_binary, other, all';
            } elseif ($rawGender !== 'all') {
                $genderFilter = $rawGender;
            }
        } else {
            $lookingFor = (string) ($prefs['looking_for'] ?? 'everyone');
            if ($lookingFor === 'male' || $lookingFor === 'female') {
                $genderFilter = $lookingFor;
            }
        }

        $cityFilter = null;
        $rawCity = trim((string) ($queryParams['city'] ?? ''));
        if ($rawCity !== '') {
            if (mb_strlen($rawCity) > 100) {
                $errors['city'] = 'Tên thành phố tối đa 100 ký tự';
            } else {
                $cityFilter = $rawCity;
            }
        }

        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Tham số lọc gợi ý không hợp lệ', 422, $errors);
        }

        $limit = $queryParams['limit'] ?? self::DEFAULT_LIMIT;
        $limit = max(1, min(self::MAX_LIMIT, (int) $limit));

        $today = new DateTimeImmutable('today');
        // Đủ >= minAge tuổi: sinh <= today - minAge năm
        $maxBirthDate = self::shiftYears($today, $minAge)->format('Y-m-d');
        // Đủ <= maxAge tuổi: sinh >= (today - (maxAge + 1) năm) + 1 ngày
        $minBirthDate = self::shiftYears($today, $maxAge + 1)->modify('+1 day')->format('Y-m-d');

        return [
            'min_birth_date' => $minBirthDate,
            'max_birth_date' => $maxBirthDate,
            'gender' => $genderFilter,
            'city' => $cityFilter,
            'limit' => $limit,
        ];
    }

    /**
     * Validate body JSON cho POST /swipes.
     *
     * @return array{0: int, 1: string}
     */
    private function validateSwipeInput(int $currentUserId, array $input): array
    {
        $errors = [];

        $rawTargetId = $input['target_id'] ?? null;
        $targetId = 0;
        if (is_int($rawTargetId) || (is_string($rawTargetId) && ctype_digit($rawTargetId))) {
            $validatedId = filter_var($rawTargetId, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($validatedId !== false) {
                $targetId = $validatedId;
            }
        }

        if ($targetId <= 0) {
            $errors['target_id'] = 'target_id phải là số nguyên dương';
        } elseif ($targetId === $currentUserId) {
            $errors['target_id'] = 'Bạn không thể tự tương tác với chính mình';
        }

        $action = is_string($input['action'] ?? null) ? trim($input['action']) : '';
        if (!in_array($action, self::ALLOWED_ACTIONS, true)) {
            $errors['action'] = 'action phải là like, pass hoặc super_like';
        }

        if ($errors !== []) {
            throw new ApiException('VALIDATION_ERROR', 'Dữ liệu tương tác không hợp lệ', 422, $errors);
        }

        return [$targetId, $action];
    }

    /**
     * Trừ số năm an toàn (tránh lệch ngày khi rơi vào 29/02 năm nhuận).
     */
    private static function shiftYears(DateTimeImmutable $date, int $years): DateTimeImmutable
    {
        $targetYear = (int) $date->format('Y') - $years;
        $month = (int) $date->format('m');
        $day = (int) $date->format('d');

        if ($month === 2 && $day === 29 && !checkdate(2, 29, $targetYear)) {
            $day = 28;
        }

        return $date->setDate($targetYear, $month, $day);
    }
}
