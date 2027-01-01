<?php
declare(strict_types=1);

use App\Services\ProjectionAdvisor;
use App\Services\ProjectionEngine;

/**
 * Projections engine contract tests (pure functions, no DB).
 */

function proj_test_input(array $accountOverrides = [], array $globalOverrides = []): array
{
    $instruments = [
        1 => ['id' => 1, 'symbol' => 'MNQ', 'point_value' => 2.0],
    ];
    $account = array_merge([
        'key' => 'acct_1',
        'name' => 'Lucid LFE05000000001',
        'provider' => 'Lucid',
        'plan' => 'lucidflex_50k_eval',
        'is_planned' => false,
        'start_date' => '2026-12-02',
        'anchor_balance' => 50000.0,
        'default_contracts' => 1,
        'default_instrument_id' => 1,
        'steps' => [['from' => '2026-12-02', 'contracts' => 1, 'instrument_id' => 1]],
        'actual_daily' => [],
        'actual_transfers' => [],
        'history' => [['date' => '2026-12-02', 'points' => 100.0, 'fee1' => 0.0]],
    ], $accountOverrides);

    return array_merge([
        'start' => '2026-12-01',
        'as_of' => '2026-12-01',
        'end' => '2026-12-31',
        'instruments' => $instruments,
        'accounts' => [$account],
    ], $globalOverrides);
}

test('projection plan detection and sim skip', function () {
    expect_eq(ProjectionEngine::detectPlan(['name' => 'Lucid LFE05070080560016', 'provider' => 'Lucid']), 'lucidflex_50k_eval', 'LFE eval');
    expect_eq(ProjectionEngine::detectPlan(['name' => 'Lucid LFF05070080560002', 'provider' => 'Lucid']), 'lucidflex_50k_funded', 'LFF funded');
    expect_eq(ProjectionEngine::detectPlan(['name' => 'Lucid LDI02570080560001', 'provider' => 'Lucid']), 'luciddaily_25k_eval', 'LDI eval');
    expect_eq(ProjectionEngine::detectPlan(['name' => 'NinjaTrader 1754122', 'provider' => 'NinjaTrader']), 'live', 'live account');
    expect_true(ProjectionEngine::isSim(['name' => 'NinjaTrader Sim101']), 'Sim101 detected');
    expect_false(ProjectionEngine::isSim(['name' => 'NinjaTrader 1754122']), 'live is not Sim');
});

test('projection trading calendar skips weekends and market holidays', function () {
    $days = ProjectionEngine::tradingDays('2026-12-24', '2027-01-04');
    expect_eq($days, [
        '2026-12-24',
        '2026-12-28',
        '2026-12-29',
        '2026-12-30',
        '2026-12-31',
        '2027-01-04',
    ], 'Christmas and New Year holidays removed');
});

test('flex evaluation passes at target and switches to fresh funded account', function () {
    // +1500 points × $2 = +$3000 on the first forecast day (Dec 2).
    $in = proj_test_input([
        'history' => [['date' => '2026-12-02', 'points' => 1500.0, 'fee1' => 0.0]],
    ]);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_eq($a['pass_date'], '2026-12-02', 'pass on first trading day');
    expect_eq($a['initial_plan'], 'lucidflex_50k_eval', 'starts in evaluation');
    expect_eq($a['plan'], 'lucidflex_50k_funded', 'switches to funded');
    expect_eq($a['funded_name'], 'Lucid LFF05000000001', 'LFE changes to LFF');
    expect_eq($a['payouts_gross'] > 0.0, true, 'funded account later pays out');
    expect_eq($r['summary']['eval_account_count'], 1, 'eval account counted by initial plan');
    expect_eq($r['summary']['eval_passed_count'], 1, 'passed eval counted');
    $firstPayout = null;
    foreach ($r['payouts'] as $ev) {
        $firstPayout = $ev;
        break;
    }
    expect_true($firstPayout !== null, 'has payout event');
    expect_eq($firstPayout['date'], '2026-12-09', '5 winning days after fresh funded start');
    expect_close((float)$firstPayout['gross'], 2000.0, 'gross payout');
    expect_close((float)$firstPayout['net'], 1800.0, '90% net payout');
    expect_close((float)$firstPayout['balance_after'], 63000.0, 'balance after payout');
});

