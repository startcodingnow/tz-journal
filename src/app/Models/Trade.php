<?php
declare(strict_types=1);

namespace App\Models;

class Trade
{
    /**
     * Aggregate stats over a user's closed trades.
     *
     * @return array<string, mixed>
     */
    public static function statsFor(int $userId, int|array $accountId = 0, ?string $startUtc = null, ?string $endUtc = null, bool $activeOnly = false): array
    {
        $sql = 'SELECT
                COUNT(*) AS trades,
                COALESCE(SUM(net_pnl), 0) AS net_pnl,
                COALESCE(SUM(gross_pnl), 0) AS gross_pnl,
                COALESCE(SUM(commission), 0) AS commission,
                COALESCE(SUM(CASE WHEN net_pnl > 0 THEN 1 ELSE 0 END), 0) AS wins,
                COALESCE(SUM(CASE WHEN net_pnl < 0 THEN 1 ELSE 0 END), 0) AS losses,
                COALESCE(SUM(CASE WHEN net_pnl > 0 THEN net_pnl END), 0) AS gross_profit,
                COALESCE(SUM(CASE WHEN net_pnl < 0 THEN net_pnl END), 0) AS gross_loss,
                COALESCE(MAX(net_pnl), 0) AS best,
                COALESCE(MIN(net_pnl), 0) AS worst
             FROM trades
             WHERE user_id = ? AND is_open = 0';
        $params = [$userId];
        $sql .= self::accountInSql($accountId, 'account_id', $params);
        $sql .= self::activeAccountSql($activeOnly, 0);
        if ($startUtc !== null) {
            $sql .= ' AND exit_at >= ?';
            $params[] = $startUtc;
        }
        if ($endUtc !== null) {
            $sql .= ' AND exit_at <= ?';
            $params[] = $endUtc;
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $s = $stmt->fetch() ?: [];

        $trades = (int)($s['trades'] ?? 0);
        $wins = (int)($s['wins'] ?? 0);
        $losses = (int)($s['losses'] ?? 0);
        $grossProfit = (float)($s['gross_profit'] ?? 0);
        $grossLoss = (float)($s['gross_loss'] ?? 0);

        $s['trades'] = $trades;
        $s['wins'] = $wins;
        $s['losses'] = $losses;
        $s['win_rate'] = $trades > 0 ? round($wins / $trades * 100, 1) : null;
        $s['profit_factor'] = $grossLoss < 0
            ? round($grossProfit / abs($grossLoss), 2)
            : ($grossProfit > 0 ? null : 0.0);
        $s['avg_win'] = $wins > 0 ? round($grossProfit / $wins, 2) : null;
        $s['avg_loss'] = $losses > 0 ? round($grossLoss / $losses, 2) : null;
        $s['best'] = (float)($s['best'] ?? 0);
        $s['worst'] = (float)($s['worst'] ?? 0);

        return $s;
    }

    public static function openCount(int $userId, int|array $accountId = 0, bool $activeOnly = false): int
    {
        $sql = 'SELECT COUNT(*) AS c FROM trades WHERE user_id = ? AND is_open = 1';
        $params = [$userId];
        $sql .= self::accountInSql($accountId, 'account_id', $params);
        $sql .= self::activeAccountSql($activeOnly, 0);
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetch()['c'];
    }

    /**
     * Most recent trades (closed or open) with joined instrument/account info.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $userId, int $limit = 10, int|array $accountId = 0, bool $activeOnly = false): array
    {
        $sql = 'SELECT t.id, t.side, t.quantity, t.entry_price, t.exit_price, t.entry_at, t.exit_at,
                    t.net_pnl, t.is_open, i.symbol, a.name AS account_name
             FROM trades t
             JOIN instruments i ON i.id = t.instrument_id
             JOIN accounts a ON a.id = t.account_id
             WHERE t.user_id = ?';
        $params = [$userId];
        $sql .= self::accountInSql($accountId, 't.account_id', $params);
        $sql .= self::activeAccountSql($activeOnly, 0, 't.account_id');
        $sql .= ' ORDER BY COALESCE(t.exit_at, t.entry_at) DESC LIMIT ' . (int)$limit;
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Trades matching the given filters, newest first.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public static function filtered(
        int $userId,
        array $filters,
        int $limit = 100,
        int $offset = 0,
        string $sort = 'closed',
        string $dir = 'desc'
    ): array {
        [$where, $params] = self::filterWhere($userId, $filters);
        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);
        $order = self::orderBySql($sort, $dir);

        $stmt = db()->prepare(
            'SELECT t.*, i.symbol, a.name AS account_name, a.provider
             FROM trades t
             JOIN instruments i ON i.id = t.instrument_id
             JOIN accounts a ON a.id = t.account_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY ' . $order . '
             LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Count all trades matching the filters (open and closed, same WHERE as filtered()).
     *
     * @param array<string, mixed> $filters
     */
    public static function filteredCount(int $userId, array $filters): int
    {
        [$where, $params] = self::filterWhere($userId, $filters);
        $stmt = db()->prepare(
            'SELECT COUNT(*)
             FROM trades t
             JOIN instruments i ON i.id = t.instrument_id
             JOIN accounts a ON a.id = t.account_id
             WHERE ' . implode(' AND ', $where)
        );
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /** Whitelisted ORDER BY clause for the trades table. */
    private static function orderBySql(string $sort, string $dir): string
    {
        $columns = [
            'closed' => 'COALESCE(t.exit_at, t.entry_at)',
            'symbol' => 'i.symbol',
            'side' => 't.side',
            'qty' => 't.quantity',
            'entry' => 't.entry_price',
            'exit' => 't.exit_price',
            'points' => 't.points',
            'gross' => 't.gross_pnl',
            'commission' => 't.commission',
            'net' => 't.net_pnl',
            'account' => 'a.name',
        ];
        $col = $columns[$sort] ?? $columns['closed'];
        $direction = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';
        return $col . ' ' . $direction . ', t.id ' . $direction;
    }

    private static function likePattern(string $q): string
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
        return '%' . $escaped . '%';
    }

    /**
     * Filtered export rows (all matching rows, not paginated; same WHERE/ORDER as the list).
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public static function exportRows(int $userId, array $filters = [], string $sort = 'closed', string $dir = 'desc'): array
    {
        [$where, $params] = self::filterWhere($userId, $filters);
        $order = self::orderBySql($sort, $dir);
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
             WHERE " . implode(' AND ', $where) . "
             ORDER BY " . $order
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Aggregate totals over the filtered set (closed trades only).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function filteredTotals(int $userId, array $filters): array
    {
        [$where, $params] = self::filterWhere($userId, $filters);

        $stmt = db()->prepare(
            'SELECT
                COUNT(*) AS trades,
                COALESCE(SUM(t.net_pnl), 0) AS net_pnl,
                COALESCE(SUM(t.gross_pnl), 0) AS gross_pnl,
                COALESCE(SUM(t.commission), 0) AS commission,
                COALESCE(SUM(CASE WHEN t.net_pnl > 0 THEN 1 ELSE 0 END), 0) AS wins,
                COALESCE(SUM(CASE WHEN t.net_pnl < 0 THEN 1 ELSE 0 END), 0) AS losses
             FROM trades t
             JOIN instruments i ON i.id = t.instrument_id
             JOIN accounts a ON a.id = t.account_id
             WHERE ' . implode(' AND ', $where) . ' AND t.is_open = 0'
        );
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];
        $row['trades'] = (int)($row['trades'] ?? 0);
        $row['wins'] = (int)($row['wins'] ?? 0);
        $row['losses'] = (int)($row['losses'] ?? 0);
        $row['net_pnl'] = (float)($row['net_pnl'] ?? 0);
        $row['gross_pnl'] = (float)($row['gross_pnl'] ?? 0);
        $row['commission'] = (float)($row['commission'] ?? 0);
        return $row;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string[], 1: array<int, mixed>}
     */
    private static function filterWhere(int $userId, array $filters): array
    {
        $where = ['t.user_id = ?'];
        $params = [$userId];

        if (!empty($filters['account_id'])) {
            $where[] = 't.account_id = ?';
            $params[] = (int)$filters['account_id'];
        }
        if (!empty($filters['account_ids']) && is_array($filters['account_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $filters['account_ids'])));
            if ($ids) {
                $where[] = 't.account_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
                $params = array_merge($params, $ids);
            }
        }
        if (!empty($filters['instrument_id'])) {
            $where[] = 't.instrument_id = ?';
            $params[] = (int)$filters['instrument_id'];
        }
        if (!empty($filters['side'])) {
            $where[] = 't.side = ?';
            $params[] = (string)$filters['side'];
        }
        if (!empty($filters['tag_id']) && (int)$filters['tag_id'] > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM trade_tags ftt WHERE ftt.trade_id = t.id AND ftt.tag_id = ?)';
            $params[] = (int)$filters['tag_id'];
        }
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $q = mb_substr($q, 0, 100);
            $like = self::likePattern($q);
            $where[] = "(t.raw_symbol LIKE ? ESCAPE '!'
                         OR i.symbol LIKE ? ESCAPE '!'
                         OR a.name LIKE ? ESCAPE '!'
                         OR a.provider LIKE ? ESCAPE '!'
                         OR t.notes LIKE ? ESCAPE '!'
                         OR EXISTS (
                             SELECT 1 FROM trade_tags xtt
                             JOIN tags xt ON xt.id = xtt.tag_id
                             WHERE xtt.trade_id = t.id AND xt.name LIKE ? ESCAPE '!'
                         ))";
            $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
            if (ctype_digit($q)) {
                $where[count($where) - 1] = '(' . $where[count($where) - 1] . ' OR t.id = ?)';
                $params[] = (int)$q;
            }
        }
        $from = is_string($filters['from'] ?? null) && valid_ymd($filters['from']) ? $filters['from'] : '';
        $to = is_string($filters['to'] ?? null) && valid_ymd($filters['to']) ? $filters['to'] : '';
        if ($from === '' && $to === '' && !empty($filters['date']) && is_string($filters['date']) && valid_ymd($filters['date'])) {
            $from = $to = $filters['date'];
        }
        if ($from !== '' || $to !== '') {
            // Filter closed trades by the New York calendar day of the exit.
            $where[] = 't.is_open = 0';
            if ($from !== '') {
                $bounds = et_day_bounds_utc($from);
                if ($bounds !== null) {
                    $where[] = 't.exit_at >= ?';
                    $params[] = $bounds[0];
                }
            }
            if ($to !== '') {
                $bounds = et_day_bounds_utc($to);
                if ($bounds !== null) {
                    $where[] = 't.exit_at <= ?';
                    $params[] = $bounds[1];
                }
            }
        }

        return [$where, $params];
    }

