<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Account;
use App\Models\AccountProviderOrder;
use App\Models\Trade;
use App\Services\AccountPnl;

class DashboardController
{
    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        // Multi-account selection: checkboxes in the filter bar. None = all
        // accounts. A legacy single account_id is still honored (old links).
        $allowedIds = array_map(static fn ($a): int => (int)$a['id'], Account::forUser($userId));
        $accountSel = account_selection($allowedIds);

        // Active-accounts toggle: default ON — "All accounts" aggregates exclude
        // archived accounts. Unchecking includes them everywhere on this page.
        $activeOnly = (string)($_GET['active'] ?? '1') !== '0';

        // Optional ET date range (realized / exit dates), quick presets and
        // session memory. Empty = all-time.
        $et = new \DateTimeZone('America/New_York');
        $utc = new \DateTimeZone('UTC');
        $todayEt = (new \DateTimeImmutable('now', $et))->format('Y-m-d');
        $presetLabels = ['today' => 'Today', '7d' => '7D', '30d' => '30D', 'mtd' => 'MTD', 'ytd' => 'YTD', 'all' => 'All'];
        $presetParam = (string)($_GET['preset'] ?? '');
        $explicitDates = isset($_GET['from']) || isset($_GET['to']);
        $remembered = isset($_SESSION['dashboard_filter']) && is_array($_SESSION['dashboard_filter'])
            ? $_SESSION['dashboard_filter']
            : null;
        $from = '';
        $to = '';
        $activePreset = 'all';
        if ($presetParam !== '' && isset($presetLabels[$presetParam])) {
            $activePreset = $presetParam;
            $bounds = dashboard_preset_bounds($presetParam, $todayEt);
            if ($bounds !== null) {
                [$from, $to] = $bounds;
            }
            $_SESSION['dashboard_filter'] = ['preset' => $presetParam, 'from' => $from, 'to' => $to];
        } elseif ($explicitDates) {
            $from = valid_ymd((string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : '';
            $to = valid_ymd((string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : '';
            if ($from !== '' && $to !== '' && strcmp($from, $to) > 0) {
                [$from, $to] = [$to, $from];
                flash('error', 'The start date was after the end date — the range was swapped.');
            }
            $activePreset = ($from === '' && $to === '') ? 'all' : 'custom';
            $_SESSION['dashboard_filter'] = ['preset' => 'custom', 'from' => $from, 'to' => $to];
        } elseif ($remembered !== null) {
            $savedPreset = (string)($remembered['preset'] ?? 'all');
            if ($savedPreset !== 'custom' && isset($presetLabels[$savedPreset])) {
                $activePreset = $savedPreset;
                $bounds = dashboard_preset_bounds($savedPreset, $todayEt);
                if ($bounds !== null) {
                    [$from, $to] = $bounds;
                }
            } else {
                $from = valid_ymd((string)($remembered['from'] ?? '')) ? (string)$remembered['from'] : '';
                $to = valid_ymd((string)($remembered['to'] ?? '')) ? (string)$remembered['to'] : '';
                $activePreset = ($from === '' && $to === '') ? 'all' : 'custom';
            }
        }

        $startUtc = null;
        $endUtc = null;
        if ($from !== '') {
            $bounds = et_day_bounds_utc($from);
            $startUtc = $bounds !== null ? $bounds[0] : null;
        }
        if ($to !== '') {
            $bounds = et_day_bounds_utc($to);
            $endUtc = $bounds !== null ? $bounds[1] : null;
        }

        $stats = Trade::statsFor($userId, $accountSel, $startUtc, $endUtc, $activeOnly);
        $openCount = Trade::openCount($userId, $accountSel, $activeOnly);
        $recent = Trade::recent($userId, 8, $accountSel, $activeOnly);
        $closed = Trade::closedForCharts($userId, $accountSel, $startUtc, $endUtc, $activeOnly);

        // Aggregate by ET day (realized), ET weekday/hour (by entry time).
        $byDay = [];
        $byWeekday = array_fill(0, 7, 0.0);
        $byHour = array_fill(0, 24, 0.0);

        foreach ($closed as $t) {
            $net = (float)$t['net_pnl'];
            $exit = new \DateTimeImmutable($t['exit_at'], new \DateTimeZone('UTC'));
            $entry = new \DateTimeImmutable($t['entry_at'], new \DateTimeZone('UTC'));

            $dayKey = $exit->setTimezone($et)->format('Y-m-d');
            $byDay[$dayKey] = round(($byDay[$dayKey] ?? 0.0) + $net, 2);

            $entryEt = $entry->setTimezone($et);
            $byWeekday[(int)$entryEt->format('w')] = round($byWeekday[(int)$entryEt->format('w')] + $net, 2);
            $byHour[(int)$entryEt->format('G')] = round($byHour[(int)$entryEt->format('G')] + $net, 2);
        }
        ksort($byDay);

        // Day-level stats (for the Day win % tile) and the win/loss ratio.
        $tradingDays = count($byDay);
        $greenDays = 0;
        $redDays = 0;
        foreach ($byDay as $dayNet) {
            if ($dayNet > 0) {
                $greenDays++;
            } elseif ($dayNet < 0) {
                $redDays++;
            }
        }
        $stats['day_win_pct'] = $tradingDays > 0 ? round($greenDays / $tradingDays * 100, 1) : null;
        $stats['win_loss_ratio'] = ($stats['avg_win'] !== null && $stats['avg_loss'] !== null && (float)$stats['avg_loss'] < 0)
            ? round((float)$stats['avg_win'] / abs((float)$stats['avg_loss']), 2)
            : null;

        // Equity curve: cumulative net by realized day, plus drawdown from the peak.
        $equityLabels = [];
        $equityValues = [];
        $ddLabels = [];
        $ddValues = [];
        $cum = 0.0;
        $peak = 0.0;
        $maxDrawdown = 0.0;
        $currentDrawdown = 0.0;
        foreach ($byDay as $day => $net) {
            $cum = round($cum + $net, 2);
            $label = (new \DateTimeImmutable($day))->format('M j');
            $equityLabels[] = $label;
            $equityValues[] = $cum;

            if ($cum > $peak) {
                $peak = $cum;
            }
            $dd = round($cum - $peak, 2);
            if ($dd < $maxDrawdown) {
                $maxDrawdown = $dd;
            }
            $currentDrawdown = $dd;
            $ddLabels[] = $label;
            $ddValues[] = $dd;
        }

        // Streaks over closed trades in exit order.
        $longestWin = 0;
        $longestLoss = 0;
        $curWin = 0;
        $curLoss = 0;
        $lastSign = 0; // 1 win, -1 loss, 0 flat
        foreach ($closed as $t) {
            $net = (float)$t['net_pnl'];
            if ($net > 0) {
                $curWin++;
                $curLoss = 0;
                $longestWin = max($longestWin, $curWin);
                $lastSign = 1;
            } elseif ($net < 0) {
                $curLoss++;
                $curWin = 0;
                $longestLoss = max($longestLoss, $curLoss);
                $lastSign = -1;
            }
        }
        $currentStreak = $lastSign === 1 ? $curWin : ($lastSign === -1 ? -$curLoss : 0);

        $hourLabels = [];
        for ($h = 0; $h < 24; $h++) {
            $hourLabels[] = $h === 0 ? '12 AM' : ($h < 12 ? $h . ' AM' : ($h === 12 ? '12 PM' : ($h - 12) . ' PM'));
        }

        $chart = [
            'equity' => ['labels' => $equityLabels, 'values' => $equityValues],
            'drawdown' => ['labels' => $ddLabels, 'values' => $ddValues],
            'daily' => ['labels' => array_map(static fn (string $d): string => (new \DateTimeImmutable($d))->format('M j'), array_keys($byDay)), 'values' => array_values($byDay)],
            'weekday' => ['labels' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], 'values' => $byWeekday],
            'hours' => ['labels' => $hourLabels, 'values' => $byHour],
        ];

        // Today and month-to-date windows in ET (reused by the prop limits).
        $etNow = new \DateTimeImmutable('now', $et);
        $todayStartUtc = (new \DateTimeImmutable($etNow->format('Y-m-d') . ' 00:00:00', $et))->setTimezone($utc)->format('Y-m-d H:i:s');
        $todayEndUtc = (new \DateTimeImmutable($etNow->format('Y-m-d') . ' 23:59:59', $et))->setTimezone($utc)->format('Y-m-d H:i:s');
        $monthStartUtc = (new \DateTimeImmutable($etNow->format('Y-m-01') . ' 00:00:00', $et))->setTimezone($utc)->format('Y-m-d H:i:s');
        $monthEndUtc = (new \DateTimeImmutable($etNow->format('Y-m-') . $etNow->format('t') . ' 23:59:59', $et))->setTimezone($utc)->format('Y-m-d H:i:s');

        $today = Trade::closedSummaryBetweenUTC($userId, $accountSel, $todayStartUtc, $todayEndUtc, $activeOnly);
        $monthToDate = Trade::closedSummaryBetweenUTC($userId, $accountSel, $monthStartUtc, $monthEndUtc, $activeOnly);

        // Today-by-account overview (active/archived and selected-account aware).
        $todayByAccount = [];
        $todayByAccountTotals = ['trades' => 0, 'gross_pnl' => 0.0, 'commission' => 0.0, 'net_pnl' => 0.0];
        $todaySummary = Trade::summaryByAccountBetweenUTC($userId, $todayStartUtc, $todayEndUtc, $accountSel, $activeOnly);
        $overviewAccounts = Account::forUser($userId, !$activeOnly);
        if ($accountSel) {
            $overviewAccounts = array_values(array_filter(
                $overviewAccounts,
                static fn (array $a): bool => in_array((int)$a['id'], $accountSel, true)
            ));
        }
        $providerOrder = AccountPnl::providerOrder(
            Account::providersForUser($userId),
            AccountProviderOrder::forUser($userId)
        );
        $overviewAccounts = AccountPnl::sortAccounts($overviewAccounts, $providerOrder);
        foreach ($overviewAccounts as $a) {
            $s = $todaySummary[(int)$a['id']] ?? ['trades' => 0, 'gross_pnl' => 0.0, 'commission' => 0.0, 'net_pnl' => 0.0];
            $todayByAccount[] = array_merge($a, $s);
            $todayByAccountTotals['trades'] += $s['trades'];
            $todayByAccountTotals['gross_pnl'] = round($todayByAccountTotals['gross_pnl'] + $s['gross_pnl'], 2);
            $todayByAccountTotals['commission'] = round($todayByAccountTotals['commission'] + $s['commission'], 2);
            $todayByAccountTotals['net_pnl'] = round($todayByAccountTotals['net_pnl'] + $s['net_pnl'], 2);
        }

        // Prop daily loss limits: realized net per account for today (ET).
        $limitRows = [];
        $limitAccounts = Account::withDailyLimits($userId, $accountSel);
        if ($limitAccounts) {
            $todayNet = Trade::netByAccountBetweenUTC($userId, $todayStartUtc, $todayEndUtc);
            foreach ($limitAccounts as $la) {
                $limit = (float)$la['daily_loss_limit'];
                $net = $todayNet[(int)$la['id']] ?? 0.0;
                $usedPct = ($net < 0 && $limit > 0) ? min(round(abs($net) / $limit * 100, 1), 100) : 0.0;
                $limitRows[] = [
                    'name' => $la['name'],
                    'limit' => $limit,
                    'minimum_balance' => $la['minimum_balance'] !== null ? (float)$la['minimum_balance'] : null,
                    'today_net' => $net,
                    'used_pct' => $usedPct,
                    'breached' => $limit > 0 && $net <= -$limit,
                ];
            }
        }

        // Long vs short net, average hold time, derived tile values.
        $bySide = Trade::netBySide($userId, $accountSel, $activeOnly);

        $holdSum = 0;
        $holdCount = 0;
        foreach ($closed as $t) {
            $entryTs = strtotime((string)$t['entry_at']);
            $exitTs = strtotime((string)$t['exit_at']);
            if ($entryTs !== false && $exitTs !== false && $exitTs >= $entryTs) {
                $holdSum += $exitTs - $entryTs;
                $holdCount++;
            }
        }
        $avgHoldSeconds = $holdCount > 0 ? (int)round($holdSum / $holdCount) : null;

        $recoveryFactor = $maxDrawdown < 0
            ? round((float)$stats['net_pnl'] / abs($maxDrawdown), 2)
            : null;
        $commissionDrag = ((float)$stats['gross_profit'] > 0)
            ? round((float)$stats['commission'] / (float)$stats['gross_profit'] * 100, 1)
            : null;

        // Account value & trading return (needs configured starting balances).
        $startingSum = Account::startingBalanceSum($userId, $accountSel);
        $transferNet = \App\Models\AccountTransfer::netSum($userId, $accountSel);
        $accountValue = $startingSum + (float)$stats['net_pnl'] + $transferNet;
        $pnlPct = $startingSum > 0
            ? round((float)$stats['net_pnl'] / $startingSum * 100, 1)
            : null;

        // Time-weighted return: daily realized P&L by ET date, flow-linked chain.
        $dailyPnl = [];
        foreach ($closed as $t) {
            $day = (new \DateTimeImmutable($t['exit_at'], new \DateTimeZone('UTC')))->setTimezone($et)->format('Y-m-d');
            $dailyPnl[$day] = round(($dailyPnl[$day] ?? 0.0) + (float)$t['net_pnl'], 2);
        }
        $twrResult = \App\Services\Twr::compute(
            $startingSum,
            Account::earliestFundedAt($userId, $accountSel),
            $dailyPnl,
            \App\Models\AccountTransfer::rowsFor($userId, $accountSel)
        );

        view('dashboard/index', [
            'stats' => $stats,
            'openCount' => $openCount,
            'recent' => $recent,
            'accounts' => Account::forUser($userId, !$activeOnly),
            'accountSel' => $accountSel,
            'activeOnly' => $activeOnly,
            'hasTrades' => count($closed) > 0,
            'chart' => $chart,
            'currentStreak' => $currentStreak,
            'longestWin' => $longestWin,
            'longestLoss' => $longestLoss,
            'maxDrawdown' => $maxDrawdown,
            'currentDrawdown' => $currentDrawdown,
            'limitRows' => $limitRows,
            'tradingDays' => $tradingDays,
            'greenDays' => $greenDays,
            'redDays' => $redDays,
            'today' => $today,
            'monthToDate' => $monthToDate,
            'todayEt' => $todayEt,
            'todayByAccount' => $todayByAccount,
            'todayByAccountTotals' => $todayByAccountTotals,
            'bySide' => $bySide,
            'avgHoldSeconds' => $avgHoldSeconds,
            'recoveryFactor' => $recoveryFactor,
            'commissionDrag' => $commissionDrag,
            'startingSum' => $startingSum,
            'transferNet' => $transferNet,
            'accountValue' => $accountValue,
            'pnlPct' => $pnlPct,
            'twr' => $twrResult,
            'from' => $from,
            'to' => $to,
            'activePreset' => $activePreset,
            'presetLabels' => $presetLabels,
        ]);
    }
}
