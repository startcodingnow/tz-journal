<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure scenario projection engine for the Projections view.
 *
 * Timeline rules:
 * - Timeline starts 1 Dec 2026; actual results through as-of date are included
 *   for real accounts and the forecast continues on subsequent trading days.
 * - Historical performance sample uses only eligible active-account trades from
 *   1 Dec 2026 onward (breached/sim accounts are excluded by the caller).
 * - Each account is projected independently; if an account has no own trade
 *   history, the pooled active-account history is used.
 *
 * All calculations are USD, closed-trade net, ET calendar days.
 */
class ProjectionEngine
{
    public const TIMELINE_START = '2026-12-01';
    public const DEFAULT_END = '2027-12-31';

    /** @return array<string, array<string, mixed>> */
    public static function plans(): array
    {
        return [
            'live' => [
                'label' => 'Live account',
                'kind' => 'live',
                'default_balance' => null,
                'eval_start' => null,
                'eval_target' => null,
                'eval_consistency' => null,
                'funded_plan' => null,
                'funded_start' => null,
                'payout_mode' => null,
                'payout_threshold' => null,
                'payout_amount' => null,
                'min_winning_days' => 0,
                'min_daily_profit' => 0.0,
                'max_payouts' => null,
                'buffer' => null,
                'min_payout' => null,
                'payout_split' => 1.0,
                'dll' => null,
                'max_daily_profit_live' => null,
                'fee_per_contract' => 1.88,
            ],
            'lucidflex_50k_eval' => [
                'label' => 'LucidFlex 50K Evaluation',
                'kind' => 'eval',
                'default_balance' => 50000.0,
                'eval_start' => 50000.0,
                'eval_target' => 3000.0,
                'eval_consistency' => null,
                'funded_plan' => 'lucidflex_50k_funded',
                'funded_start' => 50000.0,
                'payout_mode' => null,
                'payout_threshold' => null,
                'payout_amount' => null,
                'min_winning_days' => 0,
                'min_daily_profit' => 0.0,
                'max_payouts' => null,
                'buffer' => null,
                'min_payout' => null,
                'payout_split' => 1.0,
                'dll' => null,
                'max_daily_profit_live' => null,
                'fee_per_contract' => 1.0,
            ],
            'lucidflex_50k_funded' => [
                'label' => 'LucidFlex 50K Funded',
                'kind' => 'funded',
                'default_balance' => 50000.0,
                'eval_start' => null,
                'eval_target' => null,
                'eval_consistency' => null,
                'funded_plan' => null,
                'funded_start' => 50000.0,
                'payout_mode' => 'flex',
                'payout_threshold' => 54000.0,
                'payout_amount' => 2000.0,
                'min_winning_days' => 5,
                'min_daily_profit' => 150.0,
                'max_payouts' => 5,
                'buffer' => null,
                'min_payout' => 500.0,
                'locked_floor' => 50100.0,
                'max_payout_fraction' => 0.5,
                'payout_split' => 0.90,
                'dll' => null,
                'max_daily_profit_live' => null,
                'fee_per_contract' => 1.0,
            ],
            'luciddaily_25k_eval' => [
                'label' => 'LucidDaily 25K Intraday Evaluation',
                'kind' => 'eval',
                'default_balance' => 25000.0,
                'eval_start' => 25000.0,
                'eval_target' => 1250.0,
                'eval_consistency' => 0.40,
                'funded_plan' => 'luciddaily_25k_funded',
                'funded_start' => 25000.0,
                'payout_mode' => null,
                'payout_threshold' => null,
                'payout_amount' => null,
                'min_winning_days' => 0,
                'min_daily_profit' => 0.0,
                'max_payouts' => null,
                'buffer' => null,
                'min_payout' => null,
                'payout_split' => 1.0,
                'dll' => 600.0,
                'max_daily_profit_live' => null,
                'fee_per_contract' => 1.0,
            ],
            'luciddaily_25k_funded' => [
                'label' => 'LucidDaily 25K Intraday Funded',
                'kind' => 'funded',
                'default_balance' => 25000.0,
                'eval_start' => null,
                'eval_target' => null,
                'eval_consistency' => null,
                'funded_plan' => null,
                'funded_start' => 25000.0,
                'payout_mode' => 'daily_buffer',
                'payout_threshold' => null,
                'payout_amount' => null,
                'min_winning_days' => 0,
                'min_daily_profit' => 0.0,
                'max_payouts' => null,
                'buffer' => 26100.0,
                'min_payout' => 500.0,
                'locked_floor' => 25100.0,
                'max_payout_fraction' => null,
                'payout_split' => 0.90,
                'dll' => 600.0,
                'max_daily_profit_live' => 6000.0,
                'fee_per_contract' => 1.0,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function plan(string $key): array
    {
        $plans = self::plans();
        return $plans[$key] ?? $plans['live'];
    }

    /** @return array<string, string> key => label */
    public static function planOptions(): array
    {
        $out = [];
        foreach (self::plans() as $key => $plan) {
            $out[$key] = (string)$plan['label'];
        }
        return $out;
    }

    /** @param array<string, mixed> $account */
    public static function detectPlan(array $account): string
    {
        $name = strtoupper(trim((string)($account['name'] ?? '')));
        $type = strtolower(trim((string)($account['account_type'] ?? '')));
        $provider = strtolower(trim((string)($account['provider'] ?? '')));

        if (str_contains($name, 'LFE')) {
            return 'lucidflex_50k_eval';
        }
        if (str_contains($name, 'LFF')) {
            return 'lucidflex_50k_funded';
        }
        if (str_contains($name, 'LDI')) {
            return 'luciddaily_25k_eval';
        }
        if (str_contains($name, 'LDF')) {
            return 'luciddaily_25k_funded';
        }
        if ($provider === 'lucid') {
            if (str_contains($type, 'funded')) {
                return str_contains($type, 'daily') ? 'luciddaily_25k_funded' : 'lucidflex_50k_funded';
            }
            if (str_contains($type, 'daily')) {
                return 'luciddaily_25k_eval';
            }
            if (str_contains($type, 'flex')) {
                return 'lucidflex_50k_eval';
            }
        }
        return 'live';
    }

    /** @param array<string, mixed> $account */
    public static function isSim(array $account): bool
    {
        $name = (string)($account['name'] ?? '');
        $type = (string)($account['account_type'] ?? '');
        return preg_match('/\bSim\w*\b/i', $name) === 1
            || preg_match('/\bSim\w*\b/i', $type) === 1;
    }

    /** Default starting balance for a plan, or 0 when none is defined. */
    public static function planDefaultBalance(string $planKey): float
    {
        $plan = self::plan($planKey);
        return (float)($plan['default_balance'] ?? 0.0);
    }

    /**
     * Normalize effective-dated contract/instrument steps.
     *
     * @param array<int|string, mixed> $raw
     * @param array<int, array<string, mixed>> $instrumentsById
     * @return array<int, array{from: string, contracts: int, instrument_id: int}>
     */
    public static function normalizeSteps(array $raw, string $defaultFrom, int $defaultInstrumentId, array $instrumentsById): array
    {
        $byDate = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $from = trim((string)($row['from'] ?? ''));
            if (!self::validDate($from)) {
                continue;
            }
            $contracts = max(0, min(10000, (int)($row['contracts'] ?? 1)));
            $instrumentId = (int)($row['instrument_id'] ?? $defaultInstrumentId);
            if (!isset($instrumentsById[$instrumentId])) {
                $instrumentId = $defaultInstrumentId;
            }
            if (!isset($instrumentsById[$instrumentId])) {
                continue;
            }
            $byDate[$from] = [
                'from' => $from,
                'contracts' => $contracts,
                'instrument_id' => $instrumentId,
            ];
        }
        if (!$byDate) {
            $fallbackInstrument = $defaultInstrumentId;
            if (!isset($instrumentsById[$fallbackInstrument]) && $instrumentsById) {
                $fallbackInstrument = (int)array_key_first($instrumentsById);
            }
            $byDate[$defaultFrom] = [
                'from' => $defaultFrom,
                'contracts' => 1,
                'instrument_id' => $fallbackInstrument,
            ];
        }
        ksort($byDate);
        return array_values($byDate);
    }

    /** True for strict YYYY-MM-DD real calendar date. */
    public static function validDate(string $ymd): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m) !== 1) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    /**
     * CME trading weekdays (Mon-Fri minus US market holidays) in [from, to].
     *
     * @return array<int, string>
     */
    public static function tradingDays(string $from, string $to): array
    {
        if (!self::validDate($from) || !self::validDate($to) || strcmp($from, $to) > 0) {
            return [];
        }
        $holidays = [];
        $y1 = (int)substr($from, 0, 4);
        $y2 = (int)substr($to, 0, 4);
        for ($y = $y1 - 1; $y <= $y2 + 1; $y++) {
            foreach (self::holidaysForYear($y) as $h) {
                $holidays[$h] = true;
            }
        }
        $out = [];
        $d = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
        $end = new \DateTimeImmutable($to, new \DateTimeZone('UTC'));
        while ($d <= $end) {
            $ymd = $d->format('Y-m-d');
            $dow = (int)$d->format('N');
            if ($dow <= 5 && !isset($holidays[$ymd])) {
                $out[] = $ymd;
            }
            $d = $d->modify('+1 day');
        }
        return $out;
    }

