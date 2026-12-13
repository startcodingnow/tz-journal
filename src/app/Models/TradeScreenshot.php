<?php
declare(strict_types=1);

namespace App\Models;

class TradeScreenshot
{
    /** @return array<int, array<string, mixed>> */
    public static function forTrade(int $tradeId): array
    {
        $stmt = db()->prepare('SELECT id, filename, caption, created_at FROM trade_screenshots WHERE trade_id = ? ORDER BY id');
        $stmt->execute([$tradeId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT id, trade_id, filename, caption FROM trade_screenshots WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public static function findByFilename(string $filename): ?array
    {
        $stmt = db()->prepare('SELECT id, trade_id, filename, caption FROM trade_screenshots WHERE filename = ?');
        $stmt->execute([$filename]);
        return $stmt->fetch() ?: null;
    }

    public static function add(int $tradeId, string $filename): void
    {
        db()->prepare('INSERT INTO trade_screenshots (trade_id, filename) VALUES (?, ?)')->execute([$tradeId, $filename]);
    }

    public static function remove(int $id): void
    {
        db()->prepare('DELETE FROM trade_screenshots WHERE id = ?')->execute([$id]);
    }
}
