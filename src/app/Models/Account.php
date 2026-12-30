<?php
declare(strict_types=1);

namespace App\Models;

class Account
{
    /** @return array<int, array<string, mixed>> */
    public static function forUser(int $userId, bool $includeInactive = false): array
    {
        $sql = 'SELECT id, name, provider, broker_account_number, commission_mode, currency, is_active
                FROM accounts WHERE user_id = ?';
        if (!$includeInactive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY name';
        $stmt = db()->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Distinct provider names for one user, including archived accounts.
     *
     * @return array<int, string>
     */
    public static function providersForUser(int $userId): array
    {
        $stmt = db()->prepare('SELECT DISTINCT provider FROM accounts WHERE user_id = ? ORDER BY provider');
        $stmt->execute([$userId]);
        return array_map(
            static fn (mixed $provider): string => (string)$provider,
            $stmt->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    /**
     * Accounts (optionally of one provider) with per-account closed-trade stats.
     * With $includeInactive, archived accounts are returned too (is_active = 0).
     * Optional UTC exit bounds restrict trade and package stats to a period.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function withStats(
        int $userId,
        ?string $provider = null,
        bool $includeInactive = false,
        ?string $startUtc = null,
        ?string $endUtc = null
    ): array {
        $packagesNet = '(SELECT COALESCE(SUM(tp.net_pnl), 0) FROM trade_packages tp WHERE tp.account_id = a.id';
        $packagesCount = '(SELECT COUNT(*) FROM trade_packages tp WHERE tp.account_id = a.id';
        $subParams = [];
        if ($startUtc !== null) {
            $packagesNet .= ' AND tp.last_event_utc >= ?';
            $subParams[] = $startUtc;
        }
        if ($endUtc !== null) {
            $packagesNet .= ' AND tp.last_event_utc <= ?';
            $subParams[] = $endUtc;
        }
        $packagesNet .= ')';
        if ($startUtc !== null) {
            $packagesCount .= ' AND tp.last_event_utc >= ?';
            $subParams[] = $startUtc;
        }
        if ($endUtc !== null) {
            $packagesCount .= ' AND tp.last_event_utc <= ?';
            $subParams[] = $endUtc;
        }
        $packagesCount .= ')';

        $sql = 'SELECT a.id, a.name, a.provider, a.broker_account_number, a.commission_mode,
                    a.is_active, a.account_type, a.account_status,
                    a.extra_fee_per_side, a.fallback_commission_per_side,
                    a.daily_loss_limit, a.minimum_balance,
                    a.evaluation_profit_target,
                    a.starting_balance, a.funded_at,
                    a.currency, a.created_at,
                    COUNT(t.id) AS trades,
                    COALESCE(SUM(t.net_pnl), 0) AS net_pnl,
                    COALESCE(SUM(t.gross_pnl), 0) AS gross_pnl,
                    COALESCE(SUM(t.commission), 0) AS commission,
                    COALESCE(SUM(CASE WHEN t.net_pnl > 0 THEN 1 ELSE 0 END), 0) AS wins,
                    COALESCE(SUM(CASE WHEN t.net_pnl < 0 THEN 1 ELSE 0 END), 0) AS losses,
                    (SELECT COALESCE(SUM(CASE WHEN atr.direction = \'deposit\' THEN atr.amount ELSE -atr.amount END), 0)
                     FROM account_transfers atr
                     WHERE atr.account_id = a.id
                       AND (atr.kind = \'transfer\' OR (atr.kind = \'payout\' AND atr.payout_status = \'paid\'))) AS transfers_net,
                    ' . $packagesNet . ' AS packages_net,
                    ' . $packagesCount . ' AS packages_n
             FROM accounts a
             LEFT JOIN trades t ON t.account_id = a.id AND t.is_open = 0';
        $joinParams = [];
        if ($startUtc !== null) {
            $sql .= ' AND t.exit_at >= ?';
            $joinParams[] = $startUtc;
        }
        if ($endUtc !== null) {
            $sql .= ' AND t.exit_at <= ?';
            $joinParams[] = $endUtc;
        }
        $sql .= ' WHERE a.user_id = ?';
        $params = array_merge($subParams, $joinParams, [$userId]);
        if (!$includeInactive) {
            $sql .= ' AND a.is_active = 1';
        }
        if ($provider !== null) {
            $sql .= ' AND a.provider = ?';
            $params[] = $provider;
        }
        $sql .= ' GROUP BY a.id ORDER BY a.name';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Accounts with a daily loss limit configured (prop gauges on the dashboard).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function withDailyLimits(int $userId, int|array $accountId = 0): array
    {
        $sql = 'SELECT id, name, daily_loss_limit, minimum_balance FROM accounts
                WHERE user_id = ? AND is_active = 1 AND daily_loss_limit IS NOT NULL';
        $params = [$userId];
        $ids = is_array($accountId) ? array_values(array_filter(array_map('intval', $accountId))) : ((int)$accountId > 0 ? [(int)$accountId] : []);
        if ($ids) {
            $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        }
        $sql .= ' ORDER BY name';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Broker providers with aggregated stats for the accounts overview.
     * Providers whose accounts are all archived still appear (with a count),
     * so they stay reachable for restoring.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function providersWithStats(int $userId): array
    {
        $stmt = db()->prepare(
            'SELECT a.provider,
                    COUNT(DISTINCT CASE WHEN a.is_active = 1 THEN a.id END) AS accounts,
                    COUNT(DISTINCT CASE WHEN a.is_active = 0 THEN a.id END) AS archived,
                    COUNT(CASE WHEN a.is_active = 1 THEN t.id END) AS trades,
                    COALESCE(SUM(CASE WHEN a.is_active = 1 THEN t.net_pnl END), 0) AS net_pnl
             FROM accounts a
             LEFT JOIN trades t ON t.account_id = a.id AND t.is_open = 0
             WHERE a.user_id = ?
             GROUP BY a.provider
             ORDER BY a.provider'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** Archive (active=false) or restore (active=true) an account. */
    public static function setActive(int $userId, int $id, bool $active): void
    {
        db()->prepare('UPDATE accounts SET is_active = ? WHERE id = ? AND user_id = ?')
            ->execute([$active ? 1 : 0, $id, $userId]);
    }

    /** @return array<string, mixed>|null */
    public static function findForUser(int $userId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM accounts WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        return $stmt->fetch() ?: null;
    }

    public static function update(
        int $userId,
        int $id,
        string $name,
        string $commissionMode,
        ?float $dailyLossLimit = null,
        ?float $minimumBalance = null,
        ?float $startingBalance = null,
        ?string $fundedAt = null,
        ?float $extraFeePerSide = null,
        ?float $fallbackCommissionPerSide = null,
        ?float $evaluationProfitTarget = null,
        ?string $accountType = null,
        string $accountStatus = 'active'
    ): void {
        db()->prepare(
            'UPDATE accounts
             SET name = ?, account_type = ?, account_status = ?, commission_mode = ?,
                 daily_loss_limit = ?, minimum_balance = ?, evaluation_profit_target = ?,
                 starting_balance = ?, funded_at = ?, extra_fee_per_side = ?,
                 fallback_commission_per_side = ?
             WHERE id = ? AND user_id = ?'
        )->execute([
            $name, $accountType !== '' ? $accountType : null, $accountStatus, $commissionMode,
            $dailyLossLimit, $minimumBalance, $evaluationProfitTarget,
            $startingBalance, $fundedAt, $extraFeePerSide, $fallbackCommissionPerSide, $id, $userId,
        ]);
    }

    /**
     * Sum of configured starting balances (optionally one account).
     */
    public static function startingBalanceSum(int $userId, int|array $accountId = 0): float
    {
        $sql = 'SELECT COALESCE(SUM(starting_balance), 0) FROM accounts
                WHERE user_id = ? AND is_active = 1 AND starting_balance IS NOT NULL';
        $params = [$userId];
        $ids = is_array($accountId) ? array_values(array_filter(array_map('intval', $accountId))) : ((int)$accountId > 0 ? [(int)$accountId] : []);
        if ($ids) {
            $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Earliest funding date among accounts in scope (starting balance set), or null.
     */
    public static function earliestFundedAt(int $userId, int|array $accountId = 0): ?string
    {
        $sql = 'SELECT MIN(funded_at) FROM accounts
                WHERE user_id = ? AND is_active = 1 AND starting_balance IS NOT NULL AND funded_at IS NOT NULL';
        $params = [$userId];
        $ids = is_array($accountId) ? array_values(array_filter(array_map('intval', $accountId))) : ((int)$accountId > 0 ? [(int)$accountId] : []);
        if ($ids) {
            $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value !== null ? (string)$value : null;
    }

    public static function create(int $userId, string $name, string $provider, string $brokerNumber, string $commissionMode): int
    {
        $stmt = db()->prepare(
            'INSERT INTO accounts (user_id, name, provider, broker_account_number, commission_mode, currency)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $name, $provider, $brokerNumber, $commissionMode, 'USD']);
        return (int)db()->lastInsertId();
    }

    /** Is the broker account number already used by this user? */
    public static function numberExists(int $userId, string $brokerNumber): bool
    {
        $stmt = db()->prepare('SELECT id FROM accounts WHERE user_id = ? AND broker_account_number = ?');
        $stmt->execute([$userId, $brokerNumber]);
        return (bool)$stmt->fetch();
    }
}
