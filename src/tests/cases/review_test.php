<?php
declare(strict_types=1);

use App\Services\LeadTimeline;
use App\Services\TradeReview;

/**
 * Lead-account timeline and Trade Review ranking contract tests.
 */

test('lead timeline derives inclusive end dates and clips to ET date range', function () {
    $entries = [
        ['account_id' => 11, 'account_name' => 'Old Lead', 'effective_from' => '2026-03-30'],
        ['account_id' => 22, 'account_name' => 'Mid Lead', 'effective_from' => '2026-05-27'],
        ['account_id' => 33, 'account_name' => 'Current Lead', 'effective_from' => '2026-12-04'],
    ];
    $decorated = LeadTimeline::decorate($entries);
    expect_eq($decorated[0]['effective_to'], '2026-05-26', 'first ends day before next');
    expect_eq($decorated[1]['effective_to'], '2026-12-03', 'second ends day before next');
    expect_null($decorated[2]['effective_to'], 'latest entry stays current');

    $current = LeadTimeline::current($decorated);
    expect_eq($current['account_id'], 33, 'latest entry is current lead');

    $clip = LeadTimeline::clip($decorated, '2026-05-25', '2026-06-02', '2026-12-31');
    expect_eq(count($clip), 2, 'two lead periods overlap the range');
    expect_eq($clip[0]['account_id'], 11, 'old lead covers its clipped tail');
    expect_eq($clip[0]['from'], '2026-05-25', 'clipped start');
    expect_eq($clip[0]['to'], '2026-05-26', 'clipped end at period boundary');
    expect_eq($clip[1]['account_id'], 22, 'next lead covers the rest');
    expect_eq($clip[1]['from'], '2026-05-27', 'next period starts at effective date');
    expect_eq($clip[1]['to'], '2026-06-02', 'clipped to selected end');

    $openEnded = LeadTimeline::clip($decorated, '', '', '2026-12-31');
    expect_eq(count($openEnded), 3, 'all-time includes every period');
    expect_eq($openEnded[2]['to'], '2026-12-31', 'open current period capped at today');
    expect_eq(LeadTimeline::clip($decorated, '2026-01-01', '2026-01-31', '2026-12-31'), [], 'range before history is uncovered');
});

test('trade review summary and best/worst ranking', function () {
    $trades = [
        ['id' => 1, 'net_pnl' => '120.50', 'gross_pnl' => '125.00', 'commission' => '4.50', 'entry_at' => '2026-12-01 14:00:00', 'exit_at' => '2026-12-01 14:05:00'],
        ['id' => 2, 'net_pnl' => '-80.00', 'gross_pnl' => '-75.00', 'commission' => '5.00', 'entry_at' => '2026-12-01 14:10:00', 'exit_at' => '2026-12-01 14:10:30'],
        ['id' => 3, 'net_pnl' => '20.00', 'gross_pnl' => '22.00', 'commission' => '2.00', 'entry_at' => '2026-12-02 15:00:00', 'exit_at' => '2026-12-02 15:01:00'],
        ['id' => 4, 'net_pnl' => '-250.25', 'gross_pnl' => '-245.00', 'commission' => '5.25', 'entry_at' => '2026-12-03 16:00:00', 'exit_at' => '2026-12-03 16:02:00'],
        ['id' => 5, 'net_pnl' => '60.00', 'gross_pnl' => '62.00', 'commission' => '2.00', 'entry_at' => '2026-12-04 17:00:00', 'exit_at' => '2026-12-04 17:00:45'],
    ];
    $result = TradeReview::analyze($trades, 2);
    $s = $result['summary'];
    expect_eq($s['trades'], 5, 'trade count');
    expect_eq($s['wins'], 3, 'wins');
    expect_eq($s['losses'], 2, 'losses');
    expect_eq($s['win_rate'], 60.0, 'win rate');
    expect_eq($s['net_pnl'], -129.75, 'net sum rounded');
    expect_eq($s['gross_pnl'], -111.0, 'gross sum');
    expect_eq($s['commission'], 18.75, 'commission sum');
    expect_eq($s['avg_win'], 66.83, 'average win');
    expect_eq($s['avg_loss'], -165.13, 'average loss');
    expect_eq($s['best_trade']['id'], 1, 'best trade id');
    expect_eq($s['worst_trade']['id'], 4, 'worst trade id');
    expect_eq(array_column($result['best'], 'id'), [1, 5], 'top 2 descending by net');
    expect_eq(array_column($result['worst'], 'id'), [4, 2], 'bottom 2 ascending by net');
    expect_eq($result['best'][0]['duration_seconds'], 300, 'duration computed in seconds');

    $all = TradeReview::analyze($trades, 0);
    expect_eq(count($all['best']), 5, 'limit 0 returns all best rows');
    expect_eq(count($all['worst']), 5, 'limit 0 returns all worst rows');
    expect_eq(array_column($all['best'], 'id'), [1, 5, 3, 2, 4], 'full descending order');
    expect_eq(array_column($all['worst'], 'id'), [4, 2, 3, 5, 1], 'full ascending order');
});

test('trade review handles empty trades', function () {
    $result = TradeReview::analyze([], 10);
    expect_eq($result['summary']['trades'], 0, 'zero count');
    expect_null($result['summary']['win_rate'], 'no win rate');
    expect_null($result['summary']['best_trade'], 'no best trade');
    expect_eq($result['best'], [], 'no best rows');
    expect_eq($result['worst'], [], 'no worst rows');
});
