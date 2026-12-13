<?php
declare(strict_types=1);

namespace App\Models;

class Instrument
{
    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        return db()
            ->query('SELECT id, symbol, name, exchange, point_value, tick_size FROM instruments WHERE is_active = 1 ORDER BY symbol')
            ->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT id, symbol, name, exchange, point_value, tick_size FROM instruments WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }
}
