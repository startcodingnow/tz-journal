<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure aggregation helpers for the Accounts P&L list view.
 *
 * Rows come from Account::withStats(): one row per account with all-time
 * closed-trade totals (is_active, trades, wins, losses, gross_pnl, commission,
 * net_pnl, packages_n, packages_net). Kept separate from the controller so the
 * totals/win-rate rules can be contract-tested without a database.
 */
class AccountPnl
{
    /**
     * @param array<int, array<string, mixed>> $accounts
     * @return array{
     *   accounts: int,
     *   active: int,
     *   archived: int,
     *   trades: int,
     *   wins: int,
     *   losses: int,
     *   win_rate: float|null,
     *   gross_pnl: float,
     *   commission: float,
     *   net_pnl: float,
     *   packages_net: float
     * }
     */
    public static function summarize(array $accounts): array
    {
        $summary = [
            'accounts' => count($accounts),
            'active' => 0,
            'archived' => 0,
            'trades' => 0,
            'wins' => 0,
            'losses' => 0,
            'win_rate' => null,
            'gross_pnl' => 0.0,
            'commission' => 0.0,
            'net_pnl' => 0.0,
            'packages_net' => 0.0,
        ];

        foreach ($accounts as $a) {
            if ((int)($a['is_active'] ?? 1) === 1) {
                $summary['active']++;
            } else {
                $summary['archived']++;
            }
            $summary['trades'] += (int)($a['trades'] ?? 0);
            $summary['wins'] += (int)($a['wins'] ?? 0);
            $summary['losses'] += (int)($a['losses'] ?? 0);
            $summary['gross_pnl'] += (float)($a['gross_pnl'] ?? 0);
            $summary['commission'] += (float)($a['commission'] ?? 0);
            $summary['net_pnl'] += (float)($a['net_pnl'] ?? 0);
            $summary['packages_net'] += (float)($a['packages_net'] ?? 0);
        }

        foreach (['gross_pnl', 'commission', 'net_pnl', 'packages_net'] as $key) {
            $summary[$key] = round($summary[$key], 2);
        }
        $summary['win_rate'] = $summary['trades'] > 0
            ? round($summary['wins'] / $summary['trades'] * 100, 1)
            : null;

        return $summary;
    }

    /** Win rate for one row (winning closed trades / all closed trades). */
    public static function winRate(array $account): ?float
    {
        $trades = (int)($account['trades'] ?? 0);
        if ($trades <= 0) {
            return null;
        }
        return round((int)($account['wins'] ?? 0) / $trades * 100, 1);
    }
}
