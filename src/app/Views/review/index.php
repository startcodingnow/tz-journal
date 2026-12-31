<?php
$title = 'Trade Review';
$u = require_login();
require __DIR__ . '/../layout/header.php';

$leadHistory = (array)($leadHistory ?? []);
$scopeAccounts = (array)($scopeAccounts ?? []);
$scopeAccountId = (int)($scopeAccountId ?? 0);
$scopeKey = (string)($scopeKey ?? 'history');
$segments = (array)($segments ?? []);
$showAccountColumn = !empty($showAccountColumn);
$uncoveredBefore = (string)($uncoveredBefore ?? '');
$presetLabels = (array)($presetLabels ?? []);
$activePreset = (string)($activePreset ?? '30d');
$from = (string)($from ?? '');
$to = (string)($to ?? '');
$periodLabel = (string)($periodLabel ?? '');
$limit = (int)($limit ?? 10);
$limits = (array)($limits ?? []);
$summary = (array)($summary ?? []);
$best = (array)($best ?? []);
$worst = (array)($worst ?? []);

$queryForPreset = static function (string $preset) use ($limit, $scopeKey): string {
    $q = ['preset' => $preset, 'n' => (string)$limit];
    if ($scopeKey !== 'history') {
        $q['scope'] = $scopeKey;
    }
    return url('/review?' . http_build_query($q));
};
$formPreset = $activePreset === 'custom' ? 'all' : $activePreset;
$bestTrade = $summary['best_trade'] ?? null;
$worstTrade = $summary['worst_trade'] ?? null;
?>
<div class="page-head">
    <div class="month-head">
        <h1>Trade Review</h1>
        <a class="btn btn-sm" href="<?= url('/accounts#lead-history') ?>">Lead account history</a>
    </div>
    <span class="muted">Best &amp; worst closed trades &middot; lead account scope &middot; ET &middot; USD</span>
</div>

<?php if (!$leadHistory): ?>
    <section class="card">
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No lead account history yet.</strong><br>
            Add your lead account (and any historical lead periods) on the
            <a href="<?= url('/accounts#lead-history') ?>">Accounts page</a>, then come back here to review its best and worst trades.
        </div>
    </section>
