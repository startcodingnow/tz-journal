<?php
declare(strict_types=1);

/**
 * TWR (time-weighted return) contract tests. The engine is a pure function —
 * these lock in every documented convention from the class header.
 */

use App\Services\Twr;

test('no trades at all: 0% with one open segment', function () {
    $r = Twr::compute(1000.0, '2026-01-01', [], []);
    expect_close($r['twr_pct'], 0.0, 'twr');
    expect_eq($r['segments'], 1, 'segments');
    expect_true($r['chain_open'], 'chain open');
    expect_close($r['naive_pct'], 0.0, 'naive');
});

test('single winning period: +10%', function () {
    $r = Twr::compute(1000.0, '2026-01-01', ['2026-01-05' => 100.0], []);
    expect_close($r['twr_pct'], 10.0, 'twr');
    expect_eq($r['segments'], 1, 'segments');
});

test('multiple days chain multiplicatively, not additively', function () {
    // +10% then +10%: TWR = 1.1 * 1.1 - 1 = 21%
    $r = Twr::compute(1000.0, '2026-01-01', ['2026-01-05' => 100.0, '2026-01-06' => 110.0], []);
    expect_close($r['twr_pct'], 21.0, 'twr');
});

test('deposit splits segments: flow excluded from return', function () {
    // 1000 -> +100 (10%), deposit 1000 (value 2100), then +100 (4.7619%)
    // TWR = 1.1 * 1.047619 - 1 = 15.238% (naive would say 20% on 1000)
    $r = Twr::compute(1000.0, '2026-01-01',
        ['2026-01-05' => 100.0, '2026-01-10' => 100.0],
        [['transfer_date' => '2026-01-06', 'direction' => 'deposit', 'amount' => 1000.0]]
    );
    expect_close($r['twr_pct'], 15.24, 'twr');
    expect_eq($r['segments'], 2, 'segments');
    expect_close($r['naive_pct'], 20.0, 'naive still on starting balance');
});

test('withdrawal splits segments the same way', function () {
    // 1000 -> +100 (10%), withdraw 500 (value 600), then +60 (10%)
    // TWR = 1.1 * 1.1 - 1 = 21%
    $r = Twr::compute(1000.0, '2026-01-01',
        ['2026-01-05' => 100.0, '2026-01-10' => 60.0],
        [['transfer_date' => '2026-01-06', 'direction' => 'withdrawal', 'amount' => 500.0]]
    );
    expect_close($r['twr_pct'], 21.0, 'twr');
    expect_eq($r['segments'], 2, 'segments');
});

test('flows apply END of day: same-day trades belong to the pre-flow segment', function () {
    // Trade realized ON the deposit date: the +100 is measured on 1000 (10%),
    // not on the post-deposit 2000.
    $r = Twr::compute(1000.0, '2026-01-01',
        ['2026-01-06' => 100.0],
        [['transfer_date' => '2026-01-06', 'direction' => 'deposit', 'amount' => 1000.0]]
    );
    expect_close($r['twr_pct'], 10.0, 'twr');
    expect_eq($r['segments'], 2, 'segments');
});

test('same-day flows net: +500 and -300 on one date = +200', function () {
    $r = Twr::compute(1000.0, '2026-01-01',
        ['2026-01-06' => 100.0],
        [
            ['transfer_date' => '2026-01-06', 'direction' => 'deposit', 'amount' => 500.0],
            ['transfer_date' => '2026-01-06', 'direction' => 'withdrawal', 'amount' => 300.0],
        ]
    );
    // One flow date -> one split; value after flow = 1000+100+200 = 1300, no further trades.
    expect_eq($r['segments'], 2, 'segments');
    expect_close($r['twr_pct'], 10.0, 'twr: net flow never distorts the return');
});

test('full withdrawal breaks the chain; re-funding starts a fresh run', function () {
    // 1000 -> -1000 (account wiped) -> chain break; re-fund 2000 -> +100 fresh run (5%).
    $r = Twr::compute(1000.0, '2026-01-01',
        ['2026-01-05' => -1000.0, '2026-01-10' => 100.0],
        [
            ['transfer_date' => '2026-01-06', 'direction' => 'withdrawal', 'amount' => 0.0],
            ['transfer_date' => '2026-01-08', 'direction' => 'deposit', 'amount' => 2000.0],
        ]
    );
    expect_eq($r['segments'], 1, 'only the fresh chain counts');
    expect_close($r['twr_pct'], 5.0, 'fresh run on the re-funded base');
    expect_true($r['chain_open'], 'chain open after re-funding');
});

test('pre-funding P&L rolls into the initial value, not into returns', function () {
    // Days 1-2 predate the funding date: +50 +50 become initial capital 1100;
    // day 4 earns 100 => 100/1100 = 9.09%
    $r = Twr::compute(1000.0, '2026-01-03',
        ['2026-01-01' => 50.0, '2026-01-02' => 50.0, '2026-01-04' => 100.0],
        []
    );
    expect_close($r['twr_pct'], 9.09, 'twr on rolled-in base');
    expect_eq($r['segments'], 1, 'segments');
});

test('starting balance must be positive', function () {
    expect_null(Twr::compute(0.0, '2026-01-01', [], []), 'zero start');
    expect_null(Twr::compute(-5.0, '2026-01-01', [], []), 'negative start');
});
