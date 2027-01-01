<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Bootstrap contract-size advisor for 50K Flex and LDI 25K accounts.
 *
 * Samples daily net P&L per 1 MNQ contract (from the pooled active 50K
 * account-day history since 1 Dec 2026) with replacement to estimate, for
 * each contract size, the probability of breaching the MLL before the goal
 * and the median trading days to the goal.
 */
class ProjectionAdvisor
{
    public const DEFAULT_RISK_LIMIT = 10.0;
    public const RISK_OPTIONS = [5, 10, 15, 20, 25, 30];

    private const TRIALS = 2000;
    private const LADDER_TRIALS = 250;
    private const LADDER_LEVELS = 5;
    private const MAX_DAYS = 1000;

    /** @return array<int, float> */
    public static function riskOptions(): array
    {
        return array_map(static fn (int $v): float => (float)$v, self::RISK_OPTIONS);
    }

    /**
     * @param array<int, array<string, mixed>> $accountSummaries
     * @param array<string, mixed> $winDayStats
     * @return array<string, mixed>
     */
    public static function advise(
        array $accountSummaries,
        array $winDayStats,
        float $riskLimit,
        string $asOf
    ): array {
        $pool = [];
        foreach ((array)($winDayStats['obs_pooled'] ?? []) as $v) {
            if (is_numeric($v)) {
                $pool[] = (float)$v;
            }
        }
        $out = [
            'risk_limit' => $riskLimit,
            'trials' => self::TRIALS,
            'ladder_trials' => self::LADDER_TRIALS,
            'max_days' => self::MAX_DAYS,
            'sample_days' => count($pool),
            'rows' => [],
        ];
        if (!$pool) {
            return $out;
        }

        foreach ($accountSummaries as $ar) {
            $planKey = (string)($ar['initial_plan'] ?? $ar['plan'] ?? '');
            $family = self::familyForPlan($planKey);
            if ($family === null) {
                continue;
            }
            $riskState = $ar['risk_state'] ?? null;
            if (!is_array($riskState)) {
                continue;
            }
            $cfg = self::configForPlan($planKey, $family);
            $state = [
                'balance' => (float)($riskState['balance'] ?? 0.0),
                'phase' => (string)($riskState['phase'] ?? 'eval'),
                'high_water' => (float)($riskState['high_water'] ?? $riskState['balance'] ?? 0.0),
                'eval_largest' => (float)($riskState['eval_largest_profit'] ?? 0.0),
            ];
            $options = [];
            $seedBase = (string)($ar['key'] ?? '') . '|' . $planKey . '|' . $asOf . '|' . count($pool);
            for ($contracts = 1; $contracts <= $cfg['max_contracts']; $contracts++) {
                $sim = self::simulate($cfg, $state, $contracts, $pool, self::TRIALS, self::MAX_DAYS, $seedBase . '|' . $contracts);
                $sim['contracts'] = $contracts;
                $options[$contracts] = $sim;
            }
            $choice = self::chooseOption($options, $riskLimit);
            $recommended = $choice['contracts'];
            $currentBalance = $state['balance'];
            $goalBalance = $cfg['family'] === 'flex'
                ? ($state['phase'] === 'eval' ? $cfg['eval_start'] + $cfg['eval_target'] : (float)$cfg['payout_threshold'])
                : ($state['phase'] === 'eval' ? $cfg['eval_start'] + $cfg['eval_target'] : $cfg['buffer'] + $cfg['min_payout']);
            if ($goalBalance <= $currentBalance) {
                $goalBalance = $currentBalance + 1000.0;
            }
            $ladder = self::buildLadder(
                $cfg,
                $state,
                $currentBalance,
                $goalBalance,
                $pool,
                $riskLimit,
                $seedBase . '|ladder',
                (bool)$ar['is_planned'],
                (string)($ar['start_date'] ?? '')
            );
            $recOpt = $options[$recommended] ?? null;
            $passDays = is_array($recOpt) ? ($recOpt['median_pass_days'] ?? null) : null;
            $passDate = null;
            if ($passDays !== null && $state['phase'] === 'eval') {
                $passDate = self::dateAfterTradingDays(
                    $asOf,
                    (int)$passDays,
                    !empty($ar['is_planned']),
                    (string)($ar['start_date'] ?? '')
                );
            }
            $out['rows'][] = [
                'key' => (string)($ar['key'] ?? ''),
                'name' => (string)($ar['name'] ?? 'Account'),
                'is_planned' => !empty($ar['is_planned']),
                'plan_family' => $family,
                'plan_label' => (string)($ar['initial_plan_label'] ?? $ar['plan_label'] ?? ''),
                'phase' => $state['phase'],
                'goal_label' => self::goalLabel($cfg, $state['phase']),
                'balance' => round($currentBalance, 2),
                'floor' => round(self::floorFor($state['high_water'], $family), 2),
                'cushion' => round(max(0.0, $currentBalance - self::floorFor($state['high_water'], $family)), 2),
                'options' => $options,
                'recommended_contracts' => $recommended,
                'recommended_fallback' => $choice['fallback'],
                'pass_median_days' => $passDays !== null ? (int)$passDays : null,
                'pass_date' => $passDate,
                'ladder' => $ladder,
            ];
        }
        return $out;
    }

