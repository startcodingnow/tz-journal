<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Generic per-user JSON preferences for tables/views (column layout, etc.).
 * Scoped by user_id + table_key + pref_key so future lists can reuse the table.
 */
class UserTablePreference
{
    /** Fetch a JSON preference for a user/table/key, or null when absent/invalid. */
    public static function get(int $userId, string $tableKey, string $prefKey = 'columns'): mixed
    {
        $stmt = db()->prepare(
            'SELECT pref_value FROM user_table_preferences
             WHERE user_id = ? AND table_key = ? AND pref_key = ?'
        );
        $stmt->execute([$userId, $tableKey, $prefKey]);
        $raw = $stmt->fetchColumn();
        if ($raw === false || $raw === null) {
            return null;
        }
        $decoded = json_decode((string)$raw, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }

    /** Insert or replace a JSON preference value. */
    public static function set(int $userId, string $tableKey, string $prefKey, mixed $value): void
    {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        db()->prepare(
            'INSERT INTO user_table_preferences (user_id, table_key, pref_key, pref_value)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE pref_value = VALUES(pref_value)'
        )->execute([$userId, $tableKey, $prefKey, $json]);
    }

    /** Remove a preference so the default layout applies again. */
    public static function forget(int $userId, string $tableKey, string $prefKey = 'columns'): void
    {
        db()->prepare(
            'DELETE FROM user_table_preferences
             WHERE user_id = ? AND table_key = ? AND pref_key = ?'
        )->execute([$userId, $tableKey, $prefKey]);
    }
}
