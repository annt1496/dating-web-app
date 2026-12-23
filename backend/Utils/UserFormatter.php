<?php

declare(strict_types=1);

namespace App\Utils;

use DateTimeImmutable;

/**
 * Chuẩn hóa dữ liệu user + profile + photos thành JSON thống nhất (dùng chung cho Auth, Profile, ...).
 * Input: row trả về từ UserRepository::findByIdWithProfile().
 */
final class UserFormatter
{
    public static function format(array $row): array
    {
        $photos = array_map(static fn (array $photo): array => [
            'id' => (int) $photo['id'],
            'image_url' => (string) $photo['image_url'],
            'is_primary' => (int) $photo['is_primary'] === 1,
            'sort_order' => (int) $photo['sort_order'],
        ], $row['photos'] ?? []);

        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
            'is_active' => (int) $row['is_active'] === 1,
            'profile' => [
                'display_name' => (string) ($row['display_name'] ?? ''),
                'birth_date' => $row['birth_date'] ?? null,
                'age' => self::age($row['birth_date'] ?? null),
                'gender' => $row['gender'] ?? null,
                'looking_for' => $row['looking_for'] ?? 'everyone',
                'bio' => $row['bio'] ?? null,
                'interests' => self::decodeInterests($row['interests'] ?? null),
                'city' => (string) ($row['city'] ?? ''),
                'occupation' => $row['occupation'] ?? null,
                'min_age_pref' => isset($row['min_age_pref']) ? (int) $row['min_age_pref'] : 18,
                'max_age_pref' => isset($row['max_age_pref']) ? (int) $row['max_age_pref'] : 45,
                'max_distance_km' => isset($row['max_distance_km']) ? (int) $row['max_distance_km'] : 50,
            ],
            'photos' => $photos,
        ];
    }

    public static function age(?string $birthDate): ?int
    {
        if ($birthDate === null || $birthDate === '') {
            return null;
        }

        $dob = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
        return $dob !== false ? $dob->diff(new DateTimeImmutable('today'))->y : null;
    }

    /** Cột `profiles.interests` (JSON/LONGTEXT) -> mảng chuỗi. */
    public static function decodeInterests(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values($raw);
        }
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }
}
