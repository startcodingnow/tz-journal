<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Rule-based insight generation over a user's closed trades — the "find what
 * you should stop doing" layer. Pure computation, no AI, and every finding
 * shows how many trades it is based on.
 */
class Insights
{
    private const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    /**
     * @param array<int, array<string, mixed>> $trades closed trades, ordered by exit_at ASC
     * @return array<int, array{label: string, tone: string, text: string, n: int}>
     */
    public static function generate(array $trades): array
    {
        $out = [];
        $et = new \DateTimeZone('America/New_York');

        $weekdayNet = array_fill(0, 7, 0.0);
        $weekdayCount = array_fill(0, 7, 0);
        $hourNet = array_fill(0, 24, 0.0);
        $hourCount = array_fill(0, 24, 0);
        $monthNet = [];
        $monthCount = [];
        $monthLabel = [];
        $symbolNet = [];
        $symbolCount = [];
        $dayNet = [];
        $dayCount = [];

        $total = count($trades);
        $wins = 0;
        $longestWin = 0;
        $longestLoss = 0;
        $curWin = 0;
        $curLoss = 0;
        $consecLosses = 0;

        // Samples: trades taken immediately after losses (streak BEFORE the trade).
        $afterOneLoss = ['n' => 0, 'wins' => 0];
        $afterTwoLosses = ['n' => 0, 'wins' => 0];

        foreach ($trades as $t) {
            $net = (float)$t['net_pnl'];
            $exitEt = (new \DateTimeImmutable($t['exit_at'], new \DateTimeZone('UTC')))->setTimezone($et);
            $entryEt = (new \DateTimeImmutable($t['entry_at'], new \DateTimeZone('UTC')))->setTimezone($et);

            $w = (int)$entryEt->format('w');
            $weekdayNet[$w] = round($weekdayNet[$w] + $net, 2);
            $weekdayCount[$w]++;

            $h = (int)$entryEt->format('G');
            $hourNet[$h] = round($hourNet[$h] + $net, 2);
            $hourCount[$h]++;

            $mKey = $exitEt->format('Y-m');
            $monthNet[$mKey] = round(($monthNet[$mKey] ?? 0.0) + $net, 2);
            $monthCount[$mKey] = ($monthCount[$mKey] ?? 0) + 1;
            $monthLabel[$mKey] = $exitEt->format('M Y');

            $sym = (string)$t['symbol'];
            $symbolNet[$sym] = round(($symbolNet[$sym] ?? 0.0) + $net, 2);
            $symbolCount[$sym] = ($symbolCount[$sym] ?? 0) + 1;

            $dKey = $exitEt->format('Y-m-d');
            $dayNet[$dKey] = round(($dayNet[$dKey] ?? 0.0) + $net, 2);
            $dayCount[$dKey] = ($dayCount[$dKey] ?? 0) + 1;

            // --- sample classification (based on the streak BEFORE this trade) ---
            if ($consecLosses >= 2) {
                $afterTwoLosses['n']++;
                if ($net > 0) {
                    $afterTwoLosses['wins']++;
                }
            }
            if ($consecLosses >= 1) {
                $afterOneLoss['n']++;
                if ($net > 0) {
                    $afterOneLoss['wins']++;
                }
            }

            // --- update the streak with this trade's result ---
            if ($net > 0) {
                $wins++;
                $consecLosses = 0;
                $curWin++;
                $curLoss = 0;
                $longestWin = max($longestWin, $curWin);
            } elseif ($net < 0) {
                $consecLosses++;
                $curLoss++;
                $curWin = 0;
                $longestLoss = max($longestLoss, $curLoss);
            }
        }

        if ($total === 0) {
            return [];
        }

        $overallWr = round($wins / $total * 100, 1);

        // --- best / worst weekday (min. 3 trades) ---
        $bestWd = null;
        $worstWd = null;
        foreach ($weekdayNet as $wIdx => $net) {
            if ($weekdayCount[$wIdx] < 3) {
                continue;
            }
            if ($bestWd === null || $net > $weekdayNet[$bestWd]) {
                $bestWd = (int)$wIdx;
            }
            if ($worstWd === null || $net < $weekdayNet[$worstWd]) {
                $worstWd = (int)$wIdx;
            }
        }
        if ($bestWd !== null && $weekdayNet[$bestWd] > 0) {
            $out[] = [
                'label' => 'Best day of week',
                'tone' => 'pos',
                'text' => sprintf(
                    '%s is your best day: <strong>%s</strong> across %d trades (entries, ET).',
                    self::WEEKDAYS[$bestWd],
                    self::money($weekdayNet[$bestWd]),
                    $weekdayCount[$bestWd]
                ),
                'n' => $weekdayCount[$bestWd],
            ];
        }
        if ($worstWd !== null && $weekdayNet[$worstWd] < 0 && $worstWd !== $bestWd) {
            $out[] = [
                'label' => 'Worst day of week',
                'tone' => 'neg',
                'text' => sprintf(
                    '%s is your worst day: <strong>%s</strong> across %d trades (entries, ET).',
                    self::WEEKDAYS[$worstWd],
                    self::money($weekdayNet[$worstWd]),
                    $weekdayCount[$worstWd]
                ),
                'n' => $weekdayCount[$worstWd],
            ];
        }

        // --- best / worst hour of day (min. 3 trades) ---
        $bestHour = null;
        $worstHour = null;
        foreach ($hourNet as $h => $net) {
            if ($hourCount[$h] < 3) {
                continue;
            }
            if ($bestHour === null || $net > $hourNet[$bestHour]) {
                $bestHour = (int)$h;
            }
            if ($worstHour === null || $net < $hourNet[$worstHour]) {
                $worstHour = (int)$h;
            }
        }
        if ($bestHour !== null && $hourNet[$bestHour] > 0) {
            $out[] = [
                'label' => 'Best time of day',
                'tone' => 'pos',
                'text' => sprintf(
                    'Entries around <strong>%s</strong> earn the most: <strong>%s</strong> across %d trades (ET).',
                    self::hourLabel($bestHour),
                    self::money($hourNet[$bestHour]),
                    $hourCount[$bestHour]
                ),
                'n' => $hourCount[$bestHour],
            ];
        }
        if ($worstHour !== null && $hourNet[$worstHour] < 0 && $worstHour !== $bestHour) {
            $out[] = [
                'label' => 'Worst time of day',
                'tone' => 'neg',
                'text' => sprintf(
                    'Entries around <strong>%s</strong> cost you: <strong>%s</strong> across %d trades. Consider sitting that hour out (ET).',
                    self::hourLabel($worstHour),
                    self::money($hourNet[$worstHour]),
                    $hourCount[$worstHour]
                ),
                'n' => $hourCount[$worstHour],
            ];
        }

        // --- trading right after a loss / after two losses ---
        if ($afterOneLoss['n'] >= 10) {
            $wr = round($afterOneLoss['wins'] / $afterOneLoss['n'] * 100, 1);
            if (abs($wr - $overallWr) >= 8) {
                $out[] = [
                    'label' => 'Trading right after a loss',
                    'tone' => $wr < $overallWr ? 'neg' : 'pos',
                    'text' => sprintf(
                        'Trades taken right after a loss win <strong>%s%%</strong> vs your overall %s%% (%d trades).',
                        $wr,
                        $overallWr,
                        $afterOneLoss['n']
                    ),
                    'n' => $afterOneLoss['n'],
                ];
            }
        }
        if ($afterTwoLosses['n'] >= 8) {
            $wr = round($afterTwoLosses['wins'] / $afterTwoLosses['n'] * 100, 1);
            $out[] = [
                'label' => 'Trading after two losses in a row',
                'tone' => $wr < $overallWr ? 'neg' : 'pos',
                'text' => sprintf(
                    'After two losses in a row your win rate is <strong>%s%%</strong> (overall %s%%) over %d trades.',
                    $wr,
                    $overallWr,
                    $afterTwoLosses['n']
                ),
                'n' => $afterTwoLosses['n'],
            ];
        }

        // --- overtrading vs pressing the edge ---
        $greenCounts = [];
        $redCounts = [];
        foreach ($dayNet as $key => $net) {
            if ($net > 0) {
                $greenCounts[] = $dayCount[$key];
            } elseif ($net < 0) {
                $redCounts[] = $dayCount[$key];
            }
        }
        $redDays = count($redCounts);
        $greenDays = count($greenCounts);
        if ($redDays >= 3 && $greenDays >= 3) {
            $redAvg = round(array_sum($redCounts) / $redDays, 1);
            $greenAvg = round(array_sum($greenCounts) / $greenDays, 1);
            if ($redAvg > $greenAvg * 1.3) {
                $out[] = [
                    'label' => 'Overtrading on red days',
                    'tone' => 'neg',
                    'text' => sprintf(
                        'On losing days you average <strong>%s trades/day</strong> vs %s on winning days — stopping early on red days would improve results.',
                        $redAvg,
                        $greenAvg
                    ),
                    'n' => $redDays + $greenDays,
                ];
            } elseif ($greenAvg > $redAvg * 1.3) {
                $out[] = [
                    'label' => 'You press your edge',
                    'tone' => 'pos',
                    'text' => sprintf(
                        'You average <strong>%s trades/day</strong> on green days vs %s on red days — good instinct: more when it works, less when it doesn&rsquo;t.',
                        $greenAvg,
                        $redAvg
                    ),
                    'n' => $redDays + $greenDays,
                ];
            }
        }

        // --- instrument edge (min. 2 symbols with 5+ trades) ---
        /** @var string|null $bestSym */
        $bestSym = null;
        /** @var string|null $worstSym */
        $worstSym = null;
        $worstSym = null;
        foreach ($symbolNet as $sym => $net) {
            if ($symbolCount[$sym] < 5) {
                continue;
            }
            if ($bestSym === null || $net > $symbolNet[$bestSym]) {
                $bestSym = $sym;
            }
            if ($worstSym === null || $net < $symbolNet[$worstSym]) {
                $worstSym = $sym;
            }
        }
        if ($bestSym !== null && count($symbolNet) >= 2) {
            if ($symbolNet[$bestSym] > 0) {
                $out[] = self::symbolInsight('Best instrument', 'pos', $bestSym, $symbolNet[$bestSym], $symbolCount[$bestSym]);
            }
            if ($worstSym !== null && $symbolNet[$worstSym] < 0 && $worstSym !== $bestSym) {
                $out[] = self::symbolInsight('Worst instrument', 'neg', $worstSym, $symbolNet[$worstSym], $symbolCount[$worstSym]);
            }
        }

        // --- best / worst month (min. 2 months with 5+ trades) ---
        $bestMonth = null;
        $worstMonth = null;
        foreach ($monthNet as $key => $net) {
            if ($monthCount[$key] < 5) {
                continue;
            }
            if ($bestMonth === null || $net > $monthNet[$bestMonth]) {
                $bestMonth = $key;
            }
            if ($worstMonth === null || $net < $monthNet[$worstMonth]) {
                $worstMonth = $key;
            }
        }
        if ($bestMonth !== null && count($monthNet) >= 2 && $monthNet[$bestMonth] > 0) {
            $out[] = [
                'label' => 'Best month',
                'tone' => 'pos',
                'text' => sprintf(
                    '<strong>%s</strong> is your best month so far: <strong>%s</strong> across %d trades.',
                    $monthLabel[$bestMonth],
                    self::money($monthNet[$bestMonth]),
                    $monthCount[$bestMonth]
                ),
                'n' => $monthCount[$bestMonth],
            ];
        }
        if ($worstMonth !== null && count($monthNet) >= 2 && $monthNet[$worstMonth] < 0 && $worstMonth !== $bestMonth) {
            $out[] = [
                'label' => 'Worst month',
                'tone' => 'neg',
                'text' => sprintf(
                    '<strong>%s</strong> is your toughest month: <strong>%s</strong> across %d trades.',
                    $monthLabel[$worstMonth],
                    self::money($monthNet[$worstMonth]),
                    $monthCount[$worstMonth]
                ),
                'n' => $monthCount[$worstMonth],
            ];
        }

        // --- streaks ---
        if ($longestWin >= 3) {
            $out[] = [
                'label' => 'Longest win streak',
                'tone' => 'pos',
                'text' => sprintf('Your longest win streak is <strong>%d trades</strong> in a row.', $longestWin),
                'n' => $total,
            ];
        }
        if ($longestLoss >= 3) {
            $out[] = [
                'label' => 'Longest loss streak',
                'tone' => 'neg',
                'text' => sprintf(
                    'Your longest loss streak is <strong>%d trades</strong> in a row — worth a rule for when to stop.',
                    $longestLoss
                ),
                'n' => $total,
            ];
        }

        // --- consistency ---
        $tradingDays = $greenDays + $redDays;
        if ($tradingDays >= 5) {
            $ratio = round($greenDays / $tradingDays * 100, 1);
            $out[] = [
                'label' => 'Consistency',
                'tone' => $ratio >= 50 ? 'pos' : 'neg',
                'text' => sprintf('<strong>%d of %d</strong> trading days ended green (%s%%).', $greenDays, $tradingDays, $ratio),
                'n' => $total,
            ];
        }

        return $out;
    }

    /**
     * @return array{label: string, tone: string, text: string, n: int}
     */
    private static function symbolInsight(string $label, string $tone, string $symbol, float $net, int $n): array
    {
        return [
            'label' => $label,
            'tone' => $tone,
            'text' => sprintf(
                '<strong>%s</strong> is your %s instrument: <strong>%s</strong> across %d trades.',
                htmlspecialchars($symbol, ENT_QUOTES, 'UTF-8'),
                $tone === 'pos' ? 'best' : 'worst',
                self::money($net),
                $n
            ),
            'n' => $n,
        ];
    }

    private static function money(float $v): string
    {
        return ($v < 0 ? '-' : '') . '$' . number_format(abs($v), 2);
    }

    private static function hourLabel(int $h): string
    {
        if ($h === 0) {
            return '12 AM';
        }
        if ($h < 12) {
            return $h . ' AM';
        }
        if ($h === 12) {
            return '12 PM';
        }
        return ($h - 12) . ' PM';
    }
}
