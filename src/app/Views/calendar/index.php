<?php
$title = 'Calendar';
$u = require_login();
require __DIR__ . '/../layout/header.php';

$monthNames = ['January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'];

$extra = '';
foreach ($accountSel as $selId) {
    $extra .= '&accounts[]=' . (int)$selId;
}
?>
<div class="page-head">
    <div class="month-head">
        <h1><?= e($monthLabel) ?></h1>
        <div class="month-nav">
            <a class="btn btn-sm" href="<?= url('/calendar?month=' . $prevMonth . $extra) ?>">&lsaquo; <?= e((new DateTimeImmutable($prevMonth . '-01'))->format('M')) ?></a>
            <a class="btn btn-sm" href="<?= url('/calendar?month=' . $nextMonth . $extra) ?>"><?= e((new DateTimeImmutable($nextMonth . '-01'))->format('M')) ?> &rsaquo;</a>
        </div>
    </div>
    <span class="muted">Net P&amp;L by day &middot; weekly totals on the right &middot; click a day for its trades &middot; ET</span>
</div>

<section class="card" style="margin-bottom: 18px;">
    <form method="get" action="<?= url('/calendar') ?>" class="toolbar card-body">
        <label class="field">
            <span>Month</span>
            <select name="m">
                <?php foreach ($monthNames as $idx => $name): ?>
                    <option value="<?= $idx + 1 ?>" <?= $curMonth === $idx + 1 ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field">
            <span>Year</span>
            <select name="y">
                <?php for ($yy = $yearFrom; $yy <= $yearTo; $yy++): ?>
                    <option value="<?= $yy ?>" <?= $curYear === $yy ? 'selected' : '' ?>><?= $yy ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <label class="field">
            <span>Accounts <?= info_tip('Check the accounts to include — none checked = all accounts.', 'below') ?></span>
            <div class="acct-checks">
                <label class="acct-check"><input type="checkbox" id="calAcctAll" autocomplete="off"><span class="muted">All accounts</span></label>
                <?php foreach ($accounts as $a): ?>
                    <label class="acct-check">
                        <input type="checkbox" name="accounts[]" value="<?= (int)$a['id'] ?>" class="acct-one" autocomplete="off"
                               <?= in_array((int)$a['id'], $accountSel, true) ? 'checked' : '' ?>>
                        <span><?= e($a['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </label>
        <button type="submit" class="btn btn-primary">Show</button>
    </form>
</section>

<div class="totals-bar">
    <div class="totals-item">
        <span class="t-label">Month net P&amp;L</span>
        <span class="t-value <?= pnl_class($monthNet) ?>"><?= fmt_money($monthNet) ?></span>
        <span class="t-sub"><?= (int)$monthTrades ?> closed trades</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Commissions</span>
        <span class="t-value"><?= fmt_money($monthComm) ?></span>
        <span class="t-sub">this month</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Days traded</span>
        <span class="t-value"><?= (int)$daysTraded ?></span>
        <span class="t-sub">with at least one closed trade</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Green days</span>
        <span class="t-value pos"><?= (int)$greenDays ?></span>
        <span class="t-sub">daily net &gt; 0</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Red days</span>
        <span class="t-value neg"><?= (int)$redDays ?></span>
        <span class="t-sub">daily net &lt; 0</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Return % (TWR) <?= info_tip('Month net P&L divided by the capital base at the start of the month (starting balances + prior P&L + transfers). Simple month return — deposits and withdrawals during the month are not chain-split like the full TWR on the dashboard.') ?></span>
        <span class="t-value <?= $monthTwrPct !== null ? pnl_class((float)$monthTwrPct) : 'flat' ?>">
            <?= $monthTwrPct !== null ? e($monthTwrPct) . '%' : '&mdash;' ?>
        </span>
        <span class="t-sub">month net &divide; capital base</span>
    </div>
</div>

<div class="cal-scroll">
    <div class="cal-grid">
        <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd): ?>
            <div class="cal-head-cell"><?= $wd ?></div>
        <?php endforeach; ?>
        <div class="cal-head-cell">Week P&amp;L</div>

        <?php foreach ($rows as $row): ?>
            <?php foreach ($row['days'] as $cell): ?>
                <?php $data = (!$cell['out'] && isset($days[$cell['date']])) ? $days[$cell['date']] : null; ?>
                <?php if (!$cell['out']): ?>
                    <a class="cal-day<?= $data ? ' has-data' : '' ?>"
                       href="<?= url('/trades?date=' . $cell['date'] . $extra) ?>">
                <?php else: ?>
                    <div class="cal-day out">
                <?php endif; ?>
                    <span class="cal-num"><?= (int)substr($cell['date'], 8) ?><?php
                        if (!$cell['out'] && isset($dayNotes[$cell['date']]['mood'])): ?><?= ' ' ?><span class="mood-dot mood-<?= (int)$dayNotes[$cell['date']]['mood'] ?>" title="Mood: <?= (int)$dayNotes[$cell['date']]['mood'] ?>/5"></span><?php
                        endif; ?></span>
                    <?php if ($data): ?>
                        <span class="cal-pnl <?= pnl_class($data['net']) ?>"><?= fmt_money($data['net']) ?></span>
                        <span class="cal-count"><?= (int)$data['trades'] ?> trade<?= (int)$data['trades'] === 1 ? '' : 's' ?></span>
                    <?php endif; ?>
                <?php if (!$cell['out']): ?></a><?php else: ?></div><?php endif; ?>
            <?php endforeach; ?>
            <div class="cal-week">
                <?php if ($row['trades'] > 0): ?>
                    <span class="cal-pnl <?= pnl_class($row['net']) ?>"><?= fmt_money($row['net']) ?></span>
                    <span class="cal-count"><?= (int)$row['trades'] ?> trades</span>
                <?php else: ?>
                    <span class="cal-pnl muted">&mdash;</span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<script>
(function () {
    var all = document.getElementById('calAcctAll');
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
