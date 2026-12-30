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
    /** Prop-company display priority on the Accounts P&L list. */
    private const PROVIDER_ORDER = [
        'ninjatrader' => 0,
        'lucid' => 1,
        'tradeify' => 2,
    ];

    /**
     * Column metadata for the Accounts P&L list (default order = array keys).
     * Account is the locked first column.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function columns(): array
    {
        return [
            'account' => ['label' => 'Account'],
            'provider' => ['label' => 'Provider'],
            'broker_account' => ['label' => 'Broker account'],
            'gross_pnl' => [
                'label' => 'Gross P&L',
                'num' => true,
                'tip' => 'Total gross result of closed trades before commissions: price move × point value × quantity, summed across the account.',
            ],
            'net_pnl' => [
                'label' => 'Net P&L',
                'num' => true,
                'strong' => true,
                'tip' => 'Total realized result after commissions: gross P&L minus commissions and extra per-side fees. This is the account\'s journal P&L.',
            ],
            'packages_pnl' => [
                'label' => 'Packages P&L',
                'num' => true,
                'tip' => 'Sum of NinjaTrader chart trade-package results (TradePnL from the Charts page) for this account. Packages are tracked separately and are not included in Gross or Net P&L.',
                'tip_pos' => 'below-left',
            ],
            'win_rate' => ['label' => 'Win rate', 'num' => true],
            'w_l' => [
                'label' => 'W / L',
                'num' => true,
                'tip' => 'Winning vs losing closed trades in this account: a trade with net P&L above $0 is a win, below $0 a loss; breakeven trades count in neither.',
            ],
            'closed' => ['label' => 'Closed', 'num' => true],
            'min_balance' => [
                'label' => 'Min balance',
                'num' => true,
                'tip' => 'Minimum Balance (MB) — current minimum balance floor for the account. Trailing floors move up as profits set new highs; update from the prop dashboard when it changes.',
            ],
            'dll' => [
                'label' => 'DLL',
                'num' => true,
                'tip' => 'Daily Loss Limit — maximum loss allowed in one trading session. Hitting it is normally a soft breach: trading pauses until the next session, not an account failure.',
            ],
            'commissions' => ['label' => 'Commissions', 'num' => true],
        ];
    }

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

    /** Lower default rank: NinjaTrader, Lucid, Tradeify, then other providers. */
    public static function providerRank(string $provider): int
    {
        return self::PROVIDER_ORDER[strtolower(trim($provider))] ?? count(self::PROVIDER_ORDER);
    }

    /**
     * Effective provider order: saved/configured providers first, then any new
     * providers appended by default rank and alphabetically. Provider matching
     * is case-insensitive; the returned labels use the account casing.
     *
     * @param array<int, string> $providers distinct providers from accounts
     * @param array<int, string> $savedOrder user's saved provider order
     * @return array<int, string>
     */
    public static function providerOrder(array $providers, array $savedOrder = []): array
    {
        $available = [];
        foreach ($providers as $provider) {
            $provider = trim((string)$provider);
            if ($provider === '') {
                continue;
            }
            $key = mb_strtolower($provider);
            if (!isset($available[$key])) {
                $available[$key] = $provider;
            }
        }

        $ordered = [];
        $used = [];
        foreach ($savedOrder as $provider) {
            $key = mb_strtolower(trim((string)$provider));
            if (isset($available[$key]) && !isset($used[$key])) {
                $ordered[] = $available[$key];
                $used[$key] = true;
            }
        }

        $remaining = [];
        foreach ($available as $key => $provider) {
            if (!isset($used[$key])) {
                $remaining[] = $provider;
            }
        }
        usort($remaining, static function (string $a, string $b): int {
            $rank = self::providerRank($a) <=> self::providerRank($b);
            return $rank !== 0 ? $rank : strcasecmp($a, $b);
        });

        return array_merge($ordered, $remaining);
    }

    /**
     * Move one provider one position up or down in an ordered provider list.
     * Unknown providers or boundary moves return the list unchanged.
     *
     * @param array<int, string> $providers
     * @return array<int, string>
     */
    public static function moveProvider(array $providers, string $provider, string $direction): array
    {
        $providers = array_values($providers);
        $needle = mb_strtolower(trim($provider));
        $index = null;
        foreach ($providers as $i => $p) {
            if (mb_strtolower(trim((string)$p)) === $needle) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            return $providers;
        }
        $target = $direction === 'up' ? $index - 1 : ($direction === 'down' ? $index + 1 : $index);
        if ($target < 0 || $target >= count($providers) || $target === $index) {
            return $providers;
        }
        [$providers[$index], $providers[$target]] = [$providers[$target], $providers[$index]];
        return $providers;
    }

    /**
     * List-view ordering: configured provider order (default NinjaTrader → Lucid
     * → Tradeify → others alphabetically when no order is supplied), then
     * account name A–Z within each provider.
     *
     * @param array<int, array<string, mixed>> $accounts
     * @param array<int, string> $providerOrder ordered provider labels
     * @return array<int, array<string, mixed>>
     */
    public static function sortAccounts(array $accounts, array $providerOrder = []): array
    {
        $rankByProvider = [];
        foreach ($providerOrder as $i => $provider) {
            $key = mb_strtolower(trim((string)$provider));
            if ($key !== '' && !isset($rankByProvider[$key])) {
                $rankByProvider[$key] = $i;
            }
        }
        $fallbackBase = count($rankByProvider);

        usort($accounts, static function (array $a, array $b) use ($rankByProvider, $fallbackBase): int {
            $providerA = (string)($a['provider'] ?? '');
            $providerB = (string)($b['provider'] ?? '');
            $rankA = $rankByProvider[mb_strtolower(trim($providerA))] ?? ($fallbackBase + self::providerRank($providerA));
            $rankB = $rankByProvider[mb_strtolower(trim($providerB))] ?? ($fallbackBase + self::providerRank($providerB));
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            $providerCmp = strcasecmp($providerA, $providerB);
            if ($providerCmp !== 0) {
                return $providerCmp;
            }

            return strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
        });
        return $accounts;
    }
}
