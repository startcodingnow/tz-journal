<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Tag;
use App\Models\Trade;
use App\Services\Insights as InsightsService;

class InsightsController
{
    private const DURATION_BUCKETS = ['<1 min', '1-5 min', '5-15 min', '15-60 min', '1-4 h', '>4 h', 'multi-day'];

    private const R_BUCKETS = [
        ['min' => null, 'max' => -2.0, 'label' => 'at most &minus;2R'],
        ['min' => -2.0, 'max' => -1.0, 'label' => '&minus;2 to &minus;1R'],
        ['min' => -1.0, 'max' => 0.0, 'label' => '&minus;1 to 0R'],
        ['min' => 0.0, 'max' => 1.0, 'label' => '0 to 1R'],
        ['min' => 1.0, 'max' => 2.0, 'label' => '1 to 2R'],
        ['min' => 2.0, 'max' => null, 'label' => '2R and above'],
    ];

    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        // Optional ET date range (realized / exit dates). Empty = all trades.
        $from = $this->dateParam('from');
        $to = $this->dateParam('to');

        $et = new \DateTimeZone('America/New_York');
        $utc = new \DateTimeZone('UTC');
        $startUtc = null;
        $endUtc = null;
        if ($from !== '') {
            $startUtc = (new \DateTimeImmutable($from . ' 00:00:00', $et))->setTimezone($utc)->format('Y-m-d H:i:s');
        }
        if ($to !== '') {
            $endUtc = (new \DateTimeImmutable($to . ' 23:59:59', $et))->setTimezone($utc)->format('Y-m-d H:i:s');
        }
        if ($from !== '' && $to !== '' && strcmp($from, $to) > 0) {
            flash('error', 'The start date is after the end date — showing all trades instead.');
            $from = '';
            $to = '';
            $startUtc = null;
            $endUtc = null;
        }

        $trades = Trade::closedForCharts($userId, 0, $startUtc, $endUtc);

        $tagRows = array_map(static function (array $r): array {
            $r['label'] = $r['name'];
            return $r;
        }, Tag::breakdown($userId, $startUtc, $endUtc));

