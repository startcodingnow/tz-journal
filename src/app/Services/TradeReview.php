<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure Trade Review aggregation and best/worst ranking.
 * Rows are closed trades with at least net_pnl/entry_at/exit_at/id.
 */
class TradeReview
{
    /** @var array<int, string> */
    public const LIMITS = [5 => '5', 10 => '10', 20 => '20', 0 => 'All'];

    /**
     * @param array<int, array<string, mixed>> $trades
     * @return array{summary: array<string, mixed>, best: array<int, array<string, mixed>>, worst: array<int, array<string, mixed>>}
     */
    public static function analyze(array $trades, int $limit = 10): array
    {
        $rows = [];
        $net = 0.0;
        $gross = 0.0;
        $commission = 0.0;
        $wins = 0;
        $losses = 0;
        $winNet = 0.0;
        $lossNet = 0.0;

        foreach ($trades as $trade) {
            $row = $trade;
            $rowNet = (float)($trade['net_pnl'] ?? 0);
            $rowGross = (float)($trade['gross_pnl'] ?? 0);
            $rowCommission = (float)($trade['commission'] ?? 0);
            $row['net_pnl'] = $rowNet;
            $row['gross_pnl'] = $rowGross;
            $row['commission'] = $rowCommission;

            $entryTs = strtotime((string)($trade['entry_at'] ?? '') . ' UTC');
            $exitTs = strtotime((string)($trade['exit_at'] ?? '') . ' UTC');
            $row['duration_seconds'] = ($entryTs !== false && $exitTs !== false && $exitTs >= $entryTs)
                ? $exitTs - $entryTs
                : null;

            $net += $rowNet;
            $gross += $rowGross;
            $commission += $rowCommission;
            if ($rowNet > 0) {
                $wins++;
                $winNet += $rowNet;
            } elseif ($rowNet < 0) {
                $losses++;
                $lossNet += $rowNet;
            }
            $rows[] = $row;
        }

        $best = $rows;
        usort($best, static function (array $a, array $b): int {
            $cmp = $b['net_pnl'] <=> $a['net_pnl'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp((string)($b['exit_at'] ?? ''), (string)($a['exit_at'] ?? ''));
            return $cmp !== 0 ? $cmp : ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        });
        $worst = $rows;
        usort($worst, static function (array $a, array $b): int {
            $cmp = $a['net_pnl'] <=> $b['net_pnl'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp((string)($a['exit_at'] ?? ''), (string)($b['exit_at'] ?? ''));
            return $cmp !== 0 ? $cmp : ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
        });

        $count = count($rows);
        $limit = max(0, $limit);
        $bestOut = $limit > 0 ? array_slice($best, 0, $limit) : $best;
        $worstOut = $limit > 0 ? array_slice($worst, 0, $limit) : $worst;

        return [
            'summary' => [
                'trades' => $count,
                'net_pnl' => round($net, 2),
                'gross_pnl' => round($gross, 2),
                'commission' => round($commission, 2),
                'wins' => $wins,
                'losses' => $losses,
                'win_rate' => $count > 0 ? round($wins / $count * 100, 1) : null,
                'avg_win' => $wins > 0 ? round($winNet / $wins, 2) : null,
                'avg_loss' => $losses > 0 ? round($lossNet / $losses, 2) : null,
                'best_trade' => $best[0] ?? null,
                'worst_trade' => $worst[0] ?? null,
            ],
            'best' => $bestOut,
            'worst' => $worstOut,
        ];
    }
}
