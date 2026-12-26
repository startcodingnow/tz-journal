<?php
declare(strict_types=1);

use App\Services\AccountPnl;

/**
 * Accounts P&L list aggregation contract tests.
 */

test('account P&L summary totals trades, wins/losses and money columns', function () {
    $summary = AccountPnl::summarize([
        [
            'is_active' => 1,
            'trades' => 3,
            'wins' => 2,
            'losses' => 1,
            'gross_pnl' => 150.50,
            'commission' => 12.00,
            'net_pnl' => 138.50,
            'packages_net' => 20.00,
        ],
        [
            'is_active' => 0,
            'trades' => 2,
            'wins' => 1,
            'losses' => 1,
            'gross_pnl' => -80.25,
            'commission' => 8.00,
            'net_pnl' => -88.25,
            'packages_net' => 0.00,
        ],
    ]);

    expect_eq($summary['accounts'], 2, 'account count');
    expect_eq($summary['active'], 1, 'active count');
    expect_eq($summary['archived'], 1, 'archived count');
    expect_eq($summary['trades'], 5, 'closed trades total');
    expect_eq($summary['wins'], 3, 'wins total');
    expect_eq($summary['losses'], 2, 'losses total');
    expect_eq($summary['win_rate'], 60.0, 'wins / closed trades');
    expect_eq($summary['gross_pnl'], 70.25, 'gross total rounded to cents');
    expect_eq($summary['commission'], 20.0, 'commission total');
    expect_eq($summary['net_pnl'], 50.25, 'net total rounded to cents');
    expect_eq($summary['packages_net'], 20.0, 'packages tracked separately');
});

test('account P&L summary with empty list has null win rate and zero totals', function () {
    $summary = AccountPnl::summarize([]);
    expect_eq($summary['accounts'], 0, 'no accounts');
    expect_eq($summary['trades'], 0, 'no trades');
    expect_null($summary['win_rate'], 'win rate undefined');
    expect_eq($summary['net_pnl'], 0.0, 'net zero');
    expect_eq($summary['packages_net'], 0.0, 'packages zero');
});

test('account P&L row win rate uses all closed trades (breakeven included)', function () {
    expect_eq(AccountPnl::winRate(['trades' => 4, 'wins' => 1]), 25.0, '1 of 4 = 25%');
    expect_eq(AccountPnl::winRate(['trades' => 3, 'wins' => 2]), 66.7, 'rounded to one decimal');
    expect_null(AccountPnl::winRate(['trades' => 0, 'wins' => 0]), 'no closed trades');
});