    private static function familyForPlan(string $planKey): ?string
    {
        if (in_array($planKey, ['lucidflex_50k_eval', 'lucidflex_50k_funded'], true)) {
            return 'flex';
        }
        if (in_array($planKey, ['luciddaily_25k_eval', 'luciddaily_25k_funded'], true)) {
            return 'daily';
        }
        return null;
    }

    /** @return array<string, mixed> */
    private static function configForPlan(string $planKey, string $family): array
    {
        $plan = ProjectionEngine::plan($planKey);
        if ($family === 'flex') {
            $fundedKey = $plan['kind'] === 'eval'
                ? (string)($plan['funded_plan'] ?? 'lucidflex_50k_funded')
                : $planKey;
            $funded = ProjectionEngine::plan($fundedKey);
            return [
                'family' => 'flex',
                'eval_start' => (float)($plan['eval_start'] ?? 50000.0),
                'eval_target' => (float)($plan['eval_target'] ?? 3000.0),
                'eval_consistency' => null,
                'funded_start' => (float)($funded['funded_start'] ?? 50000.0),
                'dll' => null,
                'max_contracts' => 4,
                'payout_threshold' => (float)($funded['payout_threshold'] ?? 54000.0),
                'payout_amount' => (float)($funded['payout_amount'] ?? 2000.0),
                'min_winning_days' => (int)($funded['min_winning_days'] ?? 5),
                'min_daily_profit' => (float)($funded['min_daily_profit'] ?? 150.0),
                'buffer' => null,
                'min_payout' => null,
            ];
        }
        $fundedKey = $plan['kind'] === 'eval'
            ? (string)($plan['funded_plan'] ?? 'luciddaily_25k_funded')
            : $planKey;
        $funded = ProjectionEngine::plan($fundedKey);
        return [
            'family' => 'daily',
            'eval_start' => (float)($plan['eval_start'] ?? 25000.0),
            'eval_target' => (float)($plan['eval_target'] ?? 1250.0),
            'eval_consistency' => $plan['eval_consistency'] !== null ? (float)$plan['eval_consistency'] : 0.40,
            'funded_start' => (float)($funded['funded_start'] ?? 25000.0),
            'dll' => $plan['dll'] !== null ? abs((float)$plan['dll']) : 600.0,
            'max_contracts' => 2,
            'payout_threshold' => null,
            'payout_amount' => null,
            'min_winning_days' => 0,
            'min_daily_profit' => 0.0,
            'buffer' => (float)($funded['buffer'] ?? 26100.0),
            'min_payout' => (float)($funded['min_payout'] ?? 500.0),
        ];
    }

    /** @param array<string, mixed> $cfg */
    private static function goalLabel(array $cfg, string $phase): string
    {
        if ($cfg['family'] === 'flex') {
            return $phase === 'eval' ? 'Eval → first $2,000 payout' : 'Next $2,000 payout';
        }
        return $phase === 'eval' ? 'Eval → first $500+ payout' : 'Next $500+ payout';
    }

    private static function floorFor(float $highWater, string $family): float
    {
        if ($family === 'flex') {
            if ($highWater >= 52100.0) {
                return 50100.0;
            }
            return min(50100.0, max(48000.0, $highWater - 2000.0));
        }
        if ($highWater >= 26100.0) {
            return 25100.0;
        }
        return min(25100.0, max(24000.0, $highWater - 1000.0));
    }

