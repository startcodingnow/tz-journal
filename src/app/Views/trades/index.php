<?php
$title = 'Trades';
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Trades</h1>
    <span class="muted">USD &middot; times in New York (ET) &middot; showing latest 200</span>
</div>

<section class="card" style="margin-bottom: 18px;">
    <form method="get" action="<?= url('/trades') ?>" class="toolbar card-body">
        <label class="field">
            <span>Accounts <?= info_tip('Check the accounts to include — none checked = all accounts. Carried over when you click a day in the calendar.', 'below') ?></span>
            <div class="acct-checks">
                <label class="acct-check"><input type="checkbox" id="trAcctAll" autocomplete="off"><span class="muted">All accounts</span></label>
                <?php foreach ($accounts as $a): ?>
                    <label class="acct-check">
                        <input type="checkbox" name="accounts[]" value="<?= (int)$a['id'] ?>" class="acct-one" autocomplete="off"
                               <?= in_array((int)$a['id'], $accountSel, true) ? 'checked' : '' ?>>
                        <span><?= e($a['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </label>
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
        <a class="btn" href="<?= url('/trades') ?>">Clear</a>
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
<script>
(function () {
    var all = document.getElementById('trAcctAll');
    var ones = Array.prototype.slice.call(document.querySelectorAll('.acct-one'));
    if (!all) { return; }
    all.addEventListener('change', function () {
        ones.forEach(function (c) { c.checked = all.checked; });
    });
    ones.forEach(function (c) {
        c.addEventListener('change', function () {
            if (ones.some(function (x) { return x.checked; })) { all.checked = false; }
        });
    });
})();
</script>
<?php require __DIR__ . '/../layout/footer.php'; ?>