test('flex funded requires 5 winning days of at least $150 and $54,000', function () {
    // $200/day (100 points × $2); reaches $54,000 on the 20th forecast trading day.
    $in = proj_test_input([
        'plan' => 'lucidflex_50k_funded',
        'anchor_balance' => 50000.0,
        'history' => [['date' => '2026-12-02', 'points' => 100.0, 'fee1' => 0.0]],
    ], ['end' => '2027-01-31']);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_eq($a['payout_count'] >= 1, true, 'payout occurs');
    $days = ProjectionEngine::tradingDays('2026-12-02', '2027-01-31');
    expect_eq($r['payouts'][0]['date'], $days[19], '20th trading day when balance reaches 54k');
    expect_close((float)$r['payouts'][0]['gross'], 2000.0, 'max 2k payout');
    expect_close((float)$r['payouts'][0]['balance_after'], 52000.0, 'leaves 52k buffer');
    expect_eq($r['payouts'][0]['note'], 'Payout #1', 'first payout cycle');
});

test('flex funded does not count days below $150 profit', function () {
    // $100/day: balance reaches 54k only after 40 days, but no day qualifies as winning ($150 min).
    $in = proj_test_input([
        'plan' => 'lucidflex_50k_funded',
        'anchor_balance' => 50000.0,
        'history' => [['date' => '2026-12-02', 'points' => 50.0, 'fee1' => 0.0]],
    ], ['end' => '2027-03-31']);
    $r = ProjectionEngine::run($in);
    expect_eq($r['accounts'][0]['payout_count'], 0, 'no payout without 5 qualifying days');
});

test('flex funded reports locked floor, cushion and payout capacity', function () {
    // +$200/day × 5 trading days (Dec 2,3,4,7,8) => 51,000; 5 winning days met;
    // 50% of $1,000 profit = $500 capacity; payout threshold $54k not reached yet.
    $in = proj_test_input([
        'plan' => 'lucidflex_50k_funded',
        'anchor_balance' => 50000.0,
        'history' => [['date' => '2026-12-02', 'points' => 100.0, 'fee1' => 0.0]],
    ], ['end' => '2026-12-08']);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_close((float)$a['end_balance'], 51000.0, 'five $200 days');
    expect_eq($a['payout_count'], 0, 'below $54k payout trigger');
    expect_close((float)$a['locked_floor'], 50100.0, 'locked MLL floor');
    expect_close((float)$a['drawdown_cushion'], 900.0, 'balance above locked floor');
    expect_close((float)$a['payout_capacity'], 500.0, '50% of $1,000 profit');
    expect_eq($a['payout_capacity_reason'], 'Eligible', 'eligible capacity');
    expect_close((float)$r['monthly'][count($r['monthly']) - 1]['payout_capacity'], 500.0, 'month-end payout capacity');
});

test('evaluation-only account has no locked floor or payout capacity', function () {
    $in = proj_test_input([
        'history' => [['date' => '2026-12-02', 'points' => 10.0, 'fee1' => 0.0]],
    ]);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_eq($a['final_phase'], 'eval', 'never funded');
    expect_null($a['locked_floor'], 'no floor while evaluation');
    expect_null($a['drawdown_cushion'], 'no cushion while evaluation');
    expect_null($a['payout_capacity'], 'no payout capacity while evaluation');
    expect_eq($a['payout_capacity_reason'], 'Evaluation not passed', 'reason shown');
});

