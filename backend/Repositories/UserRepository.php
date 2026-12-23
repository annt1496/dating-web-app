<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Database;
use PDO;
use Throwable;

/**
 * Handles PDO database operations for users, initial profiles, and user photos.
 */
class UserRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, email, password_hash, role, is_active, last_active_at, created_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function findByIdWithProfile(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT
                u.id,
                u.email,
                u.role,
                u.is_active,
                u.last_active_at,
                u.created_at,
                p.display_name,
                p.birth_date,
                p.gender,
                p.looking_for,
                p.bio,
                p.interests,
                p.city,
                p.occupation,
                p.min_age_pref,
                p.max_age_pref,
                p.max_distance_km
             FROM users u
             LEFT JOIN profiles p ON p.user_id = u.id
             WHERE u.id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $photoStmt = $this->db->prepare(
            'SELECT id, user_id, image_url, cloudinary_public_id, is_primary, sort_order, created_at
             FROM user_photos
             WHERE user_id = :user_id
             ORDER BY is_primary DESC, sort_order ASC, id ASC'
        );
        $photoStmt->execute(['user_id' => $userId]);
        $row['photos'] = $photoStmt->fetchAll();

        return $row;
    }

    public function createUserWithProfile(array $userData, array $profileData): int
    {
        $this->db->beginTransaction();

        try {
            $userStmt = $this->db->prepare(
                'INSERT INTO users (email, password_hash, role, is_active, last_active_at)
                 VALUES (:email, :password_hash, :role, 1, NOW())'
            );
            $userStmt->execute([
                'email' => $userData['email'],
                'password_hash' => $userData['password_hash'],
                'role' => $userData['role'] ?? 'user',
            ]);

            $userId = (int) $this->db->lastInsertId();

            $profileStmt = $this->db->prepare(
                'INSERT INTO profiles (user_id, display_name, birth_date, gender, looking_for, city, interests)
                 VALUES (:user_id, :display_name, :birth_date, :gender, :looking_for, :city, :interests)'
            );
            $profileStmt->execute([
                'user_id' => $userId,
                'display_name' => $profileData['display_name'],
                'birth_date' => $profileData['birth_date'],
                'gender' => $profileData['gender'],
                'looking_for' => $profileData['looking_for'] ?? 'everyone',
                'city' => $profileData['city'] ?? '',
                'interests' => json_encode($profileData['interests'] ?? [], JSON_UNESCAPED_UNICODE),
            ]);

            $this->db->commit();
            return $userId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function updateLastActive(int $userId): void
    {
        $stmt = $this->db->prepare('UPDATE users SET last_active_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $userId]);
    }
}
