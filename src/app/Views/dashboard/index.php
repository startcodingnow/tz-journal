<?php
$title = 'Dashboard';
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Dashboard</h1>
    <form method="get" action="<?= url('/') ?>" class="toolbar" style="margin: 0;">
        <div class="acct-dd-holder" style="margin-bottom: 0;">
            <?php require __DIR__ . '/../partials/account_filter.php'; ?>
        </div>
        <div class="field quick-ranges" style="margin-bottom: 0;">
            <span>Quick range (ET realized)</span>
            <div class="quick-range-btns">
                <?php foreach (($presetLabels ?? []) as $key => $label): ?>
                    <button type="submit" name="preset" value="<?= e($key) ?>"
                            class="btn btn-sm<?= ($activePreset ?? '') === $key ? ' btn-primary' : '' ?>"><?= e($label) ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <label class="field" style="margin-bottom: 0; min-width: 130px;">
            <span>From (ET)</span>
            <input type="date" name="from" value="<?= e($from) ?>">
        </label>
        <label class="field" style="margin-bottom: 0; min-width: 130px;">
            <span>To (ET)</span>
            <input type="date" name="to" value="<?= e($to) ?>">
        </label>
        <label class="field" style="margin-bottom: 0;">
            <span>Only active accounts <?= info_tip('When checked, &ldquo;All accounts&rdquo; totals exclude archived accounts and the dropdown lists only active ones. Uncheck to include everything.', 'below') ?></span>
            <span style="display: inline-flex; align-items: center; gap: 8px; padding-top: 7px;">
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" <?= $activeOnly ? 'checked' : '' ?> style="width: auto;">
                <span class="muted small">include archived when unchecked</span>
            </span>
        </label>
        <button type="submit" class="btn btn-primary" style="height: 37px;">Apply</button>
        <?php if ($from !== '' || $to !== '' || !$activeOnly || $accountSel): ?>
            <a class="btn" href="<?= url('/?accounts[]=0&preset=all') ?>" style="height: 37px;">Clear</a>
        <?php endif; ?>
    </form>
</div>

<?php if ($from !== '' || $to !== ''): ?>
<div class="notice">
    Filtered: <?= $from !== '' ? 'from <strong>' . e($from) . '</strong>' : '' ?>
    <?= $to !== '' ? ' to <strong>' . e($to) . '</strong>' : '' ?> (ET realized) &mdash;
    <a href="<?= url('/?preset=all') ?>">show all trades</a>
</div>
<?php endif; ?>

<div class="band-label">Performance</div>
<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Net P&amp;L <?= info_tip('Total net result across all closed trades, after commissions.') ?></span>
        <span class="stat-value <?= pnl_class((float)$stats['net_pnl']) ?>"><?= fmt_money($stats['net_pnl']) ?></span>
        <span class="stat-sub"><?= (int)$stats['trades'] ?> closed trades</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Today <?= info_tip('Net result of trades realized today in New York time.') ?></span>
        <span class="stat-value <?= pnl_class((float)$today['net']) ?>"><?= fmt_money($today['net']) ?></span>
        <span class="stat-sub"><?= (int)$today['trades'] ?> realized today (ET)</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Month to date <?= info_tip('Net result of trades realized in the current calendar month (ET).') ?></span>
        <span class="stat-value <?= pnl_class((float)$monthToDate['net']) ?>"><?= fmt_money($monthToDate['net']) ?></span>
        <span class="stat-sub"><?= (int)$monthToDate['trades'] ?> this month</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Account value <?= info_tip('Starting balance plus realized net P&L plus deposits minus withdrawals — realized trades only, open positions are not marked to market.') ?></span>
        <span class="stat-value <?= $startingSum > 0 ? pnl_class($accountValue) : 'flat' ?>">
            <?= $startingSum > 0 ? fmt_money($accountValue) : '&mdash;' ?>
        </span>
        <span class="stat-sub">
            <?= $startingSum > 0
                ? 'starting ' . fmt_money($startingSum) . ($transferNet != 0.0 ? ' + transfers ' . fmt_money($transferNet) : '')
                : 'set a starting balance under Accounts' ?>
        </span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Return % (TWR) <?= info_tip('Time-weighted return: the account\'s life is split at every deposit and withdrawal, each stretch is measured against the money actually at work, and the results are chained together. Cash flows never distort this number — it reflects trading only. Based on realized trades; flows apply at end of day.') ?></span>
        <span class="stat-value <?= $twr !== null ? pnl_class((float)$twr['twr_pct']) : 'flat' ?>">
            <?= $twr !== null ? e($twr['twr_pct']) . '%' : '&mdash;' ?>
        </span>
        <span class="stat-sub">
            <?= $twr !== null && $twr['naive_pct'] !== null
                ? 'simple net &divide; starting: ' . e($twr['naive_pct']) . '%'
                : 'set a starting balance under Accounts' ?>
        </span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Win rate % <?= info_tip('Share of closed trades that ended in profit.') ?></span>
        <span class="stat-value"><?= $stats['win_rate'] !== null ? e($stats['win_rate']) . '%' : '&mdash;' ?></span>
        <span class="stat-sub"><?= (int)$stats['wins'] ?>W / <?= (int)$stats['losses'] ?>L</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Day win % <?= info_tip('Share of trading days (with at least one closed trade) that ended net positive.') ?></span>
        <span class="stat-value"><?= $stats['day_win_pct'] !== null ? e($stats['day_win_pct']) . '%' : '&mdash;' ?></span>
        <span class="stat-sub"><?= (int)$greenDays ?> of <?= (int)$tradingDays ?> days green</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Days traded</span>
        <span class="stat-value"><?= (int)$tradingDays ?></span>
        <span class="stat-sub">with at least one closed trade</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Green days</span>
        <span class="stat-value pos"><?= (int)$greenDays ?></span>
        <span class="stat-sub">daily net &gt; 0</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Red days</span>
        <span class="stat-value neg"><?= (int)$redDays ?></span>
        <span class="stat-sub">daily net &lt; 0</span>
    </div>
