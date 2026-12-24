<?php
$title = 'Trades';
$u = require_login();
require __DIR__ . '/../layout/header.php';

$page = (int)($page ?? 1);
$perPage = (int)($perPage ?? 100);
$totalCount = (int)($totalCount ?? count($trades));
$totalPages = (int)($totalPages ?? 1);
$pageQuery = (array)($pageQuery ?? []);
$pageUrl = static function (int $p) use ($pageQuery): string {
    $q = $pageQuery;
    $q['page'] = $p;
    return url('/trades?' . http_build_query($q));
};
?>
<div class="page-head">
    <h1>Trades</h1>
    <span class="muted">USD &middot; times in New York (ET)</span>
</div>

<section class="card" style="margin-bottom: 18px;">
    <form method="get" action="<?= url('/trades') ?>" class="toolbar card-body">
        <div class="acct-dd-holder" style="margin-bottom: 0;">
            <?php require __DIR__ . '/../partials/account_filter.php'; ?>
        </div>
        <label class="field">
            <span>Instrument</span>
            <select name="instrument_id">
                <option value="0">All instruments</option>
                <?php foreach ($instruments as $i): ?>
                    <option value="<?= (int)$i['id'] ?>" <?= $filters['instrument_id'] === (int)$i['id'] ? 'selected' : '' ?>>
                        <?= e($i['symbol']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field">
            <span>Side</span>
            <select name="side">
                <option value="">Any</option>
                <option value="long" <?= $filters['side'] === 'long' ? 'selected' : '' ?>>Long</option>
                <option value="short" <?= $filters['side'] === 'short' ? 'selected' : '' ?>>Short</option>
            </select>
        </label>
        <label class="field">
            <span>Day (ET)</span>
            <input type="date" name="date" value="<?= e($filters['date']) ?>">
        </label>
        <button type="submit" class="btn btn-primary">Apply</button>
        <a class="btn" href="<?= url('/trades?accounts[]=0') ?>">Clear</a>
    </form>
</section>

<?php if ($filters['date'] !== ''): ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head">
            <h2>Day journal &mdash; <?= e($filters['date']) ?> (ET)</h2>
            <a class="btn btn-sm" href="<?= url('/calendar?month=' . substr($filters['date'], 0, 7)) ?>">Calendar</a>
        </div>
        <form method="post" action="<?= url('/calendar/day-note') ?>" class="card-body">
            <?= csrf_field() ?>
            <input type="hidden" name="date" value="<?= e($filters['date']) ?>">
            <div class="journal-grid">
                <span class="j-lab-mood">Mood (1 bad &ndash; 5 great)</span>
                <span class="j-lab-notes">Notes about the day (market, mindset, mistakes&hellip;)</span>
                <select name="mood" class="j-ctl-mood">
                    <option value="">&mdash;</option>
                    <?php for ($m = 1; $m <= 5; $m++): ?>
                        <option value="<?= $m ?>" <?= (int)($dayNote['mood'] ?? 0) === $m ? 'selected' : '' ?>><?= $m ?></option>
                    <?php endfor; ?>
                </select>
                <textarea name="note" class="j-ctl-notes" rows="2"><?= e($dayNote['note'] ?? '') ?></textarea>
                <button type="submit" class="btn btn-primary j-save">Save journal</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<div class="totals-bar">
    <div class="totals-item">
        <span class="t-label">Closed trades</span>
        <span class="t-value"><?= (int)$totals['trades'] ?></span>
        <span class="t-sub"><?= (int)$totals['wins'] ?>W / <?= (int)$totals['losses'] ?>L</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Net P&amp;L</span>
        <span class="t-value <?= pnl_class($totals['net_pnl']) ?>"><?= fmt_money($totals['net_pnl']) ?></span>
        <span class="t-sub">after commissions</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Gross P&amp;L</span>
        <span class="t-value <?= pnl_class($totals['gross_pnl']) ?>"><?= fmt_money($totals['gross_pnl']) ?></span>
        <span class="t-sub">before commissions</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Commissions</span>
        <span class="t-value"><?= fmt_money($totals['commission']) ?></span>
        <span class="t-sub">paid on closed trades</span>
    </div>
</div>

<section class="card">
    <div class="card-head">
    <h2>All trades</h2>
    <a class="btn btn-sm btn-primary" href="<?= url('/trades/new') ?>">+ Add trade</a>
</div>
    <?php if ($trades): ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Closed (ET)</th>
                    <th>Symbol</th>
                    <th>Side</th>
                    <th class="num">Qty</th>
                    <th class="num">Entry</th>
                    <th class="num">Exit</th>
                    <th class="num">Points</th>
                    <th class="num">Gross</th>
                    <th class="num">Comm</th>
                    <th class="num">Net</th>
                    <th>Account</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($trades as $t): ?>
                    <tr data-href="<?= url('/trades/' . (int)$t['id']) ?>">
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
                        <td class="num"><?= e(fmt_points($t['points'])) ?></td>
                        <td class="num"><?= $t['is_open'] ? '&mdash;' : fmt_money($t['gross_pnl']) ?></td>
                        <td class="num"><?= fmt_money($t['commission']) ?></td>
                        <td class="num <?= pnl_class((float)$t['net_pnl']) ?>"><?= $t['is_open'] ? '&mdash;' : fmt_money($t['net_pnl']) ?></td>
                        <td class="muted"><?= e($t['account_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        $showFrom = $totalCount > 0 ? ($page - 1) * $perPage + 1 : 0;
        $showTo = min($totalCount, $page * $perPage);
        $pageNumbers = [];
        $numStart = max(1, $page - 2);
        $numEnd = min($totalPages, $page + 2);
        if ($numStart > 1) {
            $pageNumbers[] = 1;
            if ($numStart > 2) {
                $pageNumbers[] = 0;
            }
        }
        for ($p = $numStart; $p <= $numEnd; $p++) {
            $pageNumbers[] = $p;
        }
        if ($numEnd < $totalPages) {
            if ($numEnd < $totalPages - 1) {
                $pageNumbers[] = 0;
            }
            $pageNumbers[] = $totalPages;
        }
        ?>
        <div class="pager">
            <span class="pager-info">Showing <?= $showFrom ?>&ndash;<?= $showTo ?> of <?= $totalCount ?> trade<?= $totalCount === 1 ? '' : 's' ?></span>
            <?php if ($totalPages > 1): ?>
                <nav class="pager-links" aria-label="Trade pages">
                    <?php if ($page > 1): ?>
                        <a class="btn btn-sm" href="<?= e($pageUrl($page - 1)) ?>" rel="prev">&lsaquo; Prev</a>
                    <?php else: ?>
                        <span class="btn btn-sm pager-disabled" aria-disabled="true">&lsaquo; Prev</span>
                    <?php endif; ?>
                    <?php foreach ($pageNumbers as $n): ?>
                        <?php if ($n === 0): ?>
                            <span class="pager-gap">&hellip;</span>
                        <?php elseif ($n === $page): ?>
                            <span class="btn btn-sm pager-current" aria-current="page"><?= $n ?></span>
                        <?php else: ?>
                            <a class="btn btn-sm" href="<?= e($pageUrl($n)) ?>"><?= $n ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($page < $totalPages): ?>
                        <a class="btn btn-sm" href="<?= e($pageUrl($page + 1)) ?>" rel="next">Next &rsaquo;</a>
                    <?php else: ?>
                        <span class="btn btn-sm pager-disabled" aria-disabled="true">Next &rsaquo;</span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No trades found.</strong><br>
            <?php if ($accountSel || $filters['instrument_id'] || $filters['side']): ?>
                Try clearing the filters &mdash; or <a href="<?= url('/import') ?>">import a NinjaTrader export</a>.
            <?php else: ?>
                <a href="<?= url('/import') ?>">Import a NinjaTrader export</a> or
                <a href="<?= url('/trades/new') ?>">add a trade manually</a> to fill this table.
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    document.querySelectorAll('tr[data-href]').forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select, textarea, label')) {
                return;
            }
            window.location.assign(row.dataset.href);
        });
    });
})();
</script>
<?php require __DIR__ . '/../layout/footer.php'; ?>