    /** @return array<int, string> */
    private static function holidaysForYear(int $year): array
    {
        $dates = [];
        $addObserved = static function (string $ymd) use (&$dates): void {
            $d = new \DateTimeImmutable($ymd, new \DateTimeZone('UTC'));
            $dow = (int)$d->format('N');
            if ($dow === 6) {
                $d = $d->modify('-1 day');
            } elseif ($dow === 7) {
                $d = $d->modify('+1 day');
            }
            $dates[] = $d->format('Y-m-d');
        };

        $addObserved(sprintf('%04d-01-01', $year));
        $dates[] = self::nthWeekday($year, 1, 1, 3); // MLK: 3rd Monday Jan
        $dates[] = self::nthWeekday($year, 2, 1, 3); // Presidents: 3rd Monday Feb
        $easter = self::easterSunday($year);
        $dates[] = (new \DateTimeImmutable($easter, new \DateTimeZone('UTC')))->modify('-2 days')->format('Y-m-d');
        $dates[] = self::lastWeekday($year, 5, 1);   // Memorial: last Monday May
        $addObserved(sprintf('%04d-06-19', $year));
        $addObserved(sprintf('%04d-07-04', $year));
        $dates[] = self::nthWeekday($year, 9, 1, 1); // Labor: 1st Monday Sep
        $dates[] = self::nthWeekday($year, 11, 4, 4); // Thanksgiving: 4th Thursday Nov
        $addObserved(sprintf('%04d-12-25', $year));
        return array_values(array_unique($dates));
    }