</div>

<section class="card" id="today-by-account" style="margin-bottom: 18px;">
    <div class="card-head">
        <h2>Today by account &mdash; <?= e($todayEt) ?> (ET)</h2>
        <div class="card-actions">
            <?php if ($accountSel): ?><span class="muted small">filtered to selected account(s)</span><?php endif; ?>
            <a class="btn btn-sm" href="<?= e(url('/accounts/pnl?preset=today' . (!$activeOnly ? '&active=0' : ''))) ?>">Accounts P&amp;L &mdash; Today</a>
        </div>
    </div>
    <?php if (!empty($todayByAccount)): ?>
        <div class="table-scroll">
            <table class="table accounts-pnl-table">
                <thead>
                <tr>
                    <th>Account</th>
                    <th>Provider</th>
                    <th class="num">Closed</th>
                    <th class="num">Gross P&amp;L</th>
                    <th class="num">Commissions</th>
                    <th class="num">Net P&amp;L</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($todayByAccount as $row): ?>
                    <tr class="<?= (int)$row['is_active'] === 0 ? 'row-archived' : '' ?>">
                        <td>
                            <a class="acct-name" href="<?= e(url('/accounts/' . rawurlencode((string)$row['provider']) . ((int)$row['is_active'] === 0 ? '?archived=1' : ''))) ?>"><?= e($row['name']) ?></a>
                            <?php if ((int)$row['is_active'] === 0): ?><span class="chip chip-archived">archived</span><?php endif; ?>
                        </td>
                        <td><?= e($row['provider']) ?></td>
                        <td class="num"><?= (int)$row['trades'] ?></td>
                        <td class="num <?= pnl_class((float)$row['gross_pnl']) ?>"><?= fmt_money($row['gross_pnl']) ?></td>
                        <td class="num"><?= fmt_money($row['commission']) ?></td>
                        <td class="num <?= pnl_class((float)$row['net_pnl']) ?>"><strong><?= fmt_money($row['net_pnl']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr>
                    <td colspan="2">Total &mdash; <?= count($todayByAccount) ?> account<?= count($todayByAccount) === 1 ? '' : 's' ?></td>
                    <td class="num"><?= (int)$todayByAccountTotals['trades'] ?></td>
                    <td class="num <?= pnl_class((float)$todayByAccountTotals['gross_pnl']) ?>"><?= fmt_money($todayByAccountTotals['gross_pnl']) ?></td>
                    <td class="num"><?= fmt_money($todayByAccountTotals['commission']) ?></td>
                    <td class="num <?= pnl_class((float)$todayByAccountTotals['net_pnl']) ?>"><strong><?= fmt_money($todayByAccountTotals['net_pnl']) ?></strong></td>
                </tr>
                </tfoot>
            </table>
        </div>
        <div class="card-body muted small" style="padding-top: 10px; padding-bottom: 10px;">
            Realized closed trades today (ET) &middot; open positions excluded &middot; net is after commissions.
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">No accounts match the current dashboard filters.</div>
    <?php endif; ?>
</section>

<div class="band-label">Trade quality</div>
<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Profit factor <?= info_tip('Gross profit divided by gross losses — above 1.0 means your wins outweigh your losses.') ?></span>
        <span class="stat-value"><?= $stats['profit_factor'] !== null ? e($stats['profit_factor']) : ($stats['gross_profit'] > 0 ? '&infin;' : '&mdash;') ?></span>
        <span class="stat-sub">gross win &divide; gross loss</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Expectancy <?= info_tip('Average net result per closed trade — what one trade is worth to you on average.') ?></span>
        <span class="stat-value <?= pnl_class((float)$stats['net_pnl'] / max(1, (int)$stats['trades'])) ?>">
            <?= (int)$stats['trades'] > 0 ? fmt_money($stats['net_pnl'] / (int)$stats['trades']) : '&mdash;' ?>
        </span>
        <span class="stat-sub">net per trade</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Avg win / loss <?= info_tip('Average profit on all winning trades vs average loss on all losing trades.') ?></span>
        <span class="stat-value">
            <?php if ($stats['avg_win'] !== null || $stats['avg_loss'] !== null): ?>
                <span class="pos"><?= $stats['avg_win'] !== null ? fmt_money($stats['avg_win']) : '&mdash;' ?></span>
                <span class="muted"> / </span>
                <span class="neg"><?= $stats['avg_loss'] !== null ? fmt_money($stats['avg_loss']) : '&mdash;' ?></span>
            <?php else: ?>&mdash;<?php endif; ?>
        </span>
        <span class="stat-sub"><?= $stats['win_loss_ratio'] !== null ? 'win:loss ' . e($stats['win_loss_ratio']) . ' : 1' : 'per winning / losing trade' ?></span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Recovery factor <?= info_tip('Net profit divided by max drawdown — how much you earn per dollar of drawdown pain.') ?></span>
        <span class="stat-value <?= $recoveryFactor !== null ? pnl_class((float)$recoveryFactor) : 'flat' ?>">
            <?= $recoveryFactor !== null ? e($recoveryFactor) : ((float)$stats['net_pnl'] > 0 ? '&infin;' : '&mdash;') ?>
        </span>
        <span class="stat-sub">net &divide; max drawdown</span>
    </div>
</div>

<div class="band-label">Risk</div>
<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Max drawdown <?= info_tip('Deepest peak-to-trough decline of your realized equity curve.') ?></span>
        <span class="stat-value <?= pnl_class((float)$maxDrawdown) ?>"><?= fmt_money($maxDrawdown) ?></span>
        <span class="stat-sub">peak to trough (realized)</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Current drawdown <?= info_tip('How far your realized equity sits below its highest peak.') ?></span>
        <span class="stat-value <?= pnl_class((float)$currentDrawdown) ?>"><?= fmt_money($currentDrawdown) ?></span>
        <span class="stat-sub">below your equity peak</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Max consecutive losses <?= info_tip('Longest run of losing trades in a row — your worst losing stretch.') ?></span>
        <span class="stat-value <?= $longestLoss > 0 ? 'neg' : 'flat' ?>"><?= (int)$longestLoss ?></span>
        <span class="stat-sub">losing trades in a row</span>
    </div>
</div>

<?php if ($limitRows): ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head"><h2>Prop daily loss limits &mdash; realized today (ET)</h2></div>
        <div class="card-body" style="display: flex; flex-direction: column; gap: 12px;">
            <?php foreach ($limitRows as $lr): ?>
                <div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span><?= e($lr['name']) ?>
                            <?php if ($lr['breached']): ?><span class="side side-short">limit breached</span><?php endif; ?>
                            <?php if (($lr['minimum_balance'] ?? null) !== null): ?>
                                <span class="muted small">&middot; MB <?= fmt_money($lr['minimum_balance']) ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="mono small <?= pnl_class((float)$lr['today_net']) ?>">
                            today <?= fmt_money($lr['today_net']) ?> / limit $<?= e(number_format($lr['limit'], 2)) ?>
                        </span>
                    </div>
                    <div class="limit-bar<?= $lr['breached'] ? ' breach' : '' ?>">
                        <div style="width: <?= (float)$lr['used_pct'] ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
            <p class="muted small" style="margin: 0;">
                Based on realized trades per ET day. Prop firms may count open positions differently &mdash;
                set limits per account under Accounts.
            </p>
        </div>
    </section>
<?php endif; ?>

<div class="band-label">Costs &amp; extremes</div>
<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Commissions <?= info_tip('Total commissions paid on closed trades.') ?></span>
        <span class="stat-value"><?= fmt_money($stats['commission']) ?></span>
        <span class="stat-sub"><?= $commissionDrag !== null ? e($commissionDrag) . '% of gross profit' : 'paid on closed trades' ?></span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Best / Worst trade <?= info_tip('Your single best and single worst closed trade.') ?></span>
        <span class="stat-value">
            <span class="<?= pnl_class((float)$stats['best']) ?>"><?= fmt_money($stats['best']) ?></span>
            <span class="muted"> / </span>
            <span class="<?= pnl_class((float)$stats['worst']) ?>"><?= fmt_money($stats['worst']) ?></span>
        </span>
        <span class="stat-sub">single extremes</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Long / Short <?= info_tip('Net result of long trades vs short trades.') ?></span>
        <span class="stat-value">
            <span class="<?= pnl_class((float)($bySide['long']['net'] ?? 0)) ?>"><?= fmt_money($bySide['long']['net'] ?? 0) ?></span>
            <span class="muted"> / </span>
            <span class="<?= pnl_class((float)($bySide['short']['net'] ?? 0)) ?>"><?= fmt_money($bySide['short']['net'] ?? 0) ?></span>
        </span>
        <span class="stat-sub"><?= (int)($bySide['long']['trades'] ?? 0) ?> long &middot; <?= (int)($bySide['short']['trades'] ?? 0) ?> short</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Avg hold time <?= info_tip('Average time between entry and exit across closed trades.') ?></span>
        <span class="stat-value"><?= fmt_duration($avgHoldSeconds) ?></span>
        <span class="stat-sub">per closed trade</span>
    </div>
</div>

<div class="notice">
    <?php if ($hasTrades): ?>
        Current streak:
        <?php if ($currentStreak > 0): ?><strong class="pos"><?= $currentStreak ?> win<?= $currentStreak === 1 ? '' : 's' ?></strong>
        <?php elseif ($currentStreak < 0): ?><strong class="neg"><?= abs($currentStreak) ?> loss<?= abs($currentStreak) === 1 ? '' : 'es' ?></strong>
        <?php else: ?><strong class="muted">flat</strong><?php endif; ?>
        &middot; longest win streak: <strong class="pos"><?= $longestWin ?></strong>
        &middot; longest loss streak: <strong class="neg"><?= $longestLoss ?></strong>
    <?php else: ?>
        No closed trades yet — import an export or add one manually and the charts will appear.
    <?php endif; ?>
    <?php if ($openCount > 0): ?>
        &middot; <strong><?= (int)$openCount ?> open position<?= $openCount === 1 ? '' : 's' ?></strong> (excluded from stats)
    <?php endif; ?>
</div>

<?php if ($hasTrades): ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head"><h2>Equity curve (cumulative net by day, ET)</h2></div>
        <div class="chart-box"><canvas id="eqChart"></canvas></div>
    </section>

    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head"><h2>Underwater — drawdown from equity peak</h2></div>
        <div class="chart-box-sm"><canvas id="ddChart"></canvas></div>
    </section>

    <div class="grid-2" style="margin-bottom: 18px;">
        <section class="card">
            <div class="card-head"><h2>Net by weekday (entry time, ET)</h2></div>
            <div class="chart-box-sm"><canvas id="dowChart"></canvas></div>
        </section>
        <section class="card">
            <div class="card-head"><h2>Net by hour of day (entry time, ET)</h2></div>
            <div class="chart-box-sm"><canvas id="todChart"></canvas></div>
        </section>
    </div>

    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head"><h2>Daily net P&amp;L (realized, ET)</h2></div>
        <div class="chart-box-sm"><canvas id="dailyChart"></canvas></div>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-head">
        <h2>Recent trades</h2>
        <a class="btn btn-sm" href="<?= url('/trades') ?>">All trades</a>
    </div>
    <?php if ($recent): ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Closed (ET)</th><th>Symbol</th><th>Side</th><th class="num">Qty</th>
                    <th class="num">Entry</th><th class="num">Exit</th><th class="num">Net P&amp;L</th><th>Account</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recent as $t): ?>
                    <tr>
                        <td>
                            <a href="<?= url('/trades/' . (int)$t['id']) ?>" style="color: inherit;">
                                <?= e(ny_time($t['is_open'] ? $t['entry_at'] : $t['exit_at'], 'M j, H:i')) ?>
                            </a>
                        </td>
                        <td class="symbol"><?= e($t['symbol']) ?></td>
                        <td>
                            <?php if ($t['is_open']): ?>
                                <span class="side side-open">open</span>
                            <?php else: ?>
                                <span class="side side-<?= e($t['side']) ?>"><?= e($t['side']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= (int)$t['quantity'] ?></td>
                        <td class="num"><?= e(fmt_price($t['entry_price'])) ?></td>
                        <td class="num"><?= e(fmt_price($t['exit_price'])) ?></td>
                        <td class="num <?= pnl_class((float)$t['net_pnl']) ?>"><?= $t['is_open'] ? '&mdash;' : fmt_money($t['net_pnl']) ?></td>
                        <td class="muted"><?= e($t['account_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No trades yet.</strong><br>
            <a href="<?= url('/import') ?>">Import a NinjaTrader export</a> or
            <a href="<?= url('/trades/new') ?>">add a trade manually</a>.
        </div>
    <?php endif; ?>
</section>

<script>window.__CHARTS__ = <?= json_encode($chart, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
<script src="<?= asset_url('assets/js/vendor/chart.umd.min.js') ?>"></script>
<script>
(function () {
    if (typeof Chart === 'undefined' || !window.__CHARTS__) return;
    var D = window.__CHARTS__;
    var GREEN = '#22c55e', RED = '#f0524f', MUTED = '#8a93a7', GRID = 'rgba(35, 44, 64, 0.6)';

    function money(v) {
        return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(v);
    }

    function baseScales(xStacked) {
        return {
            x: {
                ticks: { color: MUTED, maxRotation: 0, autoSkip: true },
                grid: { color: GRID, display: false }
            },
            y: {
                ticks: { color: MUTED, callback: function (v) { return '$' + v; } },
                grid: { color: GRID }
            }
        };
    }

    // Equity curve
    new Chart(document.getElementById('eqChart'), {
        type: 'line',
        data: {
            labels: D.equity.labels,
            datasets: [{
                data: D.equity.values,
                borderColor: GREEN,
                backgroundColor: 'rgba(34, 197, 94, 0.10)',
                borderWidth: 2,
                pointRadius: 0,
                pointHitRadius: 8,
                fill: true,
                tension: 0.1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: function (c) { return money(c.parsed.y); } } }
            },
            scales: baseScales()
        }
    });

    // Weekday bars
    new Chart(document.getElementById('dowChart'), {
        type: 'bar',
        data: {
            labels: D.weekday.labels,
            datasets: [{
                data: D.weekday.values,
                backgroundColor: D.weekday.values.map(function (v) { return v >= 0 ? GREEN : RED; }),
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: function (c) { return money(c.parsed.y); } } }
            },
            scales: baseScales()
        }
    });

    // Hour-of-day bars
    new Chart(document.getElementById('todChart'), {
        type: 'bar',
        data: {
            labels: D.hours.labels,
            datasets: [{
                data: D.hours.values,
                backgroundColor: D.hours.values.map(function (v) { return v >= 0 ? GREEN : RED; }),
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: function (c) { return money(c.parsed.y); } } }
            },
            scales: baseScales()
        }
    });

    // Drawdown (underwater) — red area below zero
    var ddEl = document.getElementById('ddChart');
    if (ddEl) {
        new Chart(ddEl, {
            type: 'line',
            data: {
                labels: D.drawdown.labels,
                datasets: [{
                    data: D.drawdown.values,
                    borderColor: RED,
                    backgroundColor: 'rgba(240, 82, 79, 0.12)',
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHitRadius: 8,
                    fill: true,
                    tension: 0.1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: function (c) { return money(c.parsed.y); } } }
                },
                scales: {
                    x: {
                        ticks: { color: MUTED, maxRotation: 0, autoSkip: true },
                        grid: { color: GRID, display: false }
                    },
                    y: {
                        ticks: { color: MUTED, callback: function (v) { return '$' + v; } },
                        grid: { color: GRID }
                    }
                }
            }
        });
    }

    // Daily bars
    new Chart(document.getElementById('dailyChart'), {
        type: 'bar',
        data: {
            labels: D.daily.labels,
            datasets: [{
                data: D.daily.values,
                backgroundColor: D.daily.values.map(function (v) { return v >= 0 ? GREEN : RED; }),
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: function (c) { return money(c.parsed.y); } } }
            },
            scales: baseScales()
        }
    });
})();
</script>
<?php require __DIR__ . '/../layout/footer.php'; ?>