    /**
     * @param array<string, mixed> $cfg
     * @param array{balance: float, phase: string, high_water: float, eval_largest: float} $state
     * @param array<int, float> $pool
     * @return array<string, mixed>
     */
    private static function simulate(
        array $cfg,
        array $state,
        int $contracts,
        array $pool,
        int $trials,
        int $maxDays,
        string $seedKey
    ): array {
        if ($trials <= 0 || !$pool) {
            return [
                'breach_risk' => 0.0,
                'success_rate' => 0.0,
                'timeout_rate' => 0.0,
                'median_days' => null,
                'p10_days' => null,
                'p90_days' => null,
                'median_pass_days' => null,
                'reachable' => true,
            ];
        }
        if ($cfg['family'] === 'flex') {
            $maxOutcome = max($pool);
            if ($maxOutcome * $contracts < (float)$cfg['min_daily_profit'] - 0.00001) {
                return [
                    'breach_risk' => null,
                    'success_rate' => 0.0,
                    'timeout_rate' => 100.0,
                    'median_days' => null,
                    'p10_days' => null,
                    'p90_days' => null,
                    'median_pass_days' => null,
                    'reachable' => false,
                ];
            }
        }
        $nPool = count($pool);
        mt_srand((int)crc32($seedKey));
        $success = 0;
        $breach = 0;
        $timeout = 0;
        $days = [];
        $passDays = [];
        for ($t = 0; $t < $trials; $t++) {
            $bal = $state['balance'];
            $phase = $state['phase'];
            $high = max($state['high_water'], $bal);
            $floor = self::floorFor($high, $cfg['family']);
            if ($bal <= $floor) {
                $breach++;
                continue;
            }
            $largest = $phase === 'eval' ? $state['eval_largest'] : 0.0;
            $winningDays = 0;
            $ok = false;
            $failed = false;
            for ($day = 1; $day <= $maxDays; $day++) {
                $net = $pool[mt_rand(0, $nPool - 1)] * $contracts;
                if ($cfg['dll'] !== null && $net < -$cfg['dll']) {
                    $net = -$cfg['dll'];
                }
                $bal += $net;
                if ($bal > $high) {
                    $high = $bal;
                }
                $floor = self::floorFor($high, $cfg['family']);
                if ($bal <= $floor) {
                    $breach++;
                    $failed = true;
                    break;
                }
                if ($phase === 'eval') {
                    if ($cfg['family'] === 'flex') {
                        if ($bal - $cfg['eval_start'] >= $cfg['eval_target']) {
                            $phase = 'funded';
                            $passDays[] = $day;
                            $bal = $cfg['funded_start'];
                            $high = $bal;
                            $winningDays = 0;
                            $largest = 0.0;
                        }
                    } else {
                        if ($net > 0) {
                            $largest = max($largest, $net);
                        }
                        $profit = $bal - $cfg['eval_start'];
                        $cons = $cfg['eval_consistency'];
                        $consOk = $cons === null || $profit <= 0 || $largest <= ($profit * $cons) + 0.00001;
                        if ($profit >= $cfg['eval_target'] && $consOk) {
                            $phase = 'funded';
                            $passDays[] = $day;
                            $bal = $cfg['funded_start'];
                            $high = $bal;
                            $winningDays = 0;
                            $largest = 0.0;
                        }
                    }
                } elseif ($phase === 'funded') {
                    if ($cfg['family'] === 'flex') {
                        if ($net >= $cfg['min_daily_profit']) {
                            $winningDays++;
                        }
                        if ($bal >= $cfg['payout_threshold'] && $winningDays >= $cfg['min_winning_days']) {
                            $success++;
                            $days[] = $day;
                            $ok = true;
                            break;
                        }
                    } else {
                        if (($bal - $cfg['buffer']) >= $cfg['min_payout']) {
                            $success++;
                            $days[] = $day;
                            $ok = true;
                            break;
                        }
                    }
                }
            }
            if (!$ok && !$failed) {
                $timeout++;
            }
        }
        sort($days);
        sort($passDays);
        $median = self::percentile($days, 50.0);
        $p10 = self::percentile($days, 10.0);
        $p90 = self::percentile($days, 90.0);
        $medianPass = self::percentile($passDays, 50.0);
        return [
            'breach_risk' => round($breach / $trials * 100, 1),
            'success_rate' => round($success / $trials * 100, 1),
            'timeout_rate' => round($timeout / $trials * 100, 1),
            'median_days' => $median !== null ? (int)round($median) : null,
            'p10_days' => $p10 !== null ? (int)round($p10) : null,
            'p90_days' => $p90 !== null ? (int)round($p90) : null,
            'median_pass_days' => $medianPass !== null ? (int)round($medianPass) : null,
            'reachable' => true,
        ];
    }

    /**
     * @param array<int, mixed> $vals sorted numeric list
     */
    private static function percentile(array $vals, float $pct): ?float
    {
        $n = count($vals);
        if ($n === 0) {
            return null;
        }
        $idx = (int)floor(($pct / 100.0) * ($n - 1));
        $idx = max(0, min($n - 1, $idx));
        return (float)$vals[$idx];
    }

