<?php
$title = 'Export journal';
$u = require_login();
require __DIR__ . '/../layout/header.php';
$c = $counts;
?>
<div class="page-head">
    <h1>Export journal</h1>
    <span class="muted">Download your own data &mdash; a portable backup</span>
</div>

<div class="export-grid">
    <section class="card">
        <div class="card-head"><h2>Full JSON backup</h2></div>
        <div class="card-body">
            <p class="muted">
                Complete user journal snapshot for this account: profile (no password), accounts,
                transfers/payouts, provider orders, trades with notes and tags, raw fills, tags,
                day notes, import history, and trade packages (including events and bars).
            </p>
            <p class="muted small">
                Not included: shared <span class="mono">market_bars</span> price history (re-importable)
                and binary screenshot files in <span class="mono">storage/uploads</span>.
            </p>
            <a class="btn btn-primary" href="<?= url('/export/journal') ?>">Download JSON backup</a>
        </div>
    </section>
    <section class="card">
        <div class="card-head"><h2>Trades CSV</h2></div>
        <div class="card-body">
            <p class="muted">
                Spreadsheet-friendly list of all <?= (int)$c['trades'] ?> trades with account,
                symbol, entry/exit prices and UTC timestamps, P&amp;L, R multiple, notes and tags.
            </p>
            <p class="muted small">UTF-8 with BOM; text cells that begin with a spreadsheet formula character are neutralized.</p>
            <a class="btn btn-primary" href="<?= url('/export/trades.csv') ?>">Download trades CSV</a>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-head"><h2>What's in this account</h2></div>
    <div class="card-body">
        <div class="export-counts">
            <span><strong><?= (int)$c['trades'] ?></strong> trades</span>
            <span><strong><?= (int)$c['executions'] ?></strong> raw fills</span>
            <span><strong><?= (int)$c['accounts'] ?></strong> accounts</span>
            <span><strong><?= (int)$c['tags'] ?></strong> tags</span>
            <span><strong><?= (int)$c['day_notes'] ?></strong> day notes</span>
            <span><strong><?= (int)$c['provider_orders'] ?></strong> orders</span>
            <span><strong><?= (int)$c['trade_packages'] ?></strong> chart packages</span>
            <span><strong><?= (int)$c['imports'] ?></strong> imports</span>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