test('lucid daily funded reports locked floor and buffer-limited capacity', function () {
    $in = proj_test_input([
        'plan' => 'luciddaily_25k_funded',
        'anchor_balance' => 25000.0,
        'history' => [['date' => '2026-12-02', 'points' => 400.0, 'fee1' => 0.0]],
    ], ['end' => '2026-12-02']);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_close((float)$a['end_balance'], 25800.0, 'one $800 day');
    expect_close((float)$a['locked_floor'], 25100.0, 'locked daily floor');
    expect_close((float)$a['drawdown_cushion'], 700.0, 'cushion above floor');
    expect_close((float)$a['payout_capacity'], 0.0, 'below buffer');
    expect_eq($a['payout_capacity_reason'], 'Below $26,100 buffer', 'buffer reason');
});

test('win-day probability stats report pooled and account odds for 1-4 MNQ contracts', function () {
    // Net $ per 1 MNQ contract: 160, 80, 40, 20 (points × $2; no fees).
    $in = proj_test_input([
        'plan' => 'lucidflex_50k_funded',
        'anchor_balance' => 50000.0,
        'history' => [
            ['date' => '2026-12-02', 'points' => 80.0, 'fee1' => 0.0],
            ['date' => '2026-12-03', 'points' => 40.0, 'fee1' => 0.0],
            ['date' => '2026-12-04', 'points' => 20.0, 'fee1' => 0.0],
            ['date' => '2026-12-07', 'points' => 10.0, 'fee1' => 0.0],
        ],
        'steps' => [['from' => '2026-12-02', 'contracts' => 2, 'instrument_id' => 1]],
    ], ['end' => '2026-12-07']);
    $r = ProjectionEngine::run($in);
    $stats = $r['win_day_stats'];
    expect_eq(count($stats['rows']), 2, 'pooled row + one account row');
    $pooled = $stats['rows'][0];
    expect_eq($pooled['name'], 'Pooled 50K', 'pooled row first');
    expect_eq($pooled['sample_days'], 4, 'four active days');
    expect_close((float)$pooled['avg_net_points'], 37.5, 'mean net dollars 75 / $2');
    expect_close((float)$pooled['odds'][1]['rate'], 25.0, '1x: only 160 clears 150');
    expect_close((float)$pooled['odds'][2]['rate'], 50.0, '2x: 160 and 80 clear 75');
    expect_close((float)$pooled['odds'][3]['rate'], 50.0, '3x: 160 and 80 clear 50');
    expect_close((float)$pooled['odds'][4]['rate'], 75.0, '4x: 160, 80 and 40 clear 37.5');
    expect_eq((int)$pooled['odds'][4]['hits'], 3, 'hit count');

    $a = $r['accounts'][0];
    expect_eq($a['current_contracts'], 2, 'current configured contracts');
    $odds = $a['win_day_odds'];
    expect_close((float)$odds['rate'], 50.0, 'account odds at current 2 contracts');
    expect_eq((int)$odds['hits'], 2, 'account hit days');
    expect_eq((int)$odds['sample_days'], 4, 'account sample days');
    expect_eq((int)$odds['contracts'], 2, 'odds contract count');
    expect_eq($odds['source'], 'own', 'own history source');
});

test('selected lead sample_history overrides account history and win-day stats source', function () {
    $in = proj_test_input([
        'plan' => 'lucidflex_50k_funded',
        'anchor_balance' => 50000.0,
        'history' => [['date' => '2026-12-02', 'points' => 1000.0, 'fee1' => 0.0]],
    ], [
        'end' => '2026-12-02',
        'sample_history' => [['date' => '2026-03-30', 'points' => 50.0, 'fee1' => 0.0]],
    ]);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_eq($a['series_source'], 'sample', 'forecast uses selected sample series');
    expect_eq((int)$a['series_days'], 1, 'selected sample has one day');
    expect_close((float)$a['end_balance'], 50100.0, 'sample +50 pts × $2 = +$100 (not own +$2000)');
    expect_eq(count($r['win_day_stats']['rows']), 1, 'single selected-sample row');
    expect_eq($r['win_day_stats']['rows'][0]['name'], 'Lead history sample', 'selected sample row name');
    expect_eq((int)$r['win_day_stats']['rows'][0]['sample_days'], 1, 'selected sample days');
    expect_eq($a['win_day_odds']['source'], 'sample', 'account win-day odds use selected sample');
});

