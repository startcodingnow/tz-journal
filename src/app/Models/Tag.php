<?php
declare(strict_types=1);

namespace App\Models;

class Tag
{
    /** @return string[] */
    public static function namesForUser(int $userId): array
    {
        $stmt = db()->prepare('SELECT name FROM tags WHERE user_id = ? ORDER BY name');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** @return array<int, array<string, mixed>> */
    public static function forTrade(int $tradeId): array
    {
        $stmt = db()->prepare(
            'SELECT t.id, t.name, t.color FROM tags t JOIN trade_tags tt ON tt.tag_id = t.id
             WHERE tt.trade_id = ? ORDER BY t.name'
        );
        $stmt->execute([$tradeId]);
        return $stmt->fetchAll();
    }

    /**
     * Performance grouped by tag (closed trades; a trade counts in each of its tags).
     * Optionally limited to a UTC exit window.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function breakdown(int $userId, ?string $startUtc = null, ?string $endUtc = null): array
    {
        $sql = 'SELECT tg.name, tg.color, COUNT(*) AS trades,
                    COALESCE(SUM(t.net_pnl), 0) AS net,
                    COALESCE(SUM(CASE WHEN t.net_pnl > 0 THEN 1 ELSE 0 END), 0) AS wins,
                    COALESCE(SUM(CASE WHEN t.net_pnl < 0 THEN 1 ELSE 0 END), 0) AS losses,
                    COALESCE(SUM(CASE WHEN t.net_pnl > 0 THEN t.net_pnl END), 0) AS gross_profit,
                    COALESCE(SUM(CASE WHEN t.net_pnl < 0 THEN t.net_pnl END), 0) AS gross_loss
             FROM trade_tags tt
             JOIN tags tg ON tg.id = tt.tag_id
             JOIN trades t ON t.id = tt.trade_id
             WHERE tg.user_id = ? AND t.is_open = 0';
        $params = [$userId];
        if ($startUtc !== null) {
            $sql .= ' AND t.exit_at >= ?';
            $params[] = $startUtc;
        }
        if ($endUtc !== null) {
            $sql .= ' AND t.exit_at <= ?';
            $params[] = $endUtc;
        }
        $sql .= ' GROUP BY tg.id, tg.name, tg.color ORDER BY net DESC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Replace a trade's tag set with the given names, creating missing tags.
     *
     * @param string[] $names
     */
    public static function syncForTrade(int $userId, int $tradeId, array $names): void
    {
        db()->prepare('DELETE FROM trade_tags WHERE trade_id = ?')->execute([$tradeId]);

        $palette = ['#6366f1', '#22c55e', '#f59e0b', '#ef4444', '#4f8cff', '#a855f7', '#14b8a6', '#f97316'];
        $find = db()->prepare('SELECT id FROM tags WHERE user_id = ? AND name = ?');
        $insert = db()->prepare('INSERT INTO tags (user_id, name, color) VALUES (?, ?, ?)');
        $link = db()->prepare('INSERT IGNORE INTO trade_tags (trade_id, tag_id) VALUES (?, ?)');

        foreach (array_unique($names) as $name) {
            $find->execute([$userId, $name]);
            $tag = $find->fetch();
            if ($tag) {
                $tagId = (int)$tag['id'];
            } else {
                $color = $palette[abs(crc32($name)) % count($palette)];
                $insert->execute([$userId, $name, $color]);
                $tagId = (int)db()->lastInsertId();
            }
            $link->execute([$tradeId, $tagId]);
        }
    }
}
