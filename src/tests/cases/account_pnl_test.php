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

test('account P&L list sorts by default provider order, then account name A-Z', function () {
    $rows = [
        ['name' => 'Tradeify TDFYSL50448587804', 'provider' => 'Tradeify', 'is_active' => 0],
        ['name' => 'Lucid LFE05070080560016', 'provider' => 'Lucid', 'is_active' => 1],
        ['name' => 'Other Broker B', 'provider' => 'Apex', 'is_active' => 1],
        ['name' => 'NinjaTrader Sim101', 'provider' => 'NinjaTrader', 'is_active' => 1],
        ['name' => 'Lucid LFE05070080560008', 'provider' => 'Lucid', 'is_active' => 0],
        ['name' => 'NinjaTrader 1754122', 'provider' => 'NinjaTrader', 'is_active' => 1],
        ['name' => 'Other Broker A', 'provider' => 'Topstep', 'is_active' => 1],
    ];
    $sorted = AccountPnl::sortAccounts($rows);
    expect_eq(array_column($sorted, 'name'), [
        'NinjaTrader 1754122',
        'NinjaTrader Sim101',
        'Lucid LFE05070080560008',
        'Lucid LFE05070080560016',
        'Tradeify TDFYSL50448587804',
        'Other Broker B',
        'Other Broker A',
    ], 'provider priority, then accounts A-Z within provider');
    expect_eq(AccountPnl::providerRank('ninjatrader'), 0, 'case-insensitive provider rank');
    expect_eq(AccountPnl::providerRank('Tradeify'), 2, 'Tradeify rank');
    expect_eq(AccountPnl::providerRank('Topstep'), 3, 'unknown providers fall after known ones');

    $custom = AccountPnl::sortAccounts($rows, ['Tradeify', 'Lucid', 'NinjaTrader']);
    expect_eq(array_column($custom, 'name'), [
        'Tradeify TDFYSL50448587804',
        'Lucid LFE05070080560008',
        'Lucid LFE05070080560016',
        'NinjaTrader 1754122',
        'NinjaTrader Sim101',
        'Other Broker B',
        'Other Broker A',
    ], 'custom provider order overrides the default order');
});

test('account P&L provider order respects saved order and appends new providers', function () {
    $providers = ['Tradeify', 'Other', 'Lucid', 'NinjaTrader', 'Apex'];
    expect_eq(
        AccountPnl::providerOrder($providers),
        ['NinjaTrader', 'Lucid', 'Tradeify', 'Apex', 'Other'],
        'default order with other providers alphabetical'
    );
    expect_eq(
        AccountPnl::providerOrder($providers, ['lucid', 'Tradeify', 'NinjaTrader']),
        ['Lucid', 'Tradeify', 'NinjaTrader', 'Apex', 'Other'],
        'saved order is case-insensitive and keeps account casing'
    );
    expect_eq(
        AccountPnl::providerOrder($providers, ['Removed Provider', 'Lucid']),
        ['Lucid', 'NinjaTrader', 'Tradeify', 'Apex', 'Other'],
        'stale saved providers are ignored and remaining providers appended'
    );
});

test('account P&L provider move swaps neighbors and respects boundaries', function () {
    $order = ['NinjaTrader', 'Lucid', 'Tradeify'];
    expect_eq(
        AccountPnl::moveProvider($order, 'Lucid', 'up'),
        ['Lucid', 'NinjaTrader', 'Tradeify'],
        'move middle provider up'
    );
    expect_eq(
        AccountPnl::moveProvider($order, 'lucid', 'down'),
        ['NinjaTrader', 'Tradeify', 'Lucid'],
        'move provider down case-insensitively'
    );
    expect_eq(AccountPnl::moveProvider($order, 'NinjaTrader', 'up'), $order, 'top provider cannot move up');
    expect_eq(AccountPnl::moveProvider($order, 'Tradeify', 'down'), $order, 'bottom provider cannot move down');
    expect_eq(AccountPnl::moveProvider($order, 'Missing', 'up'), $order, 'unknown provider ignored');
});

test('prop evaluation pass threshold: exact target passes, below/disabled does not', function () {
    expect_true(\App\Services\PropEvaluation::isPassed(3000.0, 3000.0), 'exact target passes');
    expect_true(\App\Services\PropEvaluation::isPassed(3000.01, 3000.0), 'above target passes');
    expect_true(\App\Services\PropEvaluation::isPassed(2400.0, 2400.0), 'works for other targets');
    expect_false(\App\Services\PropEvaluation::isPassed(2999.99, 3000.0), 'below target does not pass');
    expect_false(\App\Services\PropEvaluation::isPassed(5000.0, null), 'no target disables automation');
    expect_false(\App\Services\PropEvaluation::isPassed(5000.0, 0.0), 'zero target disabled');
});
