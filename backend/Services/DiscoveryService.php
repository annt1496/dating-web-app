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
 * Business logic cho Discovery, Swipes & Matching (DATE-8, DATE-9, DATE-20, DATE-21).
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
    private const CANDIDATE_POOL_LIMIT = 200;
    private const MIN_DISTANCE_KM = 1;
    private const MAX_DISTANCE_KM = 2000;
    private const EARTH_RADIUS_KM = 6371.0;

    private DiscoveryRepository $discoveryRepo;
    private MatchRepository $matchRepo;

    public function __construct(?DiscoveryRepository $discoveryRepo = null, ?MatchRepository $matchRepo = null)
    {
        $this->discoveryRepo = $discoveryRepo ?? new DiscoveryRepository();
        // Dùng chung PDO connection để transaction trong swipe() bao phủ cả swipes và matches.
        $this->matchRepo = $matchRepo ?? new MatchRepository($this->discoveryRepo->getDb());
    }

    /**
     * Lấy danh sách hồ sơ gợi ý cho GET /discovery, đã chấm điểm ưu tiên và tính khoảng cách Haversine.
     *
     * @param array{
     *   min_age?: ?int,
     *   max_age?: ?int,
     *   gender?: ?string,
     *   city?: ?string,
     *   max_distance_km?: ?int,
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
        $rows = $this->discoveryRepo->findCandidates($currentUserId, [
            'min_birth_date' => $filters['min_birth_date'],
            'max_birth_date' => $filters['max_birth_date'],
            'gender' => $filters['gender'],
            'city' => $filters['city'],
            'pool_limit' => self::CANDIDATE_POOL_LIMIT,
        ]);

        if ($rows === []) {
            return ['candidates' => []];
        }

        $userCity = self::normalizeText($prefs['city'] ?? '');
        $userInterests = self::normalizeInterests(UserFormatter::decodeInterests($prefs['interests'] ?? null));
        $userLat = $prefs['latitude'] ?? null;
        $userLng = $prefs['longitude'] ?? null;
        $maxDistanceKm = $filters['max_distance_km'];

        $ranked = [];
        foreach ($rows as $row) {
            $distanceKm = self::calculateDistanceKm(
                $userLat,
                $userLng,
                $row['latitude'] ?? null,
                $row['longitude'] ?? null
            );

            // Chỉ lọc cứng theo khoảng cách khi client truyền query param max_distance_km;
            // vẫn giữ lại ứng viên chưa có tọa độ (distance_km === null) để không ẩn nhầm hồ sơ.
            if ($maxDistanceKm !== null && $distanceKm !== null && $distanceKm > $maxDistanceKm) {
                continue;
            }

            $interests = UserFormatter::decodeInterests($row['interests'] ?? null);
            $score = self::calculateMatchScore(
                $userCity,
                $userInterests,
                self::normalizeText($row['city'] ?? ''),
                self::normalizeInterests($interests),
                $distanceKm
            );

            $ranked[] = [
                'score' => $score,
                'distance_km' => $distanceKm,
                'last_active_ts' => self::parseTimestamp($row['last_active_at'] ?? null),
                'user_id' => (int) $row['user_id'],
                'row' => $row,
                'interests' => $interests,
            ];
        }

        if ($ranked === []) {
            return ['candidates' => []];
        }

        usort($ranked, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            $distA = $a['distance_km'] ?? PHP_FLOAT_MAX;
            $distB = $b['distance_km'] ?? PHP_FLOAT_MAX;
            if ($distA !== $distB) {
                return $distA <=> $distB;
            }

            if ($a['last_active_ts'] !== $b['last_active_ts']) {
                return $b['last_active_ts'] <=> $a['last_active_ts'];
            }

            return $b['user_id'] <=> $a['user_id'];
        });

        $ranked = array_slice($ranked, 0, $filters['limit']);

        $userIds = array_map(static fn (array $item): int => $item['user_id'], $ranked);
        $photosByUser = $this->discoveryRepo->getPhotosByUserIds($userIds);

        $candidates = [];
        foreach ($ranked as $item) {
            $row = $item['row'];
            $userId = $item['user_id'];
            $candidates[] = [
                'user_id' => $userId,
                'display_name' => (string) $row['display_name'],
                'age' => UserFormatter::age($row['birth_date'] ?? null),
                'gender' => (string) $row['gender'],
                'city' => (string) ($row['city'] ?? ''),
                'occupation' => $row['occupation'],
                'bio' => $row['bio'],
                'interests' => $item['interests'],
                'distance_km' => $item['distance_km'],
                'photos' => $photosByUser[$userId] ?? [],
            ];
        }

        return ['candidates' => $candidates];
    }

    /**
     * Hủy kết đôi (DATE-20): kiểm tra tồn tại (404), quyền sở hữu (403), trạng thái active (409).
     */
    public function unmatch(int $currentUserId, int $matchId): array
    {
        $match = $this->matchRepo->findById($matchId);
        if ($match === null) {
            throw new ApiException('NOT_FOUND', 'Không tìm thấy cuộc kết đôi', 404);
        }

        $isMember = (int) $match['user_one_id'] === $currentUserId
            || (int) $match['user_two_id'] === $currentUserId;
        if (!$isMember) {
            throw new ApiException('FORBIDDEN', 'Bạn không có quyền hủy cuộc kết đôi này', 403);
        }

        if ((string) $match['status'] !== 'active') {
            throw new ApiException('CONFLICT', 'Cuộc kết đôi này đã được hủy trước đó', 409);
        }

        if (!$this->matchRepo->unmatch($matchId, $currentUserId)) {
            throw new ApiException('CONFLICT', 'Cuộc kết đôi này đã được hủy trước đó', 409);
        }

        return [
            'match_id' => $matchId,
            'status' => 'unmatched',
            'unmatched' => true,
        ];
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

        $maxDistanceKm = null;
        if (array_key_exists('max_distance_km', $queryParams) && $queryParams['max_distance_km'] !== null) {
            $maxDistanceKm = (int) $queryParams['max_distance_km'];
            if ($maxDistanceKm < self::MIN_DISTANCE_KM || $maxDistanceKm > self::MAX_DISTANCE_KM) {
                $errors['max_distance_km'] = 'Khoảng cách tối đa phải từ 1 đến 2000 km';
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
            'max_distance_km' => $maxDistanceKm,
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
     * Tính khoảng cách đường chim bay (km) theo công thức Haversine.
     * Trả về null nếu bất kỳ tọa độ nào là NULL hoặc không hợp lệ.
     */
    public static function calculateDistanceKm(
        mixed $lat1,
        mixed $lng1,
        mixed $lat2,
        mixed $lng2
    ): ?float {
        if (!is_numeric($lat1) || !is_numeric($lng1) || !is_numeric($lat2) || !is_numeric($lng2)) {
            return null;
        }

        $phi1 = deg2rad((float) $lat1);
        $phi2 = deg2rad((float) $lat2);
        $deltaPhi = deg2rad((float) $lat2 - (float) $lat1);
        $deltaLambda = deg2rad((float) $lng2 - (float) $lng1);

        $sinHalfLat = sin($deltaPhi / 2);
        $sinHalfLng = sin($deltaLambda / 2);
        $a = ($sinHalfLat * $sinHalfLat)
            + (cos($phi1) * cos($phi2) * $sinHalfLng * $sinHalfLng);
        $a = max(0.0, min(1.0, $a));

        $c = 2 * atan2(sqrt($a), sqrt(1.0 - $a));

        return round(self::EARTH_RADIUS_KM * $c, 1);
    }

    /**
     * Chấm điểm ưu tiên gợi ý:
     * - Cùng thành phố: +50
     * - Trùng sở thích: +15 / sở thích trùng (tối đa +60)
     * - Gần theo Haversine: <=10km (+25), <=30km (+15), <=100km (+5)
     *
     * @param string[] $userInterests
     * @param string[] $candidateInterests
     */
    private static function calculateMatchScore(
        string $userCity,
        array $userInterests,
        string $candidateCity,
        array $candidateInterests,
        ?float $distanceKm
    ): int {
        $score = 0;

        if ($userCity !== '' && $candidateCity !== '' && $userCity === $candidateCity) {
            $score += 50;
        }

        if ($userInterests !== [] && $candidateInterests !== []) {
            $sharedCount = count(array_intersect($userInterests, $candidateInterests));
            $score += min(60, $sharedCount * 15);
        }

        if ($distanceKm !== null) {
            if ($distanceKm <= 10.0) {
                $score += 25;
            } elseif ($distanceKm <= 30.0) {
                $score += 15;
            } elseif ($distanceKm <= 100.0) {
                $score += 5;
            }
        }

        return $score;
    }

    private static function normalizeText(mixed $value): string
    {
        return mb_strtolower(trim((string) ($value ?? '')), 'UTF-8');
    }

    /**
     * @param mixed[] $interests
     * @return string[]
     */
    private static function normalizeInterests(array $interests): array
    {
        $normalized = [];
        foreach ($interests as $item) {
            if (!is_string($item)) {
                continue;
            }
            $value = self::normalizeText($item);
            if ($value !== '') {
                $normalized[$value] = $value;
            }
        }

        return array_values($normalized);
    }

    private static function parseTimestamp(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $ts = strtotime((string) $value);

        return $ts !== false ? $ts : 0;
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
