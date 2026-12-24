<?php
declare(strict_types=1);

namespace App\Models;

class Instrument
{
    /** Active instruments for trade forms/imports, sorted by symbol. @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        return db()
            ->query('SELECT id, symbol, name, exchange, point_value, tick_size FROM instruments WHERE is_active = 1 ORDER BY symbol')
            ->fetchAll();
    }

    /**
     * Active instruments for trade-entry selects, always including one specific
     * (possibly deactivated) instrument so editing an old trade keeps its symbol.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forForm(int $includeId = 0): array
    {
        if ($includeId <= 0) {
            return self::all();
        }
        $stmt = db()->prepare(
            'SELECT id, symbol, name, exchange, point_value, tick_size
             FROM instruments WHERE is_active = 1 OR id = ? ORDER BY symbol'
        );
        $stmt->execute([$includeId]);
        return $stmt->fetchAll();
    }

    /** All instruments including inactive, for the admin management page. @return array<int, array<string, mixed>> */
    public static function allAdmin(): array
    {
        return db()
            ->query('SELECT id, symbol, name, exchange, point_value, tick_size, currency, is_active, created_at
                     FROM instruments ORDER BY is_active DESC, symbol')
            ->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT id, symbol, name, exchange, point_value, tick_size, currency, is_active, created_at FROM instruments WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public static function findBySymbol(string $symbol): ?array
    {
        $stmt = db()->prepare('SELECT id, symbol, name, exchange, point_value, tick_size, currency, is_active FROM instruments WHERE symbol = ?');
        $stmt->execute([$symbol]);
        return $stmt->fetch() ?: null;
    }

    /** @param array{symbol: string, name: string, exchange: string, point_value: float, tick_size: float} $f */
    public static function create(array $f): int
    {
        db()->prepare(
            'INSERT INTO instruments (symbol, name, exchange, point_value, tick_size, currency, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        )->execute([$f['symbol'], $f['name'], $f['exchange'], $f['point_value'], $f['tick_size'], 'USD']);
        return (int)db()->lastInsertId();
    }

    /** @param array{symbol: string, name: string, exchange: string, point_value: float, tick_size: float} $f */
    public static function update(int $id, array $f): void
    {
        db()->prepare(
            'UPDATE instruments SET symbol = ?, name = ?, exchange = ?, point_value = ?, tick_size = ?, currency = ? WHERE id = ?'
        )->execute([$f['symbol'], $f['name'], $f['exchange'], $f['point_value'], $f['tick_size'], 'USD', $id]);
    }

    public static function setActive(int $id, bool $active): void
    {
        db()->prepare('UPDATE instruments SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    }
}
