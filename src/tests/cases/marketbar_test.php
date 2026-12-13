<?php
declare(strict_types=1);

/**
 * Market bar aggregation contract tests (pure bucketing, no DB).
 */

use App\Models\MarketBar;

function bar(int $t, float $o, float $h, float $l, float $c, int $v): array
{
    return ['t' => $t, 'o' => $o, 'h' => $h, 'l' => $l, 'c' => $c, 'v' => $v];
}

test('five one-minute bars fold into one five-minute bar', function () {
    $base = strtotime('2026-12-10 15:15:00'); // bucket boundary 15:15
    $rows = [
        bar($base, 100.0, 102.0, 99.0, 101.0, 10),
        bar($base + 60, 101.0, 105.0, 100.0, 104.0, 20),
        bar($base + 120, 104.0, 104.5, 98.0, 99.0, 30),
        bar($base + 180, 99.0, 100.0, 97.0, 98.0, 40),
        bar($base + 240, 98.0, 103.0, 98.0, 103.0, 50),
    ];
    $out = MarketBar::aggregateRows($rows, 5);
    expect_eq(count($out), 1, 'one bucket');
    expect_eq($out[0]['time'], '2026-12-10 15:15:00', 'bucket stamped at its open');
    expect_eq($out[0]['open'], 100.0, 'open from first member');
    expect_eq($out[0]['high'], 105.0, 'high is the member max');
    expect_eq($out[0]['low'], 97.0, 'low is the member min');
    expect_eq($out[0]['close'], 103.0, 'close from last member');
    expect_eq($out[0]['volume'], 150, 'volume sums');
});

test('bars are start-stamped: 15:20 belongs to the 15:20 bucket, not 15:15', function () {
    $t1515 = strtotime('2026-12-10 15:15:00');
    $t1520 = strtotime('2026-12-10 15:20:00');
    $out = MarketBar::aggregateRows([bar($t1515, 1.0, 1.0, 1.0, 1.0, 1), bar($t1520, 2.0, 2.0, 2.0, 2.0, 1)], 5);
    expect_eq(count($out), 2, 'two buckets');
    expect_eq($out[1]['time'], '2026-12-10 15:20:00', 'new bucket at boundary');
});

test('hourly folding crosses five-minute boundaries correctly', function () {
    $base = strtotime('2026-12-10 15:00:00');
    $rows = [];
    for ($i = 0; $i < 60; $i++) {
        $rows[] = bar($base + $i * 60, 100.0 + $i, 100.0 + $i, 100.0 + $i, 100.0 + $i, 1);
    }
    $out = MarketBar::aggregateRows($rows, 60);
    expect_eq(count($out), 1, 'one hourly bucket');
    expect_eq($out[0]['open'], 100.0, 'first open');
    expect_eq($out[0]['close'], 159.0, 'last close');
    expect_eq($out[0]['volume'], 60, 'volume');
});

test('daily folding groups by UTC midnight', function () {
    $day1 = strtotime('2026-12-10 00:00:00');
    $day2 = strtotime('2026-12-11 00:00:00');
    $rows = [
        bar($day1, 10.0, 12.0, 9.0, 11.0, 5),
        bar($day1 + 3600 * 23, 11.0, 15.0, 10.0, 14.0, 5),
        bar($day2, 14.0, 14.0, 13.0, 13.0, 2),
    ];
    $out = MarketBar::aggregateRows($rows, 1440);
    expect_eq(count($out), 2, 'two daily buckets');
    expect_eq($out[0]['time'], '2026-12-10 00:00:00', 'day one stamped');
    expect_eq($out[0]['high'], 15.0, 'daily high across members');
    expect_eq($out[1]['volume'], 2, 'day two volume');
});

test('partial buckets fold what exists', function () {
    $base = strtotime('2026-12-10 23:58:00'); // two minutes before the daily boundary
    $rows = [bar($base, 50.0, 51.0, 49.0, 50.5, 3), bar($base + 60, 50.5, 52.0, 50.0, 51.5, 4)];
    $out = MarketBar::aggregateRows($rows, 1440);
    expect_eq(count($out), 1, 'one partial daily bucket');
    expect_eq($out[0]['volume'], 7, 'partial volume sums');
});

test('empty input yields empty output', function () {
    expect_eq(MarketBar::aggregateRows([], 5), [], 'no rows, no buckets');
});

test('unordered input still folds by content, not arrival', function () {
    $t1 = strtotime('2026-12-10 15:15:00');
    $t2 = strtotime('2026-12-10 15:16:00');
    $out = MarketBar::aggregateRows([bar($t2, 101.0, 101.0, 101.0, 101.0, 2), bar($t1, 100.0, 100.0, 100.0, 100.0, 1)], 5);
    expect_eq(count($out), 1, 'same bucket');
    // Out-of-order member: open/close follow arrival order of the fold, but
    // the invariants that matter are high/low/volume; open/close are only
    // meaningful with chronological input (rebuildAggregates always feeds sorted).
    expect_eq($out[0]['volume'], 3, 'volume order-independent');
    expect_eq($out[0]['high'], 101.0, 'high order-independent');
});
