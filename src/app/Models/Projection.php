<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\LeadTimeline;
use App\Services\ProjectionEngine;

/**
 * Read-side data for the Projections view.
 *
 * Only active, non-sim real accounts are returned. Breached/archived accounts
 * are excluded from both projection rows and the historical performance sample.
 */
class Projection
{
    /**
     * Active non-sim accounts with all-time stats. Followers remain separate rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function activeAccounts(int $userId): array
    {
        $rows = [];
        foreach (Account::withStats($userId, null, false) as $account) {
            if ((string)($account['account_status'] ?? 'active') !== 'active') {
                continue;
            }
            if (ProjectionEngine::isSim($account)) {
                continue;
            }
            $rows[] = $account;
        }
        return $rows;
    }

    /**
     * Closed-trade history and actual daily net P&L for active accounts inside
     * an ET date window. Trades are normalized per contract into points and
     * commission per contract for scenario scaling.
     *
     * @param array<int, int> $accountIds
     * @return array<int, array<string, mixed>>
     */
    public static function tradeData(int $userId, array $accountIds, string $fromDate, string $toDate): array
    {
        if (!$accountIds) {
            return [];
        }
        $fromBounds = et_day_bounds_utc($fromDate);
        $toBounds = et_day_bounds_utc($toDate);
        if ($fromBounds === null || $toBounds === null) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
        $stmt = db()->prepare(
            "SELECT t.account_id, t.exit_at, t.quantity, t.gross_pnl, t.commission, t.net_pnl,
                    t.instrument_id, i.symbol, i.point_value
             FROM trades t
             JOIN instruments i ON i.id = t.instrument_id
             WHERE t.user_id = ? AND t.is_open = 0
               AND t.account_id IN ($placeholders)
               AND t.exit_at >= ? AND t.exit_at <= ?
             ORDER BY t.exit_at ASC, t.id ASC"
        );
        $stmt->execute(array_merge([$userId], $accountIds, [$fromBounds[0], $toBounds[1]]));

        $et = new \DateTimeZone('America/New_York');
        $utc = new \DateTimeZone('UTC');
        $out = [];
        foreach ($accountIds as $aid) {
            $out[(int)$aid] = [
                'first_date' => null,
                'latest' => null,
                'daily' => [],
                'history' => [],
            ];
        }
        foreach ($stmt->fetchAll() as $row) {
            $aid = (int)$row['account_id'];
            if (!isset($out[$aid])) {
                continue;
            }
            $date = (new \DateTimeImmutable((string)$row['exit_at'], $utc))->setTimezone($et)->format('Y-m-d');
            $qty = max(1, (int)$row['quantity']);
            $pointValue = (float)$row['point_value'];
            if ($pointValue <= 0.0) {
                $pointValue = 1.0;
            }
            $points = (float)$row['gross_pnl'] / $qty / $pointValue;
            $fee1 = (float)$row['commission'] / $qty;
            $net = (float)$row['net_pnl'];

            if ($out[$aid]['first_date'] === null) {
                $out[$aid]['first_date'] = $date;
            }
            $out[$aid]['latest'] = [
                'instrument_id' => (int)$row['instrument_id'],
                'symbol' => (string)$row['symbol'],
                'quantity' => $qty,
                'exit_at' => (string)$row['exit_at'],
            ];
            if (!isset($out[$aid]['daily'][$date])) {
                $out[$aid]['daily'][$date] = [
                    'net' => 0.0,
                    'points' => 0.0,
                    'fee1' => 0.0,
                    'trades' => 0,
                ];
            }
            $out[$aid]['daily'][$date]['net'] = round($out[$aid]['daily'][$date]['net'] + $net, 2);
            $out[$aid]['daily'][$date]['points'] += $points;
            $out[$aid]['daily'][$date]['fee1'] += $fee1;
            $out[$aid]['daily'][$date]['trades']++;
        }
        foreach ($out as &$info) {
            ksort($info['daily']);
            $history = [];
            foreach ($info['daily'] as $date => $day) {
                $history[] = [
                    'date' => (string)$date,
                    'points' => (float)$day['points'],
                    'fee1' => (float)$day['fee1'],
                ];
            }
            $info['history'] = $history;
        }
        unset($info);
        return $out;
    }