    private static function nthWeekday(int $year, int $month, int $weekday, int $nth): string
    {
        $first = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new \DateTimeZone('UTC'));
        $offset = ($weekday - (int)$first->format('N') + 7) % 7;
        $day = 1 + $offset + ($nth - 1) * 7;
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private static function lastWeekday(int $year, int $month, int $weekday): string
    {
        $last = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new \DateTimeZone('UTC'));
        $last = $last->modify('+1 month')->modify('-1 day');
        $offset = ((int)$last->format('N') - $weekday + 7) % 7;
        return $last->modify('-' . $offset . ' days')->format('Y-m-d');
    }

    private static function easterSunday(int $year): string
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * Run the projection.
     *
     * Expected input:
     *   start, as_of, end (Y-m-d), accounts (list), instruments (id => ['id','symbol','point_value'])
     *
     * Account input:
     *   key, name, provider, plan, is_planned, start_date, anchor_balance (real),
     *   start_balance (planned), steps, actual_daily (date => ['net']),
     *   actual_transfers (date => delta), history (list of ['date','points','fee1'])
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function run(array $input): array
    {
        $start = self::validDate((string)($input['start'] ?? '')) ? (string)$input['start'] : self::TIMELINE_START;
        $asOf = self::validDate((string)($input['as_of'] ?? '')) ? (string)$input['as_of'] : $start;
        $end = self::validDate((string)($input['end'] ?? '')) ? (string)$input['end'] : self::DEFAULT_END;
        if (strcmp($end, $start) < 0) {
            $end = $start;
        }

        $instruments = [];
        foreach ((array)($input['instruments'] ?? []) as $id => $inst) {
            if (!is_array($inst)) {
                continue;
            }
            $iid = (int)($inst['id'] ?? $id);
            $instruments[$iid] = [
                'id' => $iid,
                'symbol' => (string)($inst['symbol'] ?? ('#' . $iid)),
                'point_value' => (float)($inst['point_value'] ?? 1.0),
            ];
        }

        $accounts = [];
        foreach ((array)($input['accounts'] ?? []) as $acc) {
            if (is_array($acc)) {
                $accounts[] = $acc;
            }
        }

        $tradingSet = array_fill_keys(self::tradingDays($start, $end), true);
        $months = self::months($start, $end);
        $sampleHistory = null;
        if (array_key_exists('sample_history', $input) && is_array($input['sample_history'])) {
            $sampleHistory = [];
            foreach ($input['sample_history'] as $entry) {
                if (is_array($entry) && self::validDate((string)($entry['date'] ?? ''))) {
                    $sampleHistory[] = [
                        'date' => (string)$entry['date'],
                        'points' => (float)($entry['points'] ?? 0.0),
                        'fee1' => (float)($entry['fee1'] ?? 0.0),
                    ];
                }
            }
        }
        $pooled = $sampleHistory !== null ? $sampleHistory : self::buildPooledHistory($accounts);

        $ctx = [
            'start' => $start,
            'as_of' => $asOf,
            'end' => $end,
            'trading' => $tradingSet,
            'instruments' => $instruments,
            'pooled' => $pooled,
            'sample_history' => $sampleHistory,
            'months' => $months,
        ];

        $accountResults = [];
        $allEvents = [];
        foreach ($accounts as $acc) {
            $r = self::projectAccount($acc, $ctx);
            $accountResults[] = $r['summary'];
            foreach ($r['events'] as $ev) {
                $allEvents[] = $ev;
            }
        }
        $winStats = self::winDayStats($accounts, $instruments, $sampleHistory);
        foreach ($accountResults as &$ar) {
            $initialKey = (string)($ar['initial_plan'] ?? $ar['plan']);
            $winOdds = null;
            if (in_array($initialKey, ['lucidflex_50k_eval', 'lucidflex_50k_funded'], true)) {
                $contracts = (int)($ar['current_contracts'] ?? 0);
                $key = (string)$ar['key'];
                $obs = null;
                $source = !empty($winStats['sample_based']) ? 'sample' : 'own';
                if (empty($ar['is_planned']) && isset($winStats['obs_by_key'][$key])) {
                    $obs = $winStats['obs_by_key'][$key];
                }
                if ($obs === null) {
                    $obs = $winStats['obs_pooled'] ?? [];
                    $source = !empty($winStats['sample_based']) ? 'sample' : 'pooled';
                }
                if ($contracts <= 0) {
                    $winOdds = ['rate' => null, 'hits' => 0, 'sample_days' => count($obs), 'contracts' => 0, 'source' => $source, 'reason' => 'No contracts selected'];
                } elseif (!$obs) {
                    $winOdds = ['rate' => null, 'hits' => 0, 'sample_days' => 0, 'contracts' => $contracts, 'source' => $source, 'reason' => 'No sample days yet'];
                } else {
                    $n = count($obs);
                    $threshold = 150.0 / $contracts;
                    $hits = 0;
                    foreach ($obs as $net) {
                        if ((float)$net + 1e-9 >= $threshold) {
                            $hits++;
                        }
                    }
                    $winOdds = [
                        'rate' => round($hits / $n * 100, 1),
                        'hits' => $hits,
                        'sample_days' => $n,
                        'contracts' => $contracts,
                        'source' => $source,
                        'reason' => '',
                    ];
                }
            }
            $ar['win_day_odds'] = $winOdds;
        }
        unset($ar);
        usort($allEvents, static function (array $a, array $b): int {
            $cmp = strcmp((string)$a['date'], (string)$b['date']);
            return $cmp !== 0 ? $cmp : strcmp((string)$a['account_key'], (string)$b['account_key']);
        });

        $monthly = [];
        foreach ($months as $ym) {
            $monthly[$ym] = [
                'ym' => $ym,
                'label' => self::monthLabel($ym),
                'actual' => strcmp(self::monthEnd($ym, $end), $asOf) <= 0,
                'live' => 0.0,
                'prop' => 0.0,
                'total' => 0.0,
                'payout_capacity' => 0.0,
                'payouts_gross' => 0.0,
                'payouts_net' => 0.0,
                'payouts_count' => 0,
            ];
        }
        foreach ($accountResults as $ar) {
            $kind = (string)self::plan((string)($ar['initial_plan'] ?? $ar['plan']))['kind'];
            foreach ((array)$ar['month_end'] as $ym => $bal) {
                if (!isset($monthly[$ym]) || $bal === null) {
                    continue;
                }
                if ($kind === 'live') {
                    $monthly[$ym]['live'] = round((float)$monthly[$ym]['live'] + (float)$bal, 2);
                } else {
                    $monthly[$ym]['prop'] = round((float)$monthly[$ym]['prop'] + (float)$bal, 2);
                }
            }
            foreach ((array)($ar['month_end_capacity'] ?? []) as $ym => $cap) {
                if (!isset($monthly[$ym]) || $cap === null) {
                    continue;
                }
                $monthly[$ym]['payout_capacity'] = round((float)$monthly[$ym]['payout_capacity'] + (float)$cap, 2);
            }
        }
        foreach ($allEvents as $ev) {
            if (($ev['type'] ?? '') !== 'payout') {
                continue;
            }
            $ym = substr((string)$ev['date'], 0, 7);
            if (!isset($monthly[$ym])) {
                continue;
            }
            $monthly[$ym]['payouts_gross'] = round((float)$monthly[$ym]['payouts_gross'] + (float)$ev['gross'], 2);
            $monthly[$ym]['payouts_net'] = round((float)$monthly[$ym]['payouts_net'] + (float)$ev['net'], 2);
            $monthly[$ym]['payouts_count']++;
        }
        foreach ($monthly as &$m) {
            $m['total'] = round((float)$m['live'] + (float)$m['prop'], 2);
        }
        unset($m);

        $summary = [
            'current_live' => 0.0,
            'current_prop' => 0.0,
            'current_total' => 0.0,
            'projected_payouts_gross' => 0.0,
            'projected_payouts_net' => 0.0,
            'payout_count' => 0,
            'projected_end_total' => 0.0,
            'projected_end_live' => 0.0,
            'projected_end_prop' => 0.0,
            'eval_passed_count' => 0,
            'eval_account_count' => 0,
        ];
        foreach ($accountResults as $ar) {
            $initialKey = (string)($ar['initial_plan'] ?? $ar['plan']);
            $kind = (string)self::plan($initialKey)['kind'];
            if (!$ar['is_planned'] && $ar['current_balance'] !== null) {
                if ($kind === 'live') {
                    $summary['current_live'] = round((float)$summary['current_live'] + (float)$ar['current_balance'], 2);
                } else {
                    $summary['current_prop'] = round((float)$summary['current_prop'] + (float)$ar['current_balance'], 2);
                }
            }
            if ($ar['end_balance'] !== null) {
                if ($kind === 'live') {
                    $summary['projected_end_live'] = round((float)$summary['projected_end_live'] + (float)$ar['end_balance'], 2);
                } else {
                    $summary['projected_end_prop'] = round((float)$summary['projected_end_prop'] + (float)$ar['end_balance'], 2);
                }
            }
            $summary['projected_payouts_gross'] = round((float)$summary['projected_payouts_gross'] + (float)$ar['payouts_gross'], 2);
            $summary['projected_payouts_net'] = round((float)$summary['projected_payouts_net'] + (float)$ar['payouts_net'], 2);
            $summary['payout_count'] += (int)$ar['payout_count'];
            if ($ar['pass_date'] !== null) {
                $summary['eval_passed_count']++;
            }
            if ($kind === 'eval') {
                $summary['eval_account_count']++;
            }
        }
        $summary['current_total'] = round((float)$summary['current_live'] + (float)$summary['current_prop'], 2);
        $summary['projected_end_total'] = round((float)$summary['projected_end_live'] + (float)$summary['projected_end_prop'], 2);
        $summary['start'] = $start;
        $summary['as_of'] = $asOf;
        $summary['end'] = $end;

        return [
            'accounts' => $accountResults,
            'monthly' => array_values($monthly),
            'win_day_stats' => $winStats,
            'payouts' => array_values(array_filter($allEvents, static fn (array $e): bool => ($e['type'] ?? '') === 'payout')),
            'events' => $allEvents,
            'summary' => $summary,
            'pooled_days' => count($pooled),
        ];
    }

    /**
     * Build a representative daily per-contract points/fee series by averaging
     * active accounts that traded on each ET date (copy accounts not summed).
     *
     * @param array<int, array<string, mixed>> $accounts
     * @return array<int, array{date: string, points: float, fee1: float}>
     */
    private static function buildPooledHistory(array $accounts): array
    {
        $bucket = [];
        foreach ($accounts as $acc) {
            if (!empty($acc['is_planned'])) {
                continue;
            }
            $history = is_array($acc['history'] ?? null) ? $acc['history'] : [];
            foreach ($history as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $date = (string)($entry['date'] ?? '');
                if (!self::validDate($date)) {
                    continue;
                }
                if (!isset($bucket[$date])) {
                    $bucket[$date] = ['points' => 0.0, 'fee1' => 0.0, 'n' => 0];
                }
                $bucket[$date]['points'] += (float)($entry['points'] ?? 0.0);
                $bucket[$date]['fee1'] += (float)($entry['fee1'] ?? 0.0);
                $bucket[$date]['n']++;
            }
        }
        ksort($bucket);
        $out = [];
        foreach ($bucket as $date => $b) {
            $n = max(1, (int)$b['n']);
            $out[] = [
                'date' => (string)$date,
                'points' => $b['points'] / $n,
                'fee1' => $b['fee1'] / $n,
            ];
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $acc
     * @param array<string, mixed> $ctx
     * @return array{summary: array<string, mixed>, events: array<int, array<string, mixed>>}
     */
    private static function projectAccount(array $acc, array $ctx): array
    {
        $start = (string)$ctx['start'];
        $asOf = (string)$ctx['as_of'];
        $end = (string)$ctx['end'];
        $instruments = (array)$ctx['instruments'];
        $trading = (array)$ctx['trading'];
        $pooled = (array)$ctx['pooled'];

        $key = (string)($acc['key'] ?? '');
        $isPlanned = !empty($acc['is_planned']);
        $initialPlanKey = (string)($acc['plan'] ?? 'live');
        $initialPlan = self::plan($initialPlanKey);
        if (!isset(self::plans()[$initialPlanKey])) {
            $initialPlanKey = 'live';
            $initialPlan = self::plan($initialPlanKey);
        }
        $planKey = $initialPlanKey;
        $plan = $initialPlan;
        $name = trim((string)($acc['name'] ?? 'Account'));
        if ($name === '') {
            $name = 'Account';
        }
        $provider = trim((string)($acc['provider'] ?? ''));
        $fundedName = str_contains($name, 'LFE') ? str_replace('LFE', 'LFF', $name) : $name;
        $startDate = self::validDate((string)($acc['start_date'] ?? '')) ? (string)$acc['start_date'] : $start;
        if (strcmp($startDate, $start) < 0) {
            $startDate = $start;
        }

        $defaultInstrument = (int)($acc['default_instrument_id'] ?? 0);
        if (!isset($instruments[$defaultInstrument]) && $instruments) {
            $defaultInstrument = (int)array_key_first($instruments);
        }
        $steps = self::normalizeSteps(
            is_array($acc['steps'] ?? null) ? $acc['steps'] : [],
            $startDate,
            $defaultInstrument,
            $instruments
        );

        $sampleHistory = array_key_exists('sample_history', $ctx) && is_array($ctx['sample_history'])
            ? $ctx['sample_history']
            : null;
        if ($sampleHistory !== null) {
            $series = $sampleHistory;
            $seriesSource = $series ? 'sample' : 'none';
        } else {
            $ownHistory = is_array($acc['history'] ?? null) ? $acc['history'] : [];
            $series = $ownHistory ?: $pooled;
            $seriesSource = $ownHistory ? 'own' : ($pooled ? 'pooled' : 'none');
        }

        $dailyBalances = [];
        $events = [];
        $warnings = [];
        $passDate = null;
        $monthsCtx = (array)$ctx['months'];
        $monthEndByDate = [];
        foreach ($monthsCtx as $ym) {
            $monthEndByDate[self::monthEnd((string)$ym, $end)] = (string)$ym;
        }
        $monthEndStates = [];

        // ---- actual portion (real accounts only) -------------------------
        $anchor = $isPlanned
            ? (float)($acc['start_balance'] ?? self::planDefaultBalance($planKey))
            : (float)($acc['anchor_balance'] ?? 0.0);
        $actualDaily = is_array($acc['actual_daily'] ?? null) ? $acc['actual_daily'] : [];
        $actualTransfers = is_array($acc['actual_transfers'] ?? null) ? $acc['actual_transfers'] : [];

        $phase = 'live';
        if ($plan['kind'] === 'eval') {
            $phase = 'eval';
        } elseif ($plan['kind'] === 'funded') {
            $phase = 'funded';
        }
        $phaseAtAsOf = $phase;
        $evalStart = (float)($plan['eval_start'] ?? $anchor);
        $evalTarget = $plan['eval_target'] !== null ? (float)$plan['eval_target'] : null;
        $consistency = $plan['eval_consistency'] !== null ? (float)$plan['eval_consistency'] : null;
        $dll = $plan['dll'] !== null ? abs((float)$plan['dll']) : null;
        $winningDays = 0;
        $payoutCount = 0;
        $payoutGross = 0.0;
        $payoutNet = 0.0;
        $cycleStartBalance = $plan['kind'] === 'funded' ? $anchor : 0.0;

        $balance = $anchor;
        $dailyNetByDate = [];
        $actualStart = $startDate;
        $highWaterAtAsOf = $anchor;

        if (!$isPlanned) {
            $sumNet = 0.0;
            $sumTransfers = 0.0;
            foreach ($actualDaily as $date => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $d = (string)$date;
                if (strcmp($d, $startDate) >= 0 && strcmp($d, $asOf) <= 0) {
                    $sumNet += (float)($row['net'] ?? 0.0);
                }
            }
            foreach ($actualTransfers as $date => $delta) {
                $d = (string)$date;
                if (strcmp($d, $startDate) >= 0 && strcmp($d, $asOf) <= 0) {
                    $sumTransfers += (float)$delta;
                }
            }
            $bal = $anchor - $sumNet - $sumTransfers;
            $realHighWater = $bal;
            $d = new \DateTimeImmutable($startDate, new \DateTimeZone('UTC'));
            $asOfDate = new \DateTimeImmutable($asOf, new \DateTimeZone('UTC'));
            while ($d <= $asOfDate) {
                $ds = $d->format('Y-m-d');
                $tradeNet = isset($actualDaily[$ds]) && is_array($actualDaily[$ds])
                    ? (float)($actualDaily[$ds]['net'] ?? 0.0)
                    : 0.0;
                $flow = (float)($actualTransfers[$ds] ?? 0.0);
                $bal = round($bal + $tradeNet + $flow, 2);
                $dailyBalances[$ds] = $bal;
                if ($bal > $realHighWater) {
                    $realHighWater = $bal;
                }
                if (isset($monthEndByDate[$ds])) {
                    $monthEndStates[$monthEndByDate[$ds]] = [
                        'balance' => $bal,
                        'phase' => $phase,
                        'plan' => $planKey,
                        'winning_days' => $winningDays,
                        'payout_count' => $payoutCount,
                        'cycle_start' => $cycleStartBalance,
                    ];
                }
                if (abs($tradeNet) > 0.00001) {
                    $dailyNetByDate[$ds] = $tradeNet;
                }
                $d = $d->modify('+1 day');
            }
            // Anchor is authoritative at as-of date (covers rounding / optional override).
            $dailyBalances[$asOf] = $anchor;
            $balance = $anchor;
            $phaseAtAsOf = $phase;
            $highWaterAtAsOf = max($realHighWater, $anchor);
        } else {
            $balance = $anchor;
            $phaseAtAsOf = $phase;
        }

        // Largest positive actual day during evaluation (for consistency rule).
        $largestDayProfit = 0.0;
        $evalProfit = $phase === 'eval' ? round($anchor - $evalStart, 2) : 0.0;
        if (!$isPlanned && $phase === 'eval') {
            foreach ($dailyNetByDate as $date => $net) {
                if (strcmp($date, $startDate) >= 0 && strcmp($date, $asOf) <= 0) {
                    $largestDayProfit = max($largestDayProfit, (float)$net);
                }
            }
        }

        // ---- forecast portion -------------------------------------------
        $seriesCursor = 0;
        $forecastFrom = $isPlanned ? $startDate : self::nextDate($asOf);
        if (!$isPlanned && strcmp($end, $asOf) < 0) {
            $forecastFrom = $end;
        }
        $d = new \DateTimeImmutable($forecastFrom, new \DateTimeZone('UTC'));
        $endDate = new \DateTimeImmutable($end, new \DateTimeZone('UTC'));
        if ($isPlanned && strcmp($startDate, $end) > 0) {
            $d = $endDate->modify('+1 day');
        }
        while ($d <= $endDate) {
            $ds = $d->format('Y-m-d');
            if ($isPlanned && strcmp($ds, $startDate) < 0) {
                $d = $d->modify('+1 day');
                continue;
            }
            $isTrading = isset($trading[$ds]);
            if ($isTrading && $phase !== 'moved_live' && $series && $steps) {
                $step = self::stepFor($steps, $ds);
                $contracts = $step !== null ? (int)$step['contracts'] : 0;
                if ($contracts > 0) {
                    $instId = $step['instrument_id'] ?? $defaultInstrument;
                    $pointValue = (float)($instruments[$instId]['point_value'] ?? 1.0);
                    $entry = $series[$seriesCursor % count($series)];
                    $seriesCursor++;
                    $gross = (float)$entry['points'] * $pointValue * $contracts;
                    $fee = (float)$entry['fee1'] * $contracts;
                    $net = round($gross - $fee, 2);
                    if ($dll !== null && $net < -$dll) {
                        $net = round(-$dll, 2);
                    }
                    $balance = round($balance + $net, 2);

                    if ($phase === 'eval' && $evalTarget !== null) {
                        $evalProfit = round($balance - $evalStart, 2);
                        if ($net > 0) {
                            $largestDayProfit = max($largestDayProfit, $net);
                        }
                        $consistencyOk = $consistency === null
                            || $evalProfit <= 0
                            || $largestDayProfit <= ($evalProfit * $consistency) + 0.00001;
                        if ($evalProfit >= $evalTarget && $consistencyOk) {
                            $fundedKey = (string)($plan['funded_plan'] ?? '');
                            $fundedPlan = self::plan($fundedKey);
                            $passDate = $ds;
                            $events[] = [
                                'date' => $ds,
                                'account_key' => $key,
                                'account_name' => $fundedName,
                                'type' => 'pass_eval',
                                'gross' => 0.0,
                                'net' => 0.0,
                                'balance_after' => (float)($fundedPlan['funded_start'] ?? 0.0),
                                'note' => 'Passed evaluation → ' . (string)$fundedPlan['label'],
                            ];
                            $phase = 'funded';
                            $planKey = $fundedKey !== '' && isset(self::plans()[$fundedKey]) ? $fundedKey : $planKey;
                            $plan = self::plan($planKey);
                            $balance = (float)($plan['funded_start'] ?? 0.0);
                            $winningDays = 0;
                            $payoutCount = 0;
                            $payoutGross = 0.0;
                            $payoutNet = 0.0;
                            $cycleStartBalance = $balance;
                            $dll = $plan['dll'] !== null ? abs((float)$plan['dll']) : null;
                            $evalTarget = null;
                        }
                    } elseif ($phase === 'funded') {
                        $mode = (string)($plan['payout_mode'] ?? '');
                        if ($mode === 'flex') {
                            $minDay = (float)($plan['min_daily_profit'] ?? 0.0);
                            if ($net >= $minDay && $minDay > 0) {
                                $winningDays++;
                            }
                            $threshold = (float)($plan['payout_threshold'] ?? 0.0);
                            $maxPayouts = $plan['max_payouts'] !== null ? (int)$plan['max_payouts'] : null;
                            $minDays = (int)($plan['min_winning_days'] ?? 0);
                            $amount = (float)($plan['payout_amount'] ?? 0.0);
                            $capOk = $maxPayouts === null || $payoutCount < $maxPayouts;
                            if ($balance >= $threshold && $winningDays >= $minDays && $capOk && $amount > 0) {
                                $payoutCount++;
                                $balance = round($balance - $amount, 2);
                                $payoutGross = round($payoutGross + $amount, 2);
                                $grossNet = round($amount * (float)($plan['payout_split'] ?? 1.0), 2);
                                $payoutNet = round($payoutNet + $grossNet, 2);
                                $winningDays = 0;
                                $cycleStartBalance = $balance;
                                $events[] = [
                                    'date' => $ds,
                                    'account_key' => $key,
                                    'account_name' => $fundedName,
                                    'type' => 'payout',
                                    'gross' => $amount,
                                    'net' => $grossNet,
                                    'balance_after' => $balance,
                                    'note' => 'Payout #' . $payoutCount,
                                ];
                            }
                        } elseif ($mode === 'daily_buffer') {
                            $buffer = (float)($plan['buffer'] ?? 0.0);
                            $minPayout = (float)($plan['min_payout'] ?? 0.0);
                            $available = round($balance - $buffer, 2);
                            if ($available >= $minPayout && $available > 0) {
                                $payoutCount++;
                                $balance = $buffer;
                                $payoutGross = round($payoutGross + $available, 2);
                                $grossNet = round($available * (float)($plan['payout_split'] ?? 1.0), 2);
                                $payoutNet = round($payoutNet + $grossNet, 2);
                                $cycleStartBalance = $balance;
                                $events[] = [
                                    'date' => $ds,
                                    'account_key' => $key,
                                    'account_name' => $fundedName,
                                    'type' => 'payout',
                                    'gross' => $available,
                                    'net' => $grossNet,
                                    'balance_after' => $balance,
                                    'note' => 'Daily payout #' . $payoutCount,
                                ];
                            }
                            $maxDayProfit = $plan['max_daily_profit_live'] !== null ? (float)$plan['max_daily_profit_live'] : null;
                            if ($maxDayProfit !== null && $net >= $maxDayProfit) {
                                $phase = 'moved_live';
                                $events[] = [
                                    'date' => $ds,
                                    'account_key' => $key,
                                    'account_name' => $fundedName,
                                    'type' => 'moved_live',
                                    'gross' => 0.0,
                                    'net' => 0.0,
                                    'balance_after' => $balance,
                                    'note' => 'Daily profit ≥ $' . number_format($maxDayProfit, 0) . ' — moved to Live',
                                ];
                            }
                        }
                    }
                }
            }
            $dailyBalances[$ds] = round($balance, 2);
            if (isset($monthEndByDate[$ds])) {
                $monthEndStates[$monthEndByDate[$ds]] = [
                    'balance' => round($balance, 2),
                    'phase' => $phase,
                    'plan' => $planKey,
                    'winning_days' => $winningDays,
                    'payout_count' => $payoutCount,
                    'cycle_start' => $cycleStartBalance,
                ];
            }
            $d = $d->modify('+1 day');
        }

        // Fill monthly month-end balances from the daily map.
        $months = $monthsCtx;
        $monthEnd = [];
        foreach ($months as $ym) {
            $me = self::monthEnd((string)$ym, $end);
            if (strcmp($me, $startDate) < 0) {
                $monthEnd[(string)$ym] = null;
                continue;
            }
            if (isset($dailyBalances[$me])) {
                $monthEnd[(string)$ym] = $dailyBalances[$me];
            } else {
                // Find latest balance on or before the month end.
                $found = null;
                foreach ($dailyBalances as $ds => $val) {
                    if (strcmp((string)$ds, $me) <= 0 && ($found === null || strcmp((string)$ds, (string)$found[0]) > 0)) {
                        $found = [(string)$ds, $val];
                    }
                }
                $monthEnd[(string)$ym] = $found !== null ? $found[1] : null;
            }
        }

        $endBalance = $dailyBalances[$end] ?? null;
        if ($endBalance === null) {
            $endKey = null;
            foreach ($dailyBalances as $ds => $val) {
                if (strcmp((string)$ds, $end) <= 0 && ($endKey === null || strcmp((string)$ds, $endKey) > 0)) {
                    $endKey = (string)$ds;
                    $endBalance = $val;
                }
            }
        }
        $finalPhase = $planKey === 'live' ? 'live' : ($phase === 'moved_live' ? 'moved_live' : ($phase === 'funded'
            ? (($plan['max_payouts'] !== null && $payoutCount >= (int)$plan['max_payouts']) ? 'capped' : 'funded')
            : $phase));

        $monthEndCapacity = [];
        foreach ($months as $ym) {
            $ym = (string)$ym;
            if (!isset($monthEndStates[$ym])) {
                $monthEndCapacity[$ym] = null;
                continue;
            }
            $st = $monthEndStates[$ym];
            $cap = self::capacityState(
                (string)$st['plan'],
                (string)$st['phase'],
                (float)$st['balance'],
                (int)$st['winning_days'],
                (int)$st['payout_count'],
                (float)$st['cycle_start']
            );
            $monthEndCapacity[$ym] = $cap['capacity'];
        }

        $activeByEnd = strcmp($startDate, $end) <= 0;
        $endCap = $activeByEnd
            ? self::capacityState($planKey, $phase, $balance, $winningDays, $payoutCount, $cycleStartBalance)
            : ['capacity' => null, 'reason' => 'Starts after projection end'];
        $lockedFloor = null;
        $cushion = null;
        if ($activeByEnd && $phase === 'funded' && isset($plan['locked_floor'])) {
            $lockedFloor = (float)$plan['locked_floor'];
            if ($endBalance !== null) {
                $cushion = round((float)$endBalance - $lockedFloor, 2);
            }
        }

        if ($seriesSource === 'none') {
            $warnings[] = 'No trades from 1 Dec 2026 onward in the sample — projection stays flat.';
        }

        $displayFundedName = ($passDate !== null || $plan['kind'] === 'funded') ? $fundedName : $name;

        $targetBalance = null;
        $remaining = null;
        if ($plan['kind'] === 'eval' && $evalTarget !== null) {
            // If the account already transitioned to funded, show its original target from the eval plan.
            $basePlan = self::plan((string)($acc['plan'] ?? $planKey));
            $evalStartBase = (float)($basePlan['eval_start'] ?? $evalStart);
            $targetBalance = round($evalStartBase + (float)($basePlan['eval_target'] ?? 0.0), 2);
            $remaining = round(max(0.0, $targetBalance - $anchor), 2);
        } elseif ($passDate !== null) {
            $basePlan = self::plan((string)($acc['plan'] ?? $planKey));
            if ($basePlan['kind'] === 'eval' && $basePlan['eval_target'] !== null) {
                $targetBalance = round((float)$basePlan['eval_start'] + (float)$basePlan['eval_target'], 2);
                $remaining = 0.0;
            }
        }

        $stepsDisplay = [];
        foreach ($steps as $step) {
            $sid = (int)$step['instrument_id'];
            $stepsDisplay[] = $step + [
                'symbol' => (string)($instruments[$sid]['symbol'] ?? ('#' . $sid)),
            ];
        }
        $contractsRefDate = ($isPlanned && strcmp($startDate, $asOf) > 0) ? $startDate : $asOf;
        $contractsStep = self::stepFor($steps, $contractsRefDate) ?? ($steps[0] ?? null);
        $currentContracts = $contractsStep !== null ? (int)$contractsStep['contracts'] : 0;

        $summary = [
            'key' => $key,
            'name' => $name,
            'funded_name' => $displayFundedName,
            'provider' => $provider,
            'is_planned' => $isPlanned,
            'initial_plan' => $initialPlanKey,
            'initial_plan_label' => (string)$initialPlan['label'],
            'plan' => $planKey,
            'plan_label' => (string)$plan['label'],
            'plan_kind' => (string)$plan['kind'],
            'start_date' => $startDate,
            'anchor_balance' => $isPlanned ? null : $anchor,
            'start_balance' => $isPlanned ? $anchor : null,
            'current_balance' => $isPlanned ? ($startDate <= $asOf ? ($dailyBalances[$asOf] ?? null) : null) : $anchor,
            'end_balance' => $endBalance,
            'month_end' => $monthEnd,
            'month_end_capacity' => $monthEndCapacity,
            'pass_date' => $passDate,
            'phase_at_asof' => $phaseAtAsOf,
            'final_phase' => $finalPhase,
            'payout_count' => $payoutCount,
            'payouts_gross' => round($payoutGross, 2),
            'payouts_net' => round($payoutNet, 2),
            'locked_floor' => $lockedFloor,
            'drawdown_cushion' => $cushion,
            'payout_capacity' => $endCap['capacity'],
            'payout_capacity_reason' => $endCap['reason'],
            'target_balance' => $targetBalance,
            'remaining_target' => $remaining,
            'series_source' => $seriesSource,
            'series_days' => count($series),
            'steps' => $stepsDisplay,
            'current_contracts' => $currentContracts,
            'risk_state' => [
                'balance' => $isPlanned ? $anchor : $anchor,
                'phase' => $phaseAtAsOf,
                'high_water' => $highWaterAtAsOf,
                'eval_largest_profit' => $largestDayProfit,
            ],
            'warnings' => $warnings,
            'eval_start' => $plan['eval_start'] !== null ? (float)$plan['eval_start'] : null,
            'eval_target' => $plan['eval_target'] !== null ? (float)$plan['eval_target'] : null,
            'payout_mode' => $plan['payout_mode'],
            'buffer' => $plan['buffer'] !== null ? (float)$plan['buffer'] : null,
            'payout_threshold' => $plan['payout_threshold'] !== null ? (float)$plan['payout_threshold'] : null,
            'payout_amount' => $plan['payout_amount'] !== null ? (float)$plan['payout_amount'] : null,
            'payout_split' => (float)($plan['payout_split'] ?? 1.0),
            'max_payouts' => $plan['max_payouts'] !== null ? (int)$plan['max_payouts'] : null,
        ];

        return ['summary' => $summary, 'events' => $events];
    }

    /**
     * Empirical daily $150 win-day hit rates for active 50K Flex accounts.
     * Historical daily results are normalized to one MNQ contract (MNQ = $2/pt)
     * and net of commissions.
     *
     * @param array<int, array<string, mixed>> $accounts
     * @param array<int, array<string, mixed>> $instruments
     * @param array<int, array<string, mixed>>|null $sampleHistory selected lead-history override
     * @return array<string, mixed>
     */
    private static function winDayStats(array $accounts, array $instruments, ?array $sampleHistory = null): array
    {
        $pointValue = 2.0;
        foreach ($instruments as $inst) {
            if (strcasecmp((string)($inst['symbol'] ?? ''), 'MNQ') === 0 && (float)($inst['point_value'] ?? 0.0) > 0.0) {
                $pointValue = (float)$inst['point_value'];
                break;
            }
        }
        if ($sampleHistory !== null) {
            $obsPooled = [];
            foreach ($sampleHistory as $h) {
                $obsPooled[] = (float)($h['points'] ?? 0.0) * $pointValue - (float)($h['fee1'] ?? 0.0);
            }
            $rows = [];
            $pooledRow = null;
            if ($obsPooled) {
                $pooledRow = self::buildWinDayRow('lead_sample', 'Lead history sample', $obsPooled, $pointValue, true);
                $rows[] = $pooledRow;
            }
            return [
                'rows' => $rows,
                'pooled' => $pooledRow,
                'obs_pooled' => $obsPooled,
                'obs_by_key' => [],
                'sample_based' => true,
                'point_value' => $pointValue,
            ];
        }
        $rows = [];
        $byKey = [];
        $obsByKey = [];
        $obsPooled = [];
        foreach ($accounts as $acc) {
            if (!empty($acc['is_planned'])) {
                continue;
            }
            $planKey = (string)($acc['plan'] ?? 'live');
            if (!in_array($planKey, ['lucidflex_50k_eval', 'lucidflex_50k_funded'], true)) {
                continue;
            }
            $key = (string)($acc['key'] ?? '');
            $history = is_array($acc['history'] ?? null) ? $acc['history'] : [];
            $obs = [];
            foreach ($history as $h) {
                if (!is_array($h)) {
                    continue;
                }
                $netDollars = (float)($h['points'] ?? 0.0) * $pointValue - (float)($h['fee1'] ?? 0.0);
                $obs[] = $netDollars;
                $obsPooled[] = $netDollars;
            }
            $obsByKey[$key] = $obs;
            $row = self::buildWinDayRow($key, (string)($acc['name'] ?? 'Account'), $obs, $pointValue, false);
            $rows[] = $row;
            $byKey[$key] = $row;
        }
        if (!$rows) {
            return [
                'rows' => [],
                'pooled' => null,
                'obs_pooled' => [],
                'obs_by_key' => [],
                'sample_based' => false,
                'point_value' => $pointValue,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => strcasecmp((string)$a['name'], (string)$b['name']));
        $pooled = self::buildWinDayRow('pooled', 'Pooled 50K', $obsPooled, $pointValue, true);
        array_unshift($rows, $pooled);
        return [
            'rows' => $rows,
            'pooled' => $pooled,
            'obs_pooled' => $obsPooled,
            'obs_by_key' => $obsByKey,
            'sample_based' => false,
            'point_value' => $pointValue,
        ];
    }

    /**
     * @param array<int, float> $netDollars
     * @return array<string, mixed>
     */
    private static function buildWinDayRow(string $key, string $name, array $netDollars, float $pointValue, bool $pooled): array
    {
        $n = count($netDollars);
        $sum = 0.0;
        foreach ($netDollars as $v) {
            $sum += (float)$v;
        }
        $meanDollars = $n > 0 ? $sum / $n : 0.0;
        $odds = [];
        for ($contracts = 1; $contracts <= 4; $contracts++) {
            $threshold = 150.0 / $contracts;
            $hits = 0;
            foreach ($netDollars as $net) {
                if ((float)$net + 1e-9 >= $threshold) {
                    $hits++;
                }
            }
            $odds[$contracts] = [
                'hits' => $hits,
                'rate' => $n > 0 ? round($hits / $n * 100, 1) : 0.0,
                'required_per_contract' => round($threshold, 2),
                'required_points' => $pointValue > 0.0 ? round($threshold / $pointValue, 2) : 0.0,
            ];
        }
        return [
            'key' => $key,
            'name' => $name,
            'is_pooled' => $pooled,
            'sample_days' => $n,
            'avg_net_points' => $pointValue > 0.0 ? round($meanDollars / $pointValue, 2) : 0.0,
            'avg_net_dollars' => round($meanDollars, 2),
            'odds' => $odds,
        ];
    }

    /**
     * Maximum requestable payout for an account state and why it is limited.
     *
     * @return array{capacity: float|null, reason: string}
     */
    private static function capacityState(
        string $planKey,
        string $phase,
        float $balance,
        int $winningDays,
        int $payoutCount,
        float $cycleStartBalance
    ): array {
        $plan = self::plan($planKey);
        $kind = (string)$plan['kind'];
        if ($kind === 'live' || $phase === 'live') {
            return ['capacity' => null, 'reason' => 'Live account'];
        }
        if ($phase === 'eval') {
            return ['capacity' => null, 'reason' => 'Evaluation not passed'];
        }
        if ($phase === 'moved_live') {
            return ['capacity' => null, 'reason' => 'Moved to Live'];
        }
        if ($phase !== 'funded') {
            return ['capacity' => null, 'reason' => 'Not funded'];
        }
        $maxPayouts = $plan['max_payouts'] !== null ? (int)$plan['max_payouts'] : null;
        if ($maxPayouts !== null && $payoutCount >= $maxPayouts) {
            return ['capacity' => 0.0, 'reason' => 'Maximum payouts reached'];
        }
        $mode = (string)($plan['payout_mode'] ?? '');
        $minPayout = (float)($plan['min_payout'] ?? 500.0);
        if ($mode === 'flex') {
            $base = (float)($plan['funded_start'] ?? 50000.0);
            $profit = round($balance - $base, 2);
            if ($profit <= 0.0) {
                return ['capacity' => 0.0, 'reason' => 'No profit above starting balance'];
            }
            $fraction = (float)($plan['max_payout_fraction'] ?? 0.5);
            $maxAmount = (float)($plan['payout_amount'] ?? 2000.0);
            $raw = round(min($maxAmount, $profit * $fraction), 2);
            if ($balance <= $cycleStartBalance + 0.00001) {
                return ['capacity' => 0.0, 'reason' => 'No positive cycle profit'];
            }
            if ($raw < $minPayout) {
                return ['capacity' => 0.0, 'reason' => 'Below $' . number_format($minPayout, 0) . ' minimum'];
            }
            $minDays = (int)($plan['min_winning_days'] ?? 0);
            if ($winningDays < $minDays) {
                return ['capacity' => 0.0, 'reason' => 'Winning days ' . $winningDays . '/' . $minDays];
            }
            return ['capacity' => $raw, 'reason' => 'Eligible'];
        }
        if ($mode === 'daily_buffer') {
            $buffer = (float)($plan['buffer'] ?? 0.0);
            $available = round($balance - $buffer, 2);
            if ($balance <= $cycleStartBalance + 0.00001) {
                return ['capacity' => 0.0, 'reason' => 'No positive cycle profit'];
            }
            if ($available <= 0.0) {
                return ['capacity' => 0.0, 'reason' => 'Below $' . number_format($buffer, 0) . ' buffer'];
            }
            if ($available < $minPayout) {
                return ['capacity' => 0.0, 'reason' => 'Below $' . number_format($minPayout, 0) . ' minimum'];
            }
            return ['capacity' => $available, 'reason' => 'Eligible'];
        }
        return ['capacity' => 0.0, 'reason' => 'Payouts not applicable'];
    }

    /** @param array<int, array{from: string, contracts: int, instrument_id: int}> $steps */
    private static function stepFor(array $steps, string $date): ?array
    {
        $chosen = null;
        foreach ($steps as $step) {
            if (strcmp($step['from'], $date) <= 0) {
                $chosen = $step;
            }
        }
        return $chosen;
    }

    /** @return array<int, string> list of YYYY-MM months in [start, end] */
    private static function months(string $start, string $end): array
    {
        $out = [];
        $d = new \DateTimeImmutable(substr($start, 0, 7) . '-01', new \DateTimeZone('UTC'));
        $last = new \DateTimeImmutable(substr($end, 0, 7) . '-01', new \DateTimeZone('UTC'));
        while ($d <= $last) {
            $out[] = $d->format('Y-m');
            $d = $d->modify('+1 month');
        }
        return $out;
    }

    private static function monthEnd(string $ym, string $end): string
    {
        $d = new \DateTimeImmutable($ym . '-01', new \DateTimeZone('UTC'));
        $last = $d->modify('+1 month')->modify('-1 day')->format('Y-m-d');
        return strcmp($last, $end) > 0 ? $end : $last;
    }

    private static function monthLabel(string $ym): string
    {
        $d = new \DateTimeImmutable($ym . '-01', new \DateTimeZone('UTC'));
        return $d->format('M Y');
    }

    private static function nextDate(string $ymd): string
    {
        return (new \DateTimeImmutable($ymd, new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
    }
}