test('contract size advisor recommends fastest size within risk cap and builds a ladder', function () {
    $summaries = [[
        'key' => 'real_test',
        'name' => 'Test Flex Eval',
        'is_planned' => false,
        'initial_plan' => 'lucidflex_50k_eval',
        'initial_plan_label' => 'LucidFlex 50K Evaluation',
        'start_date' => '2026-12-02',
        'risk_state' => [
            'balance' => 50000.0,
            'phase' => 'eval',
            'high_water' => 50000.0,
            'eval_largest_profit' => 0.0,
        ],
    ]];
    $adv = ProjectionAdvisor::advise($summaries, ['obs_pooled' => [200.0]], 10.0, '2026-12-01');
    expect_eq(count($adv['rows']), 1, 'one advised account');
    $row = $adv['rows'][0];
    expect_eq(count($row['options']), 4, 'four contract sizes for 50K Flex');
    expect_eq($row['recommended_contracts'], 4, 'fastest size selected at zero breach risk');
    expect_false($row['recommended_fallback'], 'within risk cap');
    expect_close((float)$row['options'][4]['breach_risk'], 0.0, 'no breach in deterministic positive pool');
    expect_eq((int)$row['options'][4]['median_days'], 9, '4x reaches first $2k payout in 9 days');
    expect_eq((int)$row['options'][4]['median_pass_days'], 4, 'pass eval after 4 days');
    expect_eq(count($row['ladder']), 1, 'same size across ladder range');
    expect_eq((int)$row['ladder'][0]['contracts'], 4, 'ladder recommends 4x');
    expect_eq($row['goal_label'], 'Eval → first $2,000 payout', 'goal label');
});

test('contract size advisor supports LDI 25K with max two contracts and $500 payout goal', function () {
    $summaries = [[
        'key' => 'real_ldi',
        'name' => 'Test LDI 25K',
        'is_planned' => false,
        'initial_plan' => 'luciddaily_25k_eval',
        'initial_plan_label' => 'LucidDaily 25K Intraday Evaluation',
        'start_date' => '2026-12-02',
        'risk_state' => [
            'balance' => 25000.0,
            'phase' => 'eval',
            'high_water' => 25000.0,
            'eval_largest_profit' => 0.0,
        ],
    ]];
    $adv = ProjectionAdvisor::advise($summaries, ['obs_pooled' => [200.0]], 10.0, '2026-12-01');
    $row = $adv['rows'][0];
    expect_eq(count($row['options']), 2, 'only 1x and 2x for LDI');
    expect_eq($row['recommended_contracts'], 2, '2x qualifies within cap');
    expect_eq($row['goal_label'], 'Eval → first $500+ payout', 'LDI goal label');
});

test('lucid daily evaluation enforces 40% consistency before passing', function () {
    // Day profits: +2000, +1000, +1000, +1000. Target 1250 reached day 1,
    // but largest day / total profit only falls to 40% on day 4 (+5000 total).
    $in = proj_test_input([
        'name' => 'Lucid LDI02500000001',
        'provider' => 'Lucid',
        'plan' => 'luciddaily_25k_eval',
        'anchor_balance' => 25000.0,
        'history' => [
            ['date' => '2026-12-02', 'points' => 1000.0, 'fee1' => 0.0],
            ['date' => '2026-12-03', 'points' => 500.0, 'fee1' => 0.0],
            ['date' => '2026-12-04', 'points' => 500.0, 'fee1' => 0.0],
            ['date' => '2026-12-07', 'points' => 500.0, 'fee1' => 0.0],
        ],
    ], ['end' => '2026-12-15']);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_eq($a['pass_date'], '2026-12-07', 'passes only after consistency ratio <= 40%');
    expect_eq($a['plan'], 'luciddaily_25k_funded', 'moves to funded');
    $passEvents = array_values(array_filter($r['events'], static fn (array $e): bool => $e['type'] === 'pass_eval'));
    expect_eq(count($passEvents), 1, 'one pass event');
    expect_close((float)$passEvents[0]['balance_after'], 25000.0, 'funded account resets fresh to 25k');
});