        view('insights/index', [
            'insights' => InsightsService::generate($trades),
            'symbolRows' => $this->symbolRows($trades),
            'durationRows' => $this->durationRows($trades),
            'rStats' => $this->rStats($trades),
            'rBucketLabels' => array_map(static fn (array $b): string => $b['label'], self::R_BUCKETS),
            'tagRows' => $this->deriveRows($tagRows),
            'from' => $from,
            'to' => $to,
            'rangeActive' => $from !== '' || $to !== '',
            'rangeTrades' => count($trades),
        ]);
    }

    /** Validate a Y-m-d query parameter; return '' when absent or invalid. */
    private function dateParam(string $key): string
    {
        $raw = (string)($_GET[$key] ?? '');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return '';
        }
        return $raw;
    }

    /**
     * @param array<int, array<string, mixed>> $trades
     * @return array<int, array<string, mixed>>
     */
    private function symbolRows(array $trades): array
    {
        $bySymbol = [];
        foreach ($trades as $t) {
            $sym = (string)$t['symbol'];
            $net = (float)$t['net_pnl'];
            if (!isset($bySymbol[$sym])) {
                $bySymbol[$sym] = ['label' => $sym, 'color' => null, 'trades' => 0, 'net' => 0.0, 'wins' => 0, 'losses' => 0, 'gross_profit' => 0.0, 'gross_loss' => 0.0];
            }
            $bySymbol[$sym]['trades']++;
            $bySymbol[$sym]['net'] = round($bySymbol[$sym]['net'] + $net, 2);
            if ($net > 0) {
                $bySymbol[$sym]['wins']++;
                $bySymbol[$sym]['gross_profit'] = round($bySymbol[$sym]['gross_profit'] + $net, 2);
            } elseif ($net < 0) {
                $bySymbol[$sym]['losses']++;
                $bySymbol[$sym]['gross_loss'] = round($bySymbol[$sym]['gross_loss'] + $net, 2);
            }
        }
        $rows = $this->deriveRows(array_values($bySymbol));
        usort($rows, static fn (array $a, array $b): int => $b['net'] <=> $a['net']);
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $trades
     * @return array<int, array<string, mixed>>
     */
    private function durationRows(array $trades): array
    {
        $byBucket = [];
        foreach ($trades as $t) {
            $entry = strtotime((string)$t['entry_at']);
            $exit = strtotime((string)$t['exit_at']);
            if ($entry === false || $exit === false || $exit < $entry) {
                continue;
            }
            $bucket = $this->durationBucket($exit - $entry);
            $net = (float)$t['net_pnl'];
            if (!isset($byBucket[$bucket])) {
                $byBucket[$bucket] = ['label' => $bucket, 'color' => null, 'trades' => 0, 'net' => 0.0, 'wins' => 0, 'losses' => 0, 'gross_profit' => 0.0, 'gross_loss' => 0.0];
            }
            $byBucket[$bucket]['trades']++;
            $byBucket[$bucket]['net'] = round($byBucket[$bucket]['net'] + $net, 2);
            if ($net > 0) {
                $byBucket[$bucket]['wins']++;
                $byBucket[$bucket]['gross_profit'] = round($byBucket[$bucket]['gross_profit'] + $net, 2);
            } elseif ($net < 0) {
                $byBucket[$bucket]['losses']++;
                $byBucket[$bucket]['gross_loss'] = round($byBucket[$bucket]['gross_loss'] + $net, 2);
            }
        }

        $rows = $this->deriveRows(array_values($byBucket));
        usort($rows, function (array $a, array $b): int {
            $ai = array_search($a['label'], self::DURATION_BUCKETS, true);
            $bi = array_search($b['label'], self::DURATION_BUCKETS, true);
            return ($ai === false ? 99 : $ai) <=> ($bi === false ? 99 : $bi);
        });
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $trades
     * @return array<string, mixed>
     */
    private function rStats(array $trades): array
    {
        $stats = [
            'n' => 0,
            'expectancy' => null,
            'avg_win' => null,
            'avg_loss' => null,
            'buckets' => [],
        ];
        $sum = 0.0;
        $winSum = 0.0;
        $winN = 0;
        $lossSum = 0.0;
        $lossN = 0;

        foreach ($trades as $t) {
            if ($t['r_multiple'] === null) {
                continue;
            }
            $r = (float)$t['r_multiple'];
            $stats['n']++;
            $sum += $r;
            if ($r > 0) {
                $winSum += $r;
                $winN++;
            } elseif ($r < 0) {
                $lossSum += $r;
                $lossN++;
            }
            foreach (self::R_BUCKETS as $i => $b) {
                $minOk = $b['min'] === null || $r > $b['min'];
                $maxOk = $b['max'] === null || $r <= $b['max'];
                if ($minOk && $maxOk) {
                    $stats['buckets'][$i] = ($stats['buckets'][$i] ?? 0) + 1;
                    break;
                }
            }
        }

        if ($stats['n'] > 0) {
            $stats['expectancy'] = round($sum / $stats['n'], 2);
            if ($winN > 0) {
                $stats['avg_win'] = round($winSum / $winN, 2);
            }
            if ($lossN > 0) {
                $stats['avg_loss'] = round($lossSum / $lossN, 2);
            }
        }
        return $stats;
    }

    /**
     * Add derived columns (win rate, profit factor, averages) to grouped rows.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function deriveRows(array $rows): array
    {
        foreach ($rows as &$row) {
            $trades = (int)$row['trades'];
            $row['win_rate'] = $trades > 0 ? round((int)$row['wins'] / $trades * 100, 1) : null;
            $grossLoss = (float)$row['gross_loss'];
            $row['profit_factor'] = $grossLoss < 0
                ? round((float)$row['gross_profit'] / abs($grossLoss), 2)
                : ((float)$row['gross_profit'] > 0 ? null : 0.0);
            $row['avg_win'] = (int)$row['wins'] > 0 ? round((float)$row['gross_profit'] / (int)$row['wins'], 2) : null;
            $row['avg_loss'] = (int)$row['losses'] > 0 ? round($grossLoss / (int)$row['losses'], 2) : null;
        }
        unset($row);
        return $rows;
    }

    private function durationBucket(int $secs): string
    {
        if ($secs >= 86400) {
            return 'multi-day';
        }
        if ($secs >= 4 * 3600) {
            return '>4 h';
        }
        if ($secs >= 3600) {
            return '1-4 h';
        }
        if ($secs >= 15 * 60) {
            return '15-60 min';
        }
        if ($secs >= 5 * 60) {
            return '5-15 min';
        }
        if ($secs >= 60) {
            return '1-5 min';
        }
        return '<1 min';
    }
}
