<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Full user-owned journal backup (JSON) and trades CSV export.
 * Excludes shared market_bars data and binary screenshot files (storage/uploads).
 */
class JournalExport
{
    /** @return array<string, int> */
    public static function summary(int $userId): array
    {
        $pdo = db();
        $counts = [];
        foreach (['trades', 'accounts', 'executions', 'tags', 'day_notes', 'provider_orders', 'trade_packages', 'imports'] as $table) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE user_id = ?');
            $stmt->execute([$userId]);
            $counts[$table] = (int)$stmt->fetchColumn();
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM account_transfers WHERE user_id = ?');
        $stmt->execute([$userId]);
        $counts['account_transfers'] = (int)$stmt->fetchColumn();
        return $counts;
    }

    /** @return array<string, mixed> */
    public static function backup(int $userId): array
    {
        $pdo = db();
        $fetch = static function (string $sql, array $params) use ($pdo): array {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        };

        $userRows = $fetch('SELECT id, name, email, role, created_at FROM users WHERE id = ?', [$userId]);
        $user = $userRows[0] ?? null;

        $accounts = $fetch(
            'SELECT id, name, provider, broker_account_number, commission_mode, extra_fee_per_side,
                    daily_loss_limit, max_drawdown_limit, starting_balance, funded_at, currency,
                    is_active, created_at
             FROM accounts WHERE user_id = ? ORDER BY id',
            [$userId]
        );
        $transfers = $fetch('SELECT * FROM account_transfers WHERE user_id = ? ORDER BY id', [$userId]);
        $orders = $fetch('SELECT * FROM provider_orders WHERE user_id = ? ORDER BY id', [$userId]);
        $imports = $fetch('SELECT * FROM imports WHERE user_id = ? ORDER BY id', [$userId]);
        $tags = $fetch('SELECT id, name, kind, color, created_at FROM tags WHERE user_id = ? ORDER BY id', [$userId]);
        $dayNotes = $fetch('SELECT id, note_date, mood, note, created_at, updated_at FROM day_notes WHERE user_id = ? ORDER BY note_date', [$userId]);
        $executions = $fetch(
            'SELECT id, account_id, import_id, instrument_id, raw_symbol, side, quantity, price,
                    executed_at, commission, broker_exec_id, trade_id, created_at
             FROM executions WHERE user_id = ? ORDER BY id',
            [$userId]
        );
        $screenshots = $fetch(
            'SELECT ts.id, ts.trade_id, ts.filename, ts.caption, ts.created_at
             FROM trade_screenshots ts JOIN trades t ON t.id = ts.trade_id
             WHERE t.user_id = ? ORDER BY ts.id',
            [$userId]
        );

        $trades = $fetch(
            'SELECT t.id, t.account_id, a.name AS account_name, t.instrument_id, i.symbol,
                    t.raw_symbol, t.side, t.quantity, t.entry_price, t.exit_price,
                    t.entry_at, t.exit_at, t.is_open, t.stop_price, t.points,
                    t.gross_pnl, t.commission, t.net_pnl, t.r_multiple, t.created_from,
                    t.notes, t.import_id, t.created_at, t.updated_at
             FROM trades t
             JOIN accounts a ON a.id = t.account_id
             JOIN instruments i ON i.id = t.instrument_id
             WHERE t.user_id = ? ORDER BY t.entry_at, t.id',
            [$userId]
        );
        $tradeTags = $fetch(
            'SELECT tt.trade_id, tg.id, tg.name, tg.kind, tg.color
             FROM trade_tags tt
             JOIN tags tg ON tg.id = tt.tag_id
             JOIN trades t ON t.id = tt.trade_id
             WHERE t.user_id = ?
             ORDER BY tt.trade_id, tg.name',
            [$userId]
        );
        $byTrade = [];
        foreach ($tradeTags as $row) {
            $tid = (int)$row['trade_id'];
            unset($row['trade_id']);
            $byTrade[$tid][] = $row;
        }
        foreach ($trades as &$trade) {
            $trade['tags'] = $byTrade[(int)$trade['id']] ?? [];
        }
        unset($trade);

        $packages = $fetch(
            'SELECT p.id, p.account_id, a.name AS account_name, p.instrument_id, i.symbol,
                    p.raw_symbol, p.trade_id_label, p.net_pnl, p.commission, p.events_count,
                    p.bars_count, p.first_event_utc, p.last_event_utc, p.import_id, p.created_at
             FROM trade_packages p
             JOIN accounts a ON a.id = p.account_id
             JOIN instruments i ON i.id = p.instrument_id
             WHERE p.user_id = ? ORDER BY p.id',
            [$userId]
        );
        $events = $fetch(
            'SELECT e.package_id, e.seq, e.event_type, e.side, e.price, e.qty, e.event_utc, e.order_name
             FROM package_events e
             JOIN trade_packages p ON p.id = e.package_id
             WHERE p.user_id = ? ORDER BY e.package_id, e.seq',
            [$userId]
        );
        $bars = $fetch(
            'SELECT b.package_id, b.bar_ts_utc, b.open, b.high, b.low, b.close, b.volume, b.phase
             FROM package_bars b
             JOIN trade_packages p ON p.id = b.package_id
             WHERE p.user_id = ? ORDER BY b.package_id, b.bar_ts_utc',
            [$userId]
        );
        $eventsByPkg = [];
        foreach ($events as $row) {
            $pid = (int)$row['package_id'];
            unset($row['package_id']);
            $eventsByPkg[$pid][] = $row;
        }
        $barsByPkg = [];
        foreach ($bars as $row) {
            $pid = (int)$row['package_id'];
            unset($row['package_id']);
            $barsByPkg[$pid][] = $row;
        }
        foreach ($packages as &$pkg) {
            $pid = (int)$pkg['id'];
            $pkg['events'] = $eventsByPkg[$pid] ?? [];
            $pkg['bars'] = $barsByPkg[$pid] ?? [];
        }
        unset($pkg);

        return [
            'format' => 'tz-journal-backup-v1',
            'exported_at_utc' => gmdate('Y-m-d H:i:s'),
            'note' => 'User journal data only. Shared market_bars and binary screenshot files in storage/uploads are excluded.',
            'user' => $user,
            'accounts' => $accounts,
            'account_transfers' => $transfers,
            'provider_orders' => $orders,
            'trades' => $trades,
            'executions' => $executions,
            'trade_screenshots' => $screenshots,
            'tags' => $tags,
            'day_notes' => $dayNotes,
            'imports' => $imports,
            'trade_packages' => $packages,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function tradeRows(int $userId): array
    {
        $stmt = db()->prepare(
            "SELECT t.id, a.name AS account_name, a.provider, i.symbol, t.raw_symbol, t.side,
                    t.quantity, t.entry_price, t.entry_at, t.exit_price, t.exit_at, t.is_open,
                    t.stop_price, t.points, t.gross_pnl, t.commission, t.net_pnl, t.r_multiple,
                    t.created_from, t.notes, t.created_at,
                    (SELECT GROUP_CONCAT(tg.name ORDER BY tg.name SEPARATOR ', ')
                     FROM trade_tags tt JOIN tags tg ON tg.id = tt.tag_id
                     WHERE tt.trade_id = t.id) AS tags
             FROM trades t
             JOIN accounts a ON a.id = t.account_id
             JOIN instruments i ON i.id = t.instrument_id
             WHERE t.user_id = ?
             ORDER BY t.entry_at, t.id"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** Neutralize spreadsheet-formula leading characters in user-controlled text cells. */
    public static function csvText(mixed $value): string
    {
        $s = (string)($value ?? '');
        if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s) === 1) {
            return "'" . $s;
        }
        return $s;
    }
}
