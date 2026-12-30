<?php
declare(strict_types=1);

use App\Services\AccountPnl;
use App\Services\TableColumnLayout;

/**
 * Pure column-layout contract tests for reusable table preferences.
 */

test('accounts P&L default column order matches requested sequence', function () {
    expect_eq(array_keys(AccountPnl::columns()), [
        'account',
        'provider',
        'broker_account',
        'gross_pnl',
        'net_pnl',
        'packages_pnl',
        'win_rate',
        'w_l',
        'closed',
        'min_balance',
        'dll',
        'commissions',
    ], 'default column order');
    $layout = TableColumnLayout::normalize(null, array_keys(AccountPnl::columns()), 'account');
    expect_eq(count($layout), 12, 'all columns shown by default');
    expect_true($layout[0]['visible'], 'first column visible');
    expect_eq($layout[0]['key'], 'account', 'account first');
});

test('table column layout preserves saved order/visibility and appends new columns', function () {
    $layout = TableColumnLayout::normalize([
        ['key' => 'net_pnl', 'visible' => true],
        ['key' => 'account', 'visible' => false],
        ['key' => 'provider', 'visible' => false],
        ['key' => 'unknown', 'visible' => true],
        ['key' => 'net_pnl', 'visible' => false],
        ['key' => 'gross_pnl', 'visible' => true],
    ], ['account', 'provider', 'broker_account', 'gross_pnl', 'net_pnl'], 'account');

    expect_eq(array_column($layout, 'key'), [
        'account',
        'net_pnl',
        'provider',
        'gross_pnl',
        'broker_account',
    ], 'account forced first; saved order; missing columns appended; unknown/dup ignored');
    expect_true($layout[0]['visible'], 'account forced visible');
    expect_false($layout[2]['visible'], 'provider hidden preserved');
    expect_true($layout[4]['visible'], 'new column appended visible');
});

test('table column layout handles invalid saved value', function () {
    $layout = TableColumnLayout::normalize('garbage', ['account', 'provider'], 'account');
    expect_eq(array_column($layout, 'key'), ['account', 'provider'], 'falls back to defaults');
    expect_true($layout[0]['visible'] && $layout[1]['visible'], 'all visible');
});