    /**
     * Closed trades whose exit falls inside a UTC window (optionally one account).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function closedBetweenUTC(int $userId, string $startUtc, string $endUtc, int|array $accountId = 0): array
    {
        $sql = 'SELECT t.exit_at, t.net_pnl, t.commission
                FROM trades t
                WHERE t.user_id = ? AND t.is_open = 0 AND t.exit_at >= ? AND t.exit_at <= ?';
        $params = [$userId, $startUtc, $endUtc];
        $sql .= self::accountInSql($accountId, 't.account_id', $params);
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findForUser(int $userId, int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT t.*, i.symbol, i.point_value, a.name AS account_name
             FROM trades t
             JOIN instruments i ON i.id = t.instrument_id
             JOIN accounts a ON a.id = t.account_id
             WHERE t.id = ? AND t.user_id = ?'
        );
        $stmt->execute([$id, $userId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Closed journal trades with instrument and account names — the charts list.
     * Optionally bounded to a UTC window (by entry time).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function journalForCharts(int $userId, ?string $fromUtc = null, ?string $toUtc = null): array
    {
        $sql = 'SELECT t.id, t.account_id, t.instrument_id, t.side, t.quantity,
                       t.entry_price, t.exit_price, t.entry_at, t.exit_at,
                       t.points, t.commission, t.net_pnl, t.created_from,
                       i.symbol, a.name AS account_name
                FROM trades t
                JOIN instruments i ON i.id = t.instrument_id
                JOIN accounts a ON a.id = t.account_id
                WHERE t.user_id = ? AND t.is_open = 0';
        $params = [$userId];
        if ($fromUtc !== null) {
            $sql .= ' AND t.entry_at >= ?';
            $params[] = $fromUtc;
        }
        if ($toUtc !== null) {
            $sql .= ' AND t.entry_at <= ?';
            $params[] = $toUtc;
        }
        $sql .= ' ORDER BY t.entry_at DESC, t.id DESC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Closed trades with entry/exit time, net, side, R and symbol — ordered by exit.
     * Source for charts, drawdown, streaks and insights. Optionally limited to a
     * UTC exit window or one account.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function closedForCharts(int $userId, int|array $accountId = 0, ?string $startUtc = null, ?string $endUtc = null, bool $activeOnly = false): array
    {
        $sql = 'SELECT t.entry_at, t.exit_at, t.net_pnl, t.side, t.r_multiple, i.symbol
                FROM trades t
                JOIN instruments i ON i.id = t.instrument_id
                WHERE t.user_id = ? AND t.is_open = 0';
        $params = [$userId];
        $sql .= self::accountInSql($accountId, 't.account_id', $params);
        $sql .= self::activeAccountSql($activeOnly, 0, 't.account_id');
        if ($startUtc !== null) {
            $sql .= ' AND t.exit_at >= ?';
            $params[] = $startUtc;
        }
        if ($endUtc !== null) {
            $sql .= ' AND t.exit_at <= ?';
            $params[] = $endUtc;
        }
        $sql .= ' ORDER BY t.exit_at ASC, t.id ASC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Closed trades of one account inside an optional UTC exit window, with
     * instrument, account and tag details for the Trade Review tables.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function closedForReview(
        int $userId,
        int $accountId,
        ?string $startUtc = null,
        ?string $endUtc = null
    ): array {
        $sql = "SELECT t.id, t.account_id, t.instrument_id, t.raw_symbol, t.side, t.quantity,
                       t.entry_price, t.exit_price, t.entry_at, t.exit_at, t.stop_price,
                       t.points, t.gross_pnl, t.commission, t.net_pnl, t.r_multiple,
                       t.notes, i.symbol, a.name AS account_name, a.provider,
                       (SELECT GROUP_CONCAT(tg.name ORDER BY tg.name SEPARATOR ', ')
                        FROM trade_tags tt JOIN tags tg ON tg.id = tt.tag_id
                        WHERE tt.trade_id = t.id) AS tags
                FROM trades t
                JOIN instruments i ON i.id = t.instrument_id
                JOIN accounts a ON a.id = t.account_id
                WHERE t.user_id = ? AND t.account_id = ? AND t.is_open = 0";
        $params = [$userId, $accountId];
        if ($startUtc !== null) {
            $sql .= ' AND t.exit_at >= ?';
            $params[] = $startUtc;
        }
        if ($endUtc !== null) {
            $sql .= ' AND t.exit_at <= ?';
            $params[] = $endUtc;
        }
        $sql .= ' ORDER BY t.exit_at ASC, t.id ASC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Realized net per account inside a UTC window (prop daily limits).
     *
     * @return array<int, float> account_id => net
     */
    public static function netByAccountBetweenUTC(int $userId, string $startUtc, string $endUtc): array
    {
        $stmt = db()->prepare(
            'SELECT account_id, COALESCE(SUM(net_pnl), 0) FROM trades
             WHERE user_id = ? AND is_open = 0 AND exit_at >= ? AND exit_at <= ?
             GROUP BY account_id'
        );
        $stmt->execute([$userId, $startUtc, $endUtc]);
        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_KEY_PAIR) as $id => $net) {
            $out[(int)$id] = (float)$net;
        }
        return $out;
    }

    /**
     * Insert a manual trade from pre-validated, pre-computed fields.
     *
     * @param array<string, mixed> $f
     */
    public static function createManual(int $userId, array $f): int
    {
        db()->prepare(
            'INSERT INTO trades
                (user_id, account_id, instrument_id, raw_symbol, side, quantity, entry_price, exit_price,
                 entry_at, exit_at, is_open, stop_price, points, gross_pnl, commission, net_pnl,
                 r_multiple, created_from, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $userId,
            $f['account_id'],
            $f['instrument_id'],
            $f['raw_symbol'],
            $f['side'],
            $f['quantity'],
            $f['entry_price'],
            $f['exit_price'],
            $f['entry_at'],
            $f['exit_at'],
            $f['is_open'],
            $f['stop_price'],
            $f['points'],
            $f['gross_pnl'],
            $f['commission'],
            $f['net_pnl'],
            $f['r_multiple'],
            'manual',
            $f['notes'],
        ]);
        return (int)db()->lastInsertId();
    }

    /**
     * Update a trade. Imported trades keep their numbers (source of truth: raw fills);
     * manual trades are fully editable.
     *
     * @param array<string, mixed> $trade
     * @param array<string, mixed> $f
     */
    public static function updateManual(array $trade, array $f): void
    {
        if ($trade['created_from'] === 'import') {
            db()->prepare('UPDATE trades SET notes = ? WHERE id = ? AND user_id = ?')
                ->execute([$f['notes'], $trade['id'], $trade['user_id']]);
            return;
        }

        db()->prepare(
            'UPDATE trades SET
                account_id = ?, instrument_id = ?, raw_symbol = ?, side = ?, quantity = ?,
                entry_price = ?, exit_price = ?, entry_at = ?, exit_at = ?, is_open = ?,
                stop_price = ?, points = ?, gross_pnl = ?, commission = ?, net_pnl = ?, r_multiple = ?, notes = ?
             WHERE id = ? AND user_id = ?'
        )->execute([
            $f['account_id'],
            $f['instrument_id'],
            $f['raw_symbol'],
            $f['side'],
            $f['quantity'],
            $f['entry_price'],
            $f['exit_price'],
            $f['entry_at'],
            $f['exit_at'],
            $f['is_open'],
            $f['stop_price'],
            $f['points'],
            $f['gross_pnl'],
            $f['commission'],
            $f['net_pnl'],
            $f['r_multiple'],
            $f['notes'],
            $trade['id'],
            $trade['user_id'],
        ]);
    }

    public static function deleteForUser(int $userId, int $tradeId): void
    {
        // executions.trade_id is set to NULL by its FK; screenshot rows cascade.
        db()->prepare('DELETE FROM trades WHERE id = ? AND user_id = ?')->execute([$tradeId, $userId]);
    }

    /**
     * Closed-trade summary (net + count) inside a UTC exit window.
     *
     * @return array{net: float, trades: int}
     */
    public static function closedSummaryBetweenUTC(int $userId, int|array $accountId, string $startUtc, string $endUtc, bool $activeOnly = false): array
    {
        $sql = 'SELECT COALESCE(SUM(net_pnl), 0) AS net, COUNT(*) AS trades
                FROM trades
                WHERE user_id = ? AND is_open = 0 AND exit_at >= ? AND exit_at <= ?';
        $params = [$userId, $startUtc, $endUtc];
        $sql .= self::accountInSql($accountId, 'account_id', $params);
        $sql .= self::activeAccountSql($activeOnly, 0);
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];
        return ['net' => (float)($row['net'] ?? 0), 'trades' => (int)($row['trades'] ?? 0)];
    }

    /**
     * Per-account realized summary inside a UTC exit window, optionally
     * restricted to selected accounts / active accounts only.
     *
     * @return array<int, array{trades: int, gross_pnl: float, commission: float, net_pnl: float}>
     */
    public static function summaryByAccountBetweenUTC(
        int $userId,
        string $startUtc,
        string $endUtc,
        int|array $accountId = 0,
        bool $activeOnly = false
    ): array {
        $sql = 'SELECT account_id, COUNT(*) AS trades,
                    COALESCE(SUM(gross_pnl), 0) AS gross_pnl,
                    COALESCE(SUM(commission), 0) AS commission,
                    COALESCE(SUM(net_pnl), 0) AS net_pnl
                FROM trades
                WHERE user_id = ? AND is_open = 0 AND exit_at >= ? AND exit_at <= ?';
        $params = [$userId, $startUtc, $endUtc];
        $sql .= self::accountInSql($accountId, 'account_id', $params);
        $sql .= self::activeAccountSql($activeOnly, 0);
        $sql .= ' GROUP BY account_id';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int)$row['account_id']] = [
                'trades' => (int)$row['trades'],
                'gross_pnl' => round((float)$row['gross_pnl'], 2),
                'commission' => round((float)$row['commission'], 2),
                'net_pnl' => round((float)$row['net_pnl'], 2),
            ];
        }
        return $out;
    }

    /**
     * Net / trades / wins per side over closed trades.
     *
     * @return array<string, array{net: float, trades: int, wins: int}>
     */
    public static function netBySide(int $userId, int|array $accountId = 0, bool $activeOnly = false): array
    {
        $sql = 'SELECT side, COALESCE(SUM(net_pnl), 0) AS net, COUNT(*) AS trades,
                    COALESCE(SUM(CASE WHEN net_pnl > 0 THEN 1 ELSE 0 END), 0) AS wins
             FROM trades
             WHERE user_id = ? AND is_open = 0';
        $params = [$userId];
        $sql .= self::accountInSql($accountId, 'account_id', $params);
        $sql .= self::activeAccountSql($activeOnly, 0);
        $sql .= ' GROUP BY side';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string)$row['side']] = [
                'net' => (float)$row['net'],
                'trades' => (int)$row['trades'],
                'wins' => (int)$row['wins'],
            ];
        }
        return $out;
    }

    /**
     * SQL fragment for "all accounts" aggregates: with $activeOnly, exclude
     * trades of archived accounts. A specific account filter makes it moot.
     */
    /**
     * Normalize an account filter to a list of positive ids.
     * Accepts a single id (0 = no restriction), a list, or null.
     *
     * @param int|array<int, int>|null $accountId
     * @return array<int, int>
     */
    private static function normalizeAccounts($accountId): array
    {
        if (is_array($accountId)) {
            $ids = array_map('intval', $accountId);
        } elseif ($accountId !== null && (int)$accountId > 0) {
            $ids = [(int)$accountId];
        } else {
            return [];
        }
        return array_values(array_unique(array_filter($ids, static fn ($v): bool => $v > 0)));
    }

    /**
     * SQL fragment + bound params for an account restriction.
     *
     * @param int|array<int, int>|null $accountId
     * @param array<int, mixed> $params appended in place
     */
    private static function accountInSql($accountId, string $col, array &$params): string
    {
        $ids = self::normalizeAccounts($accountId);
        if (!$ids) {
            return '';
        }
        $params = array_merge($params, $ids);
        return ' AND ' . $col . ' IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    }

    private static function activeAccountSql(bool $activeOnly, int $accountId, string $col = 'account_id'): string
    {
        return ($activeOnly && $accountId === 0)
            ? " AND $col IN (SELECT id FROM accounts WHERE is_active = 1)"
            : '';
    }
}
