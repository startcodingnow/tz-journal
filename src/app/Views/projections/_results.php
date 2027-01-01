<?php
/** @var array<string, mixed> $results */
$summary = (array)($results['summary'] ?? []);
$accounts = (array)($results['accounts'] ?? []);
$monthly = (array)($results['monthly'] ?? []);
$payouts = (array)($results['payouts'] ?? []);
$asOf = (string)($summary['as_of'] ?? '');
$end = (string)($summary['end'] ?? '');
$start = (string)($summary['start'] ?? '2026-12-01');
$sampleMeta = (array)($results['sample_meta'] ?? []);
$sampleLabel = (string)($sampleMeta['label'] ?? 'Selected sample');
$sampleFrom = (string)($sampleMeta['from'] ?? $start);
$sampleDays = (int)($sampleMeta['active_days'] ?? 0);
$sampleTrades = (int)($sampleMeta['trades'] ?? 0);
$sampleWarnings = (array)($sampleMeta['warnings'] ?? []);
$advisor = (array)($results['advisor'] ?? []);
$advisorRows = (array)($advisor['rows'] ?? []);
$advisorByKey = [];
foreach ($advisorRows as $arow) {
    if (is_array($arow) && isset($arow['key'])) {
        $advisorByKey[(string)$arow['key']] = $arow;
    }
}
$ladderText = static function (array $bands): string {
    if (!$bands) {
        return '—';
    }
    if (count($bands) === 1) {
        $b = (array)$bands[0];
        return (int)$b['contracts'] . '&times; through $' . number_format((float)$b['from'], 0) . '&ndash;$' . number_format((float)$b['to'], 0);
    }
    $parts = [];
    $n = count($bands);
    foreach ($bands as $i => $b) {
        $b = (array)$b;
        $c = (int)$b['contracts'];
        $from = (float)$b['from'];
        $to = (float)$b['to'];
        if ($i === 0) {
            $parts[] = $c . '&times; below ~$' . number_format($to, 0);
        } elseif ($i === $n - 1) {
            $parts[] = $c . '&times; above ~$' . number_format($from, 0);
        } else {
            $parts[] = $c . '&times; ~$' . number_format($from, 0) . '&ndash;$' . number_format($to, 0);
        }
    }
    return implode(' &middot; ', $parts);
};