test('lucid daily funded pays out above $26,100 buffer with $500 minimum', function () {
    // $800/day: day 1 balance 25,800 (no payout); day 2 26,600 -> payout 500 net 450.
    $in = proj_test_input([
        'plan' => 'luciddaily_25k_funded',
        'anchor_balance' => 25000.0,
        'history' => [['date' => '2026-12-02', 'points' => 400.0, 'fee1' => 0.0]],
    ]);
    $r = ProjectionEngine::run($in);
    $payouts = $r['payouts'];
    expect_eq(count($payouts) >= 1, true, 'payout occurs');
    expect_eq($payouts[0]['date'], '2026-12-03', 'first payout on second forecast day');
    expect_close((float)$payouts[0]['gross'], 500.0, 'leaves buffer 26,100 from 26,600');
    expect_close((float)$payouts[0]['net'], 450.0, '90% net');
    expect_close((float)$payouts[0]['balance_after'], 26100.0, 'balance resets to buffer');
});

test('lucid daily 25K DLL clamps a losing day at -$600', function () {
    $in = proj_test_input([
        'plan' => 'luciddaily_25k_funded',
        'anchor_balance' => 25000.0,
        'history' => [['date' => '2026-12-02', 'points' => -500.0, 'fee1' => 0.0]],
    ], ['end' => '2026-12-02']);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    expect_close((float)$a['end_balance'], 24400.0, 'loss clamped to $600 DLL');
});

test('actual December path is included and forecast continues from as-of', function () {
    // Account starts Dec 10 with $1,000; actual Dec 10 +$100 -> $1,100 at as-of.
    // Forecast history earns +$100/day in January.
    $in = proj_test_input([
        'plan' => 'live',
        'anchor_balance' => 1100.0,
        'start_date' => '2026-12-10',
        'actual_daily' => ['2026-12-10' => ['net' => 100.0]],
        'actual_transfers' => [],
        'history' => [['date' => '2026-12-10', 'points' => 50.0, 'fee1' => 0.0]],
        'steps' => [['from' => '2026-12-10', 'contracts' => 1, 'instrument_id' => 1]],
    ], [
        'as_of' => '2026-12-31',
        'end' => '2027-01-31',
    ]);
    $r = ProjectionEngine::run($in);
    $a = $r['accounts'][0];
    $janDays = count(ProjectionEngine::tradingDays('2027-01-01', '2027-01-31'));
    expect_eq($a['current_balance'], 1100.0, 'actual anchor at as-of');
    expect_close((float)$a['end_balance'], 1100.0 + 100.0 * $janDays, 'forecast adds January trading days');
    expect_eq($r['monthly'][0]['actual'], true, 'December actual row');
    expect_close((float)$r['monthly'][0]['live'], 1100.0, 'Dec month-end actual balance');
    expect_eq($r['monthly'][1]['actual'], false, 'January forecast row');
});

test('effective-dated contract steps scale forecast P&L over time', function () {
    // First 2 forecast days at 1 contract (+$200/day), then 3 contracts (+$600/day).
    $in = proj_test_input([
        'plan' => 'live',
        'anchor_balance' => 1000.0,
        'start_date' => '2026-12-02',
        'history' => [['date' => '2026-12-02', 'points' => 100.0, 'fee1' => 0.0]],
        'steps' => [
            ['from' => '2026-12-02', 'contracts' => 1, 'instrument_id' => 1],
            ['from' => '2026-12-04', 'contracts' => 3, 'instrument_id' => 1],
        ],
    ], ['end' => '2026-12-07']);
    $r = ProjectionEngine::run($in);
    // Days: Dec2 +200, Dec3 +200, Dec4 +600, Dec7 +600 => 2600.
    expect_close((float)$r['accounts'][0]['end_balance'], 2600.0, 'steps scale daily P&L');
});
