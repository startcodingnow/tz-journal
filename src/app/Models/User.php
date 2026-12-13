<?php
declare(strict_types=1);

namespace App\Models;

class User
{
    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT id, name, email, role, is_active, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public static function findByEmail(string $email): ?array
    {
        $stmt = db()->prepare('SELECT id, name, email, role, is_active FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    public static function create(string $name, string $email, string $passwordHash, string $role): int
    {
        $stmt = db()->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $email, $passwordHash, $role]);
        return (int)db()->lastInsertId();
    }

    public static function updatePassword(int $id, string $passwordHash): void
    {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$passwordHash, $id]);
    }

    public static function setActive(int $id, bool $active): void
    {
        db()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    }

    /**
     * All users with journal aggregates for the admin overview.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function overview(): array
    {
        return db()->query(
            'SELECT u.id, u.name, u.email, u.role, u.is_active, u.created_at,
                (SELECT COUNT(*) FROM trades t WHERE t.user_id = u.id AND t.is_open = 0) AS trades,
                (SELECT COALESCE(SUM(t.net_pnl), 0) FROM trades t WHERE t.user_id = u.id AND t.is_open = 0) AS net_pnl,
                (SELECT COALESCE(SUM(CASE WHEN t.net_pnl > 0 THEN 1 ELSE 0 END), 0) FROM trades t WHERE t.user_id = u.id AND t.is_open = 0) AS wins,
                (SELECT COUNT(*) FROM accounts a WHERE a.user_id = u.id) AS accounts,
                (SELECT MAX(t.exit_at) FROM trades t WHERE t.user_id = u.id) AS last_trade
             FROM users u
             ORDER BY u.role = "admin" DESC, u.name ASC'
        )->fetchAll();
    }
}