    /**
     * @param array<int, array<string, mixed>> $options
     * @return array{contracts: int, fallback: bool}
     */
    private static function chooseOption(array $options, float $riskLimit): array
    {
        $eligible = [];
        $reachable = [];
        foreach ($options as $contracts => $opt) {
            if (($opt['reachable'] ?? true) === false || $opt['breach_risk'] === null) {
                continue;
            }
            $reachable[(int)$contracts] = $opt;
            if ((float)$opt['breach_risk'] <= $riskLimit + 0.00001 && (float)$opt['success_rate'] > 0.0) {
                $eligible[(int)$contracts] = $opt;
            }
        }
        if ($eligible) {
            uasort($eligible, static function (array $a, array $b): int {
                $da = $a['median_days'] ?? PHP_INT_MAX;
                $db = $b['median_days'] ?? PHP_INT_MAX;
                return $da <=> $db;
            });
            $first = array_key_first($eligible);
            return ['contracts' => (int)$first, 'fallback' => false];
        }
        if (!$reachable) {
            return ['contracts' => (int)array_key_first($options), 'fallback' => true];
        }
        uasort($reachable, static function (array $a, array $b): int {
            $cmp = (float)$a['breach_risk'] <=> (float)$b['breach_risk'];
            if ($cmp !== 0) {
                return $cmp;
            }
            return ((float)($b['success_rate'] ?? 0)) <=> ((float)($a['success_rate'] ?? 0));
        });
        $first = array_key_first($reachable);
        return ['contracts' => (int)$first, 'fallback' => true];
    }

    /**
     * Build a simple balance-band contract ladder from current balance to goal.
     *
     * @param array<string, mixed> $cfg
     * @param array{balance: float, phase: string, high_water: float, eval_largest: float} $state
     * @param array<int, float> $pool
     * @return array<int, array{contracts: int, from: float, to: float}>
     */
    private static function buildLadder(
        array $cfg,
        array $state,
        float $currentBalance,
        float $goalBalance,
        array $pool,
        float $riskLimit,
        string $seedBase,
        bool $isPlanned,
        string $startDate
    ): array {
        $levels = [];
        for ($i = 0; $i < self::LADDER_LEVELS; $i++) {
            $level = $currentBalance + ($goalBalance - $currentBalance) * ($i / self::LADDER_LEVELS);
            $levels[] = round($level, 2);
        }
        $pointRecs = [];
        foreach ($levels as $i => $level) {
            $hw = max($state['high_water'], $level);
            $levelState = [
                'balance' => $level,
                'phase' => $state['phase'],
                'high_water' => $hw,
                'eval_largest' => $state['eval_largest'],
            ];
            $options = [];
            for ($contracts = 1; $contracts <= $cfg['max_contracts']; $contracts++) {
                $sim = self::simulate(
                    $cfg,
                    $levelState,
                    $contracts,
                    $pool,
                    self::LADDER_TRIALS,
                    self::MAX_DAYS,
                    $seedBase . '|' . $i . '|' . $contracts
                );
                $sim['contracts'] = $contracts;
                $options[$contracts] = $sim;
            }
            $pointRecs[] = self::chooseOption($options, $riskLimit)['contracts'];
        }

        // Consolidate consecutive levels with the same recommendation.
        $bands = [];
        $n = count($pointRecs);
        $startIdx = 0;
        for ($i = 1; $i <= $n; $i++) {
            if ($i < $n && $pointRecs[$i] === $pointRecs[$startIdx]) {
                continue;
            }
            $from = $startIdx === 0
                ? $currentBalance
                : self::roundBalance(($levels[$startIdx - 1] + $levels[$startIdx]) / 2.0);
            $to = $i >= $n
                ? $goalBalance
                : self::roundBalance(($levels[$i - 1] + $levels[$i]) / 2.0);
            if ($to < $from) {
                $to = $from;
            }
            $bands[] = [
                'contracts' => $pointRecs[$startIdx],
                'from' => round($from, 2),
                'to' => round($to, 2),
            ];
            $startIdx = $i;
        }
        return $bands;
    }

    private static function roundBalance(float $value): float
    {
        return round($value / 100.0) * 100.0;
    }

    private static function dateAfterTradingDays(string $asOf, int $days, bool $isPlanned, string $startDate): ?string
    {
        if ($days <= 0) {
            return null;
        }
        if ($isPlanned && $startDate !== '' && strcmp($startDate, $asOf) > 0) {
            $from = $startDate;
        } else {
            $from = (new \DateTimeImmutable($asOf, new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
        }
        $to = (new \DateTimeImmutable($from, new \DateTimeZone('UTC')))
            ->modify('+' . ($days * 2 + 60) . ' days')->format('Y-m-d');
        $trading = ProjectionEngine::tradingDays($from, $to);
        return $trading[$days - 1] ?? null;
    }
}