$dateLabel = static function (string $ymd): string {
    $ts = strtotime($ymd);
    return $ts !== false ? date('M j, Y', $ts) : $ymd;
};
$phaseLabel = static function (string $phase): string {
    return match ($phase) {
        'eval' => 'Evaluation',
        'funded' => 'Funded',
        'capped' => 'Funded · cap reached',
        'moved_live' => 'Moved to Live',
        'live' => 'Live',
        default => ucfirst($phase),
    };
};
$stepsLabel = static function (array $steps): string {
    if (!$steps) {
        return '—';
    }
    $parts = [];
    foreach ($steps as $step) {
        $parts[] = (int)$step['contracts'] . ' ' . (string)($step['symbol'] ?? '?') . ' from ' . date('M j', strtotime((string)$step['from']));
    }
    return implode(' → ', $parts);
};
?>
<div class="projection-results" id="projectionResultsInner">
    <div class="projection-banner">
        <span class="chip">Timeline <?= e($dateLabel($start)) ?> → <?= e($dateLabel($end)) ?></span>
        <span class="chip">Actual through <?= e($dateLabel($asOf)) ?></span>
        <span class="chip">Sample: <?= e($sampleLabel) ?></span>
        <span class="muted small">
            <?= e($sampleFrom) ?> &rarr; <?= e($asOf) ?> &middot; <?= $sampleDays ?> active day<?= $sampleDays === 1 ? '' : 's' ?>
            <?php if ($sampleTrades > 0): ?>&middot; <?= $sampleTrades ?> trade<?= $sampleTrades === 1 ? '' : 's' ?><?php endif; ?>
            <?php if ((int)($sampleMeta['periods'] ?? 0) > 0): ?>&middot; <?= (int)$sampleMeta['periods'] ?> lead period<?= (int)$sampleMeta['periods'] === 1 ? '' : 's' ?><?php endif; ?>
        </span>
    </div>
    <?php foreach ($sampleWarnings as $sampleWarning): ?>
        <div class="notice"><?= e((string)$sampleWarning) ?></div>
    <?php endforeach; ?>

    <div class="stat-grid">
        <div class="stat-tile">
            <span class="stat-label">Current live account</span>
            <span class="stat-value <?= pnl_class((float)($summary['current_live'] ?? 0)) ?>"><?= fmt_money($summary['current_live'] ?? 0) ?></span>
            <span class="stat-sub">real live balance</span>
        </div>
        <div class="stat-tile">
            <span class="stat-label">Current prop accounts</span>
            <span class="stat-value <?= pnl_class((float)($summary['current_prop'] ?? 0)) ?>"><?= fmt_money($summary['current_prop'] ?? 0) ?></span>
            <span class="stat-sub">active non-sim prop accounts</span>
        </div>
        <div class="stat-tile">
            <span class="stat-label">Projected payouts <?= info_tip('Maximum payout requests projected under this scenario, gross from the accounts. Net to you applies the 90/10 split where applicable.') ?></span>
            <span class="stat-value pos"><?= fmt_money($summary['projected_payouts_gross'] ?? 0) ?></span>
            <span class="stat-sub"><?= fmt_money($summary['projected_payouts_net'] ?? 0) ?> net to you · <?= (int)($summary['payout_count'] ?? 0) ?> payout<?= (int)($summary['payout_count'] ?? 0) === 1 ? '' : 's' ?></span>
        </div>
        <div class="stat-tile">
            <span class="stat-label">Projected end total</span>
            <span class="stat-value <?= pnl_class((float)($summary['projected_end_total'] ?? 0) - (float)($summary['current_total'] ?? 0)) ?>"><?= fmt_money($summary['projected_end_total'] ?? 0) ?></span>
            <span class="stat-sub">live <?= fmt_money($summary['projected_end_live'] ?? 0) ?> · prop <?= fmt_money($summary['projected_end_prop'] ?? 0) ?></span>
        </div>
        <div class="stat-tile">
            <span class="stat-label">Evaluations passed</span>
            <span class="stat-value"><?= (int)($summary['eval_passed_count'] ?? 0) ?> / <?= (int)($summary['eval_account_count'] ?? 0) ?></span>
            <span class="stat-sub">projected through <?= e($dateLabel($end)) ?></span>
        </div>
    </div>

    <?php
    $winDayStats = (array)($results['win_day_stats'] ?? []);
    $winRows = (array)($winDayStats['rows'] ?? []);
    ?>
    <?php if ($winRows): ?>
        <section class="card win-day-card" style="margin-bottom: 18px;">
            <div class="card-head">
                <h2>50K Flex — $150 winning-day probability</h2>
                <span class="muted small">Daily net &ge; $150 &middot; MNQ $2/pt &middot; commissions included &middot; sample: <?= e($sampleLabel) ?> &middot; updates with new trades</span>
            </div>
            <div class="table-scroll">
                <table class="table win-day-table">
                    <thead>
                    <tr>
                        <th>Account</th>
                        <th class="num">Sample days</th>
                        <th class="num">Avg net pts/day/contract <?= info_tip('Mean daily net P&L per 1 MNQ contract after commissions, expressed in net points ($2 per point).', 'below-left') ?></th>
                        <?php for ($n = 1; $n <= 4; $n++): ?>
                            <th class="num">
                                <?= (int)$n ?>&times; MNQ
                                <div class="win-day-req">&ge; <?= e(number_format(150.0 / (2 * $n), 2)) ?> net pts/contract</div>
                            </th>
                        <?php endfor; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($winRows as $row): ?>
                        <tr>
                            <td>
                                <strong><?= e((string)$row['name']) ?></strong>
                                <?php if (!empty($row['is_pooled'])): ?><span class="chip">pooled</span><?php endif; ?>
                            </td>
                            <td class="num">
                                <?= (int)$row['sample_days'] ?>
                                <?php if ((int)$row['sample_days'] < 20): ?>
                                    <div class="win-day-low">low sample</div>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= e(number_format((float)$row['avg_net_points'], 2)) ?></td>
                            <?php for ($n = 1; $n <= 4; $n++): ?>
                                <?php $odd = (array)($row['odds'][$n] ?? []); ?>
                                <td class="num">
                                    <strong><?= e(number_format((float)($odd['rate'] ?? 0.0), 1)) ?>%</strong>
                                    <div class="muted small"><?= (int)($odd['hits'] ?? 0) ?> of <?= (int)$row['sample_days'] ?> days</div>
                                </td>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-body muted small" style="padding: 6px 16px 12px;">
                Empirical daily hit rate: a day qualifies when net P&amp;L with the chosen contract count is at least $150.
                The percentage is qualifying days &divide; sample days &mdash; e.g. <strong>2 of 19 days = 10.5%</strong>
                means 2 observed account-days would have reached $150 at that contract size.
                Required net points per contract: <?= e(implode(' / ', array_map(static fn (int $n): string => number_format(150.0 / (2 * $n), 2), [1, 2, 3, 4]))) ?>
                for 1&times;&ndash;4&times; MNQ. Small samples (under 20 active days) are noisy &mdash; percentages will
                change as more trades are imported into the selected sample (<?= e($sampleLabel) ?>).
            </div>
        </section>
    <?php endif; ?>

    <?php if ($advisorRows): ?>
        <section class="card advisor-card" style="margin-bottom: 18px;">
            <div class="card-head">
                <h2>Contract size advisor &mdash; 50K Flex &amp; LDI 25K</h2>
                <span class="muted small">
                    Bootstrap <?= (int)($advisor['trials'] ?? 0) ?> paths/option &middot;
                    max breach risk <?= e(number_format((float)($advisor['risk_limit'] ?? 10.0), 1)) ?>% &middot;
                    sample: <?= e($sampleLabel) ?> &middot; <?= (int)($advisor['sample_days'] ?? 0) ?> days
                </span>
            </div>
            <div class="table-scroll">
                <table class="table advisor-table">
                    <thead>
                    <tr>
                        <th>Account / ladder</th>
                        <th>Goal &amp; cushion</th>
                        <?php for ($n = 1; $n <= 4; $n++): ?>
                            <th class="num"><?= (int)$n ?>&times; MNQ</th>
                        <?php endfor; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($advisorRows as $row): ?>
                        <?php
                        $rec = (int)($row['recommended_contracts'] ?? 1);
                        $rowPhase = (string)($row['phase'] ?? 'eval');
                        $passDays = $row['pass_median_days'] ?? null;
                        $passDate = $row['pass_date'] ?? null;
                        ?>
                        <tr>
                            <td>
                                <strong><?= e((string)$row['name']) ?></strong>
                                <?php if (!empty($row['is_planned'])): ?><span class="chip chip-planned">planned</span><?php endif; ?>
                                <div class="muted small">
                                    <?= e((string)($row['plan_label'] ?? '')) ?> &middot;
                                    <?= e($rowPhase === 'eval' ? 'Evaluation' : 'Funded') ?> &middot;
                                    balance <?= fmt_money($row['balance'] ?? 0) ?>
                                </div>
                                <div class="advisor-suggest">
                                    Suggested now: <strong><?= (int)$rec ?>&times; MNQ</strong>
                                    <?php if (!empty($row['recommended_fallback'])): ?><span class="win-day-low">above risk cap</span><?php endif; ?>
                                </div>
                                <div class="advisor-ladder">Ladder: <?= $ladderText((array)($row['ladder'] ?? [])) ?></div>
                            </td>
                            <td>
                                <div><?= e((string)($row['goal_label'] ?? '')) ?></div>
                                <?php if ($passDays !== null): ?>
                                    <div class="muted small">
                                        Pass eval ~<?= (int)$passDays ?> days<?= $passDate !== null ? ' (~' . e($dateLabel((string)$passDate)) . ')' : '' ?>
                                    </div>
                                <?php endif; ?>
                                <div class="muted small">
                                    Cushion <?= fmt_money($row['cushion'] ?? 0) ?> &middot; floor <?= fmt_money($row['floor'] ?? 0) ?>
                                </div>
                            </td>
                            <?php for ($n = 1; $n <= 4; $n++): ?>
                                <?php $opt = $row['options'][$n] ?? null; ?>
                                <?php if (!is_array($opt) || array_key_exists('reachable', $opt) && $opt['reachable'] === false): ?>
                                    <td class="num"><span class="muted">&mdash;</span><div class="muted small">no $150 day</div></td>
                                <?php else: ?>
                                    <?php
                                    $isRec = $n === $rec;
                                    $tip = 'Success ' . number_format((float)($opt['success_rate'] ?? 0), 1) . '%'
                                        . '; 10th-90th percentile '
                                        . ($opt['p10_days'] !== null ? (int)$opt['p10_days'] . 'd' : '—') . '-'
                                        . ($opt['p90_days'] !== null ? (int)$opt['p90_days'] . 'd' : '—');
                                    ?>
                                    <td class="num advisor-opt<?= $isRec ? ' advisor-rec' : '' ?>" title="<?= e($tip) ?>">
                                        <div><strong><?= $opt['median_days'] !== null ? '~' . (int)$opt['median_days'] . 'd' : '&mdash;' ?></strong></div>
                                        <div class="small"><?= e(number_format((float)($opt['breach_risk'] ?? 0), 1)) ?>% risk</div>
                                        <?php if ($isRec): ?><div class="advisor-pick">recommended</div><?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-body muted small" style="padding: 6px 16px 12px;">
                Bootstrap resamples observed daily per-contract results from the selected sample with replacement and applies each plan's MLL,
                evaluation target, winning-day rule and payout rules. <strong>~days</strong> is the median simulated
                trading days to the goal; <strong>risk</strong> is the share of simulated paths that hit the MLL before
                the goal. Recommended = fastest option within the max breach risk. Assumes EOD floors and independent
                days; intraday drawdown is not modelled. Low current sample (<?= (int)($advisor['sample_days'] ?? 0) ?> days)
                means estimates will change as more trades arrive. If no size both reaches the goal and stays within the cap,
                the advisor falls back to the lowest-risk size that can reach the goal and flags it <em>above risk cap</em>.
            </div>
        </section>
    <?php endif; ?>

    <?php if (!$accounts): ?>
        <section class="card">
            <div class="empty" style="margin: 0; border: 0;">
                <strong>No active accounts found.</strong><br>
                Add or import an active live or prop account and it will appear here automatically.
            </div>
        </section>
    <?php else: ?>
        <section class="card" style="margin-bottom: 18px;">
            <div class="card-head">
                <h2>Account projections</h2>
                <span class="muted small">All amounts USD &middot; ET calendar days &middot; scenario values can be edited above</span>
            </div>
            <div class="table-scroll">
                <table class="table projection-accounts-table">
                    <thead>
                    <tr>
                        <th>Account</th>
                        <th>Plan / phase</th>
                        <th class="num">Current / start</th>
                        <th>Goal</th>
                        <th>Projected pass</th>
                        <th class="num">Payouts</th>
                        <th class="num">End balance</th>
                        <th class="num">Locked floor <?= info_tip('Locked Max Loss Limit / floor after the account is funded (50K Flex: $50,100; 25K LDI: $25,100). Shown only after funding.', 'below-left') ?></th>
                        <th class="num">Cushion <?= info_tip('End balance minus the locked floor — the drawdown room remaining after funding.', 'below-left') ?></th>
                        <th class="num">Payout capacity <?= info_tip('Maximum amount requestable at the end of the horizon. Flex: min($2,000, 50% × (balance − $50,000)) with 5 × $150 winning days, positive cycle profit and $500 minimum. LDI: balance above the $26,100 buffer, minimum $500.', 'below-left') ?></th>
                        <th class="num">Suggested size <?= info_tip('Contract size advisor recommendation now, using bootstrap max breach risk and the current account cushion/phase. See advisor card above for the full 1×–4× comparison and balance ladder.', 'below-left') ?></th>
                        <th class="num">Win-day odds <?= info_tip('Probability that a trading day reaches ≥ $150 net at the account\'s currently configured contract size, from its own 1 Dec 2026+ daily history (planned accounts use the pooled 50K sample). The card above shows all 1×–4× probabilities.', 'below-left') ?></th>
                        <th>Sample</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($accounts as $a): ?>
                        <?php
                        $isPlanned = !empty($a['is_planned']);
                        $finalPhase = (string)($a['final_phase'] ?? '');
                        $phaseAtAsOf = (string)($a['phase_at_asof'] ?? '');
                        $notStarted = $isPlanned && strcmp((string)($a['start_date'] ?? ''), $asOf) > 0;
                        $currentPhase = $notStarted ? 'planned' : $phaseAtAsOf;
                        $currentPhaseLabel = $phaseLabel($currentPhase);
                        $planKind = (string)($a['plan_kind'] ?? '');
                        $current = $a['current_balance'];
                        $endBalance = $a['end_balance'];
                        $passDate = $a['pass_date'];
                        $initialPlan = (string)($a['initial_plan'] ?? $a['plan'] ?? '');
                        $initialLabel = (string)($a['initial_plan_label'] ?? $a['plan_label'] ?? '');
                        $finalLabel = (string)($a['plan_label'] ?? '');
                        $targetBalance = $a['target_balance'];
                        $remaining = $a['remaining_target'];
                        $lockedFloor = $a['locked_floor'] ?? null;
                        $cushion = $a['drawdown_cushion'] ?? null;
                        $capacity = $a['payout_capacity'] ?? null;
                        $capacityReason = (string)($a['payout_capacity_reason'] ?? '');
                        ?>
                        <tr>
                            <td>
                                <strong><?= e((string)$a['name']) ?></strong>
                                <?php if ($isPlanned): ?><span class="chip chip-planned">planned</span><?php endif; ?>
                                <?php if ((string)($a['funded_name'] ?? '') !== (string)$a['name']): ?>
                                    <div class="muted small">Projected funded name: <?= e((string)$a['funded_name']) ?></div>
                                <?php endif; ?>
                                <div class="muted small"><?= e((string)$a['provider']) ?> &middot; <?= e($stepsLabel((array)$a['steps'])) ?></div>
                                <?php if (!empty($a['warnings'])): ?>
                                    <?php foreach ((array)$a['warnings'] as $w): ?>
                                        <div class="projection-warning"><?= e((string)$w) ?></div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($initialLabel) ?>
                                <?php if ($initialPlan !== (string)($a['plan'] ?? '') && $initialPlan !== ''): ?>
                                    <div class="muted small">&rarr; <?= e($finalLabel) ?></div>
                                <?php endif; ?>
                                <div><span class="proj-phase proj-phase-<?= e($currentPhase) ?>"><?= e($currentPhaseLabel) ?></span></div>
                                <?php if ($finalPhase !== $phaseAtAsOf): ?>
                                    <div class="muted small">
                                        Projected end: <?= e($phaseLabel($finalPhase)) ?><?= $passDate !== null ? ' &middot; ' . e($dateLabel((string)$passDate)) : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="num">
                                <?php if ($isPlanned): ?>
                                    <div><?= fmt_money($a['start_balance'] ?? 0) ?></div>
                                    <div class="muted small">starts <?= e($dateLabel((string)$a['start_date'])) ?></div>
                                <?php else: ?>
                                    <?= fmt_money($current ?? 0) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($planKind === 'eval' && $targetBalance !== null): ?>
                                    <div>Target <?= fmt_money($targetBalance) ?></div>
                                    <?php if ($passDate !== null): ?>
                                        <div class="muted small">passed <?= e($dateLabel((string)$passDate)) ?></div>
                                    <?php elseif ($remaining !== null): ?>
                                        <div class="muted small">needs <?= fmt_money($remaining) ?></div>
                                    <?php endif; ?>
                                <?php elseif ($planKind === 'funded' && ($a['payout_mode'] ?? '') === 'flex'): ?>
                                    <div>Payout at <?= fmt_money($a['payout_threshold'] ?? 0) ?></div>
                                    <div class="muted small"><?= (int)($a['payout_amount'] ?? 0) ?> payout &middot; <?= (int)($a['max_payouts'] ?? 0) ?> max</div>
                                <?php elseif ($planKind === 'funded' && ($a['payout_mode'] ?? '') === 'daily_buffer'): ?>
                                    <div>Buffer <?= fmt_money($a['buffer'] ?? 0) ?></div>
                                    <div class="muted small">min payout $500 &middot; daily</div>
                                <?php elseif ($planKind === 'funded'): ?>
                                    <div>Funded payout rules</div>
                                <?php else: ?>
                                    <span class="muted">Balance growth</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $passDate !== null ? e($dateLabel((string)$passDate)) : '<span class="muted">&mdash;</span>' ?>
                            </td>
                            <td class="num">
                                <?php if ((int)$a['payout_count'] > 0): ?>
                                    <div class="pos"><?= fmt_money($a['payouts_gross'] ?? 0) ?> gross</div>
                                    <div class="muted small"><?= fmt_money($a['payouts_net'] ?? 0) ?> net &middot; <?= (int)$a['payout_count'] ?>x</div>
                                <?php else: ?>
                                    <span class="muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= $endBalance !== null ? fmt_money($endBalance) : '<span class="muted">&mdash;</span>' ?></td>
                            <td class="num">
                                <?= $lockedFloor !== null ? fmt_money($lockedFloor) : '<span class="muted">&mdash;</span>' ?>
                            </td>
                            <td class="num">
                                <?= $cushion !== null ? fmt_money($cushion) : '<span class="muted">&mdash;</span>' ?>
                            </td>
                            <td class="num">
                                <?php if ($capacity !== null): ?>
                                    <?= fmt_money($capacity) ?>
                                    <?php if ($capacityReason !== ''): ?>
                                        <div class="muted small"><?= e($capacityReason) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="muted">&mdash;</span>
                                    <?php if ($capacityReason !== ''): ?>
                                        <div class="muted small"><?= e($capacityReason) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="num">
                                <?php $adv = $advisorByKey[(string)$a['key']] ?? null; ?>
                                <?php if (is_array($adv)): ?>
                                    <div><strong><?= (int)($adv['recommended_contracts'] ?? 1) ?>&times;</strong></div>
                                    <div class="muted small"><?= e(number_format((float)($advisor['risk_limit'] ?? 10.0), 0)) ?>% risk cap</div>
                                <?php else: ?>
                                    <span class="muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="num">
                                <?php $winOdds = $a['win_day_odds'] ?? null; ?>
                                <?php if (is_array($winOdds) && ($winOdds['rate'] ?? null) !== null): ?>
                                    <div><strong><?= e(number_format((float)$winOdds['rate'], 1)) ?>%</strong></div>
                                    <div class="muted small">
                                        @ <?= (int)($winOdds['contracts'] ?? 0) ?>&times; &middot;
                                        <?= (int)($winOdds['hits'] ?? 0) ?>/<?= (int)($winOdds['sample_days'] ?? 0) ?>
                                        <?= ($winOdds['source'] ?? 'own') === 'pooled' ? ' &middot; pooled' : (($winOdds['source'] ?? 'own') === 'sample' ? ' &middot; lead sample' : '') ?>
                                    </div>
                                <?php else: ?>
                                    <span class="muted">&mdash;</span>
                                    <?php if (is_array($winOdds) && (string)($winOdds['reason'] ?? '') !== ''): ?>
                                        <div class="muted small"><?= e((string)$winOdds['reason']) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="muted small">
                                <?php
                                $ss = (string)($a['series_source'] ?? 'none');
                                $ssLabel = $ss === 'sample' ? 'lead sample' : ($ss === 'own' ? 'own' : ($ss === 'pooled' ? 'pooled' : 'none'));
                                ?>
                                <?= e($ssLabel) ?>
                                &middot; <?= (int)($a['series_days'] ?? 0) ?> day<?= (int)($a['series_days'] ?? 0) === 1 ? '' : 's' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" style="margin-bottom: 18px;">
            <div class="card-head">
                <h2>Monthly balance projection</h2>
                <span class="muted small">Actual December includes recorded results; later months are forecast</span>
            </div>
            <div class="table-scroll">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Month</th>
                        <th class="num">Live balance</th>
                        <th class="num">Prop balances</th>
                        <th class="num">Total balance</th>
                        <th class="num">Payout capacity <?= info_tip('Sum of per-account requestable payout capacity at month-end (funded accounts only). This is rule-limited, not the account balance.', 'below-left') ?></th>
                        <th class="num">Payouts gross</th>
                        <th class="num">Net to you</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monthly as $m): ?>
                        <tr>
                            <td>
                                <?= e((string)$m['label']) ?>
                                <?php if (!empty($m['actual'])): ?>
                                    <span class="chip chip-actual">actual</span>
                                <?php else: ?>
                                    <span class="muted small">forecast</span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= fmt_money($m['live'] ?? 0) ?></td>
                            <td class="num"><?= fmt_money($m['prop'] ?? 0) ?></td>
                            <td class="num"><strong><?= fmt_money($m['total'] ?? 0) ?></strong></td>
                            <td class="num <?= (float)($m['payout_capacity'] ?? 0) > 0 ? 'pos' : 'muted' ?>"><?= fmt_money($m['payout_capacity'] ?? 0) ?></td>
                            <td class="num <?= (float)($m['payouts_gross'] ?? 0) > 0 ? 'pos' : 'muted' ?>">
                                <?= (float)($m['payouts_gross'] ?? 0) > 0 ? fmt_money($m['payouts_gross']) : '&mdash;' ?>
                            </td>
                            <td class="num <?= (float)($m['payouts_net'] ?? 0) > 0 ? 'pos' : 'muted' ?>">
                                <?= (float)($m['payouts_net'] ?? 0) > 0 ? fmt_money($m['payouts_net']) : '&mdash;' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Payout schedule</h2>
                <span class="muted small"><?= count($payouts) ?> projected payout<?= count($payouts) === 1 ? '' : 's' ?></span>
            </div>
            <?php if ($payouts): ?>
                <div class="table-scroll">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Date</th>
                            <th>Account</th>
                            <th>Event</th>
                            <th class="num">Gross</th>
                            <th class="num">Net to you</th>
                            <th class="num">Balance after</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payouts as $ev): ?>
                            <tr>
                                <td class="mono"><?= e((string)$ev['date']) ?></td>
                                <td><?= e((string)$ev['account_name']) ?></td>
                                <td><span class="chip"><?= e((string)$ev['note']) ?></span></td>
                                <td class="num pos"><?= fmt_money($ev['gross'] ?? 0) ?></td>
                                <td class="num pos"><?= fmt_money($ev['net'] ?? 0) ?></td>
                                <td class="num"><?= fmt_money($ev['balance_after'] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty" style="margin: 0; border: 0;">No payouts projected in this scenario and horizon.</div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
