<?php
declare(strict_types=1);

namespace App\Models;

class TradePackage
{
    /** @return array<int, array<string, mixed>> */
    public static function forUser(int $userId): array
    {
        $stmt = db()->prepare(
            'SELECT p.id, p.trade_id_label, p.raw_symbol, p.net_pnl, p.commission,
                    p.events_count, p.bars_count, p.first_event_utc, p.last_event_utc,
                    p.account_id, p.instrument_id,
                    a.name AS account_name, i.symbol
             FROM trade_packages p
             JOIN accounts a ON a.id = p.account_id
             JOIN instruments i ON i.id = p.instrument_id
             WHERE p.user_id = ?
             ORDER BY p.first_event_utc DESC, p.id DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findForUser(int $userId, int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT p.*, a.name AS account_name, a.extra_fee_per_side, i.symbol
             FROM trade_packages p
             JOIN accounts a ON a.id = p.account_id
             JOIN instruments i ON i.id = p.instrument_id
             WHERE p.id = ? AND p.user_id = ?'
        );
        $stmt->execute([$id, $userId]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function bars(int $packageId): array
    {
        $stmt = db()->prepare(
            'SELECT bar_ts_utc, open, high, low, close, volume, phase
             FROM package_bars WHERE package_id = ? ORDER BY bar_ts_utc'
        );
        $stmt->execute([$packageId]);
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public static function events(int $packageId): array
    {
        $stmt = db()->prepare(
            'SELECT seq, event_type, side, price, qty, event_utc, order_name
             FROM package_events WHERE package_id = ? ORDER BY seq'
        );
        $stmt->execute([$packageId]);
        return $stmt->fetchAll();
    }
}