    /**
     * Cash-flow effects inside the ET date window, grouped by account and date.
     * Regular transfers always count; payouts only once paid.
     *
     * @param array<int, int> $accountIds
     * @return array<int, array<string, float>>
     */
    public static function transfersData(int $userId, array $accountIds, string $fromDate, string $toDate): array
    {
        if (!$accountIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
        $stmt = db()->prepare(
            "SELECT account_id, transfer_date, direction, amount
             FROM account_transfers
             WHERE user_id = ? AND account_id IN ($placeholders)
               AND transfer_date >= ? AND transfer_date <= ?
               AND (kind = 'transfer' OR (kind = 'payout' AND payout_status = 'paid'))
             ORDER BY transfer_date ASC, id ASC"
        );
        $stmt->execute(array_merge([$userId], $accountIds, [$fromDate, $toDate]));
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $aid = (int)$row['account_id'];
            $date = (string)$row['transfer_date'];
            $delta = $row['direction'] === 'deposit' ? (float)$row['amount'] : -(float)$row['amount'];
            $out[$aid][$date] = round(($out[$aid][$date] ?? 0.0) + $delta, 2);
        }
        return $out;
    }

    /**
     * Decorated lead-account timeline excluding Sim accounts.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function leadTimeline(int $userId): array
    {
        $decorated = LeadTimeline::decorate(AccountLeadHistory::forUser($userId));
        $out = [];
        foreach ($decorated as $entry) {
            if (ProjectionEngine::isSim([
                'name' => (string)($entry['account_name'] ?? ''),
                'provider' => (string)($entry['provider'] ?? ''),
            ])) {
                continue;
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * Daily lead-only per-contract history from the lead timeline, clipped to
     * an ET date window. Includes breached lead accounts; excludes followers.
     *
     * @return array<string, mixed>
     */
    public static function leadHistory(int $userId, string $fromDate, string $toDate): array
    {
        $timeline = self::leadTimeline($userId);
        $segments = LeadTimeline::clip($timeline, $fromDate, $toDate, $toDate);
        $et = new \DateTimeZone('America/New_York');
        $utc = new \DateTimeZone('UTC');
        $daily = [];
        $periods = [];
        $tradeCount = 0;
        if ($segments) {
            $stmt = db()->prepare(
                'SELECT t.exit_at, t.quantity, t.gross_pnl, t.commission, i.point_value
                 FROM trades t
                 JOIN instruments i ON i.id = t.instrument_id
                 WHERE t.user_id = ? AND t.is_open = 0 AND t.account_id = ?
                   AND t.exit_at >= ? AND t.exit_at <= ?
                 ORDER BY t.exit_at ASC, t.id ASC'
            );
            foreach ($segments as $seg) {
                $segFrom = (string)$seg['from'];
                $segTo = (string)$seg['to'];
                $boundsFrom = et_day_bounds_utc($segFrom);
                $boundsTo = et_day_bounds_utc($segTo);
                if ($boundsFrom === null || $boundsTo === null) {
                    continue;
                }
                $stmt->execute([$userId, (int)$seg['account_id'], $boundsFrom[0], $boundsTo[1]]);
                $segTrades = 0;
                $segDays = [];
                foreach ($stmt->fetchAll() as $row) {
                    $date = (new \DateTimeImmutable((string)$row['exit_at'], $utc))->setTimezone($et)->format('Y-m-d');
                    $qty = max(1, (int)$row['quantity']);
                    $pointValue = (float)$row['point_value'];
                    if ($pointValue <= 0.0) {
                        $pointValue = 1.0;
                    }
                    $points = (float)$row['gross_pnl'] / $qty / $pointValue;
                    $fee1 = (float)$row['commission'] / $qty;
                    if (!isset($daily[$date])) {
                        $daily[$date] = ['points' => 0.0, 'fee1' => 0.0];
                    }
                    $daily[$date]['points'] += $points;
                    $daily[$date]['fee1'] += $fee1;
                    $segTrades++;
                    $segDays[$date] = true;
                }
                $tradeCount += $segTrades;
                $periods[] = [
                    'account_id' => (int)$seg['account_id'],
                    'account_name' => (string)($seg['account_name'] ?? ''),
                    'from' => $segFrom,
                    'to' => $segTo,
                    'trades' => $segTrades,
                    'days' => count($segDays),
                ];
            }
        }
        ksort($daily);
        $history = [];
        foreach ($daily as $date => $day) {
            $history[] = [
                'date' => (string)$date,
                'points' => (float)$day['points'],
                'fee1' => (float)$day['fee1'],
            ];
        }
        return [
            'history' => $history,
            'trade_count' => $tradeCount,
            'active_days' => count($history),
            'periods' => $periods,
            'from' => $segments ? (string)$segments[0]['from'] : null,
            'to' => $segments ? (string)$segments[count($segments) - 1]['to'] : null,
            'first_trade_date' => $history ? (string)$history[0]['date'] : null,
            'last_trade_date' => $history ? (string)$history[count($history) - 1]['date'] : null,
        ];
    }

}