<?php else: ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="card-body" style="padding-bottom: 12px;">
            <form method="get" action="<?= url('/review') ?>" class="toolbar" style="margin-bottom: 0;">
                <input type="hidden" name="preset" value="<?= e($formPreset) ?>">
                <label class="field">
                    <span>Account scope <?= info_tip('“Lead at the time” follows the lead-account timeline for each trade date. Pick a specific account to review only that lead account over the selected dates.', 'below') ?></span>
                    <select name="scope">
                        <option value="history" <?= $scopeKey === 'history' ? 'selected' : '' ?>>Lead at the time (history)</option>
                        <?php foreach ($scopeAccounts as $acct): ?>
                            <option value="account_<?= (int)$acct['id'] ?>" <?= $scopeAccountId === (int)$acct['id'] ? 'selected' : '' ?>>
                                <?= e($acct['name']) ?> — <?= e($acct['provider']) ?><?= (int)$acct['is_active'] === 0 ? ' (archived)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field" style="max-width: 130px;">
                    <span>Show</span>
                    <select name="n">
                        <?php foreach ($limits as $value => $label): ?>
                            <option value="<?= (int)$value ?>" <?= (int)$value === $limit ? 'selected' : '' ?>><?= e((string)$label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field" style="min-width: 130px;">
                    <span>Closed from (ET)</span>
                    <input type="date" name="from" value="<?= e($from) ?>">
                </label>
                <label class="field" style="min-width: 130px;">
                    <span>Closed to (ET)</span>
                    <input type="date" name="to" value="<?= e($to) ?>">
                </label>
                <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                <a class="btn btn-sm" href="<?= e(url('/review?n=' . $limit)) ?>">Reset</a>
            </form>
            <div class="toolbar" style="margin-top: 14px; margin-bottom: 0; align-items: center;">
                <span class="muted small">Quick period (closed, ET):</span>
                <div class="quick-range-btns">
                    <?php foreach ($presetLabels as $key => $label): ?>
                        <a class="btn btn-sm<?= $activePreset === $key ? ' btn-primary' : '' ?>"
                           href="<?= e($queryForPreset((string)$key)) ?>"><?= e((string)$label) ?></a>
                    <?php endforeach; ?>
                </div>
                <span class="muted small" style="margin-left: auto;"><?= e($periodLabel) ?></span>
            </div>
        </div>
    </section>

    <?php if ($scopeAccountId > 0 && isset($scopeAccounts[$scopeAccountId])): ?>
        <div class="notice">
            Viewing only <strong><?= e($scopeAccounts[$scopeAccountId]['name']) ?></strong>
            <span class="muted">(<?= e($scopeAccounts[$scopeAccountId]['provider']) ?>)</span>
            &mdash; all of this account's closed trades in the selected period.
        </div>
    <?php elseif ($segments): ?>
        <div class="review-context">
            <span class="muted small">Lead at the time:</span>
            <?php foreach ($segments as $seg): ?>
                <span class="chip review-lead-chip">
                    <strong><?= e($seg['account_name']) ?></strong>
                    <span class="muted"><?= e($seg['from'] === $seg['to'] ? $seg['from'] : $seg['from'] . ' → ' . $seg['to']) ?></span>
                </span>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="notice">
            No lead account history covers the selected period.
            <a href="<?= url('/accounts#lead-history') ?>">Add lead history</a> or choose a specific account scope above.
        </div>
    <?php endif; ?>

    <?php if ($uncoveredBefore !== ''): ?>
        <div class="notice">
            Lead history begins <strong><?= e($uncoveredBefore) ?></strong>; earlier dates are excluded in “Lead at the time”.
            <a href="<?= url('/accounts#lead-history') ?>">Add earlier lead history</a> or choose a specific account scope.
        </div>
    <?php endif; ?>

    <?php if ((int)($summary['trades'] ?? 0) === 0): ?>
        <section class="card">
            <div class="empty" style="margin: 0; border: 0;">
                <strong>No closed lead trades in this period.</strong><br>
                Widen the date range or pick another account scope above.
            </div>
        </section>
    <?php else: ?>
        <div class="stat-grid">
            <div class="stat-tile">
                <span class="stat-label">Closed trades</span>
                <span class="stat-value"><?= (int)$summary['trades'] ?></span>
                <span class="stat-sub"><?= (int)$summary['wins'] ?>W / <?= (int)$summary['losses'] ?>L</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Net P&amp;L</span>
                <span class="stat-value <?= pnl_class((float)$summary['net_pnl']) ?>"><?= fmt_money($summary['net_pnl']) ?></span>
                <span class="stat-sub">Gross <?= fmt_money($summary['gross_pnl']) ?> &middot; Comm <?= fmt_money($summary['commission']) ?></span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Win rate</span>
                <span class="stat-value"><?= $summary['win_rate'] !== null ? e((string)$summary['win_rate']) . '%' : '&mdash;' ?></span>
                <span class="stat-sub">wins / closed trades</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Avg win</span>
                <span class="stat-value pos"><?= $summary['avg_win'] !== null ? fmt_money($summary['avg_win']) : '&mdash;' ?></span>
                <span class="stat-sub">average winning trade</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Avg loss</span>
                <span class="stat-value neg"><?= $summary['avg_loss'] !== null ? fmt_money($summary['avg_loss']) : '&mdash;' ?></span>
                <span class="stat-sub">average losing trade</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Best trade</span>
                <span class="stat-value <?= $bestTrade ? pnl_class((float)$bestTrade['net_pnl']) : '' ?>"><?= $bestTrade ? fmt_money($bestTrade['net_pnl']) : '&mdash;' ?></span>
                <span class="stat-sub"><?= $bestTrade ? e(($bestTrade['symbol'] ?? '') . ' · ' . ny_time($bestTrade['exit_at'] ?? null, 'M j, Y H:i')) : '&mdash;' ?></span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Worst trade</span>
                <span class="stat-value <?= $worstTrade ? pnl_class((float)$worstTrade['net_pnl']) : '' ?>"><?= $worstTrade ? fmt_money($worstTrade['net_pnl']) : '&mdash;' ?></span>
                <span class="stat-sub"><?= $worstTrade ? e(($worstTrade['symbol'] ?? '') . ' · ' . ny_time($worstTrade['exit_at'] ?? null, 'M j, Y H:i')) : '&mdash;' ?></span>
            </div>
        </div>

        <section class="card" style="margin-bottom: 18px;">
            <div class="card-head">
                <h2>Best trades &mdash; <?= e($limit === 0 ? 'all' : 'top ' . $limit) ?> by net P&amp;L</h2>
                <span class="muted small">Highest realized net P&amp;L in the selected period</span>
            </div>
            <?php
            $rows = $best;
            $rankMode = 'best';
            require __DIR__ . '/_trade_table.php';
            ?>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Worst trades &mdash; <?= e($limit === 0 ? 'all' : 'bottom ' . $limit) ?> by net P&amp;L</h2>
                <span class="muted small">Lowest realized net P&amp;L in the selected period</span>
            </div>
            <?php
            $rows = $worst;
            $rankMode = 'worst';
            require __DIR__ . '/_trade_table.php';
            ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
