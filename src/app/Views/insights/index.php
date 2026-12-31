<?php
$title = 'Insights';
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Insights</h1>
    <div class="card-actions">
        <span class="muted">Auto-generated from your closed trades &middot; all times ET &middot; USD</span>
        <a class="btn btn-sm" href="<?= url('/review') ?>">Best &amp; worst trades &rarr;</a>
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <form method="get" action="<?= url('/insights') ?>" class="card-body toolbar">
        <label class="field">
            <span>From (ET)</span>
            <input type="date" name="from" value="<?= e($from) ?>">
        </label>
        <label class="field">
            <span>To (ET)</span>
            <input type="date" name="to" value="<?= e($to) ?>">
        </label>
        <button type="submit" class="btn btn-primary">Apply</button>
        <?php if ($rangeActive): ?><a class="btn" href="<?= url('/insights') ?>">Clear</a><?php endif; ?>
        <span class="muted small" style="align-self: center; max-width: 320px;">
            Optional &mdash; leave both empty to analyze all trades. The range applies to realized
            (exit) dates in New York time.
        </span>
    </form>
</section>

<?php if ($rangeActive): ?>
    <div class="notice">
        Analyzing <strong><?= (int)$rangeTrades ?></strong> closed trade<?= (int)$rangeTrades === 1 ? '' : 's' ?>
        realized <?= $from !== '' ? 'from <strong>' . e($from) . '</strong>' : '' ?>
        <?= $to !== '' ? ' to <strong>' . e($to) . '</strong>' : '' ?> (ET) &mdash;
        <a href="<?= url('/insights') ?>">show all trades</a>
    </div>
<?php endif; ?>

<?php if ($insights): ?>
    <div class="insight-grid">
        <?php foreach ($insights as $ins): ?>
            <div class="insight-card <?= e($ins['tone']) ?>">
                <span class="insight-label"><?= e($ins['label']) ?></span>
                <span class="insight-text"><?= $ins['text'] /* built safely in Insights::generate() */ ?></span>
                <span class="muted small"><?= (int)$ins['n'] ?> trade<?= (int)$ins['n'] === 1 ? '' : 's' ?> considered</span>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No findings<?= $rangeActive ? ' for the selected range' : ' yet' ?>.</strong><br>
            <?= $rangeActive
                ? 'No closed trades were realized in this window — widen the dates or clear the filter.'
                : 'Import trades or add them manually and findings will appear here automatically.' ?>
        </div>
    </section>
<?php endif; ?>

<section class="card" style="margin-top: 22px;">
    <div class="card-head"><h2>By instrument</h2></div>
    <?php if ($symbolRows): ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Symbol</th><th class="num">Trades</th><th class="num">Net</th>
                    <th class="num">Win rate</th><th class="num">Profit factor</th>
                    <th class="num">Avg win</th><th class="num">Avg loss</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($symbolRows as $row): ?>
                    <tr>
                        <td class="symbol"><?= e($row['label']) ?></td>
                        <td class="num"><?= (int)$row['trades'] ?></td>
                        <td class="num <?= pnl_class((float)$row['net']) ?>"><?= fmt_money($row['net']) ?></td>
                        <td class="num"><?= $row['win_rate'] !== null ? e($row['win_rate']) . '%' : '&mdash;' ?></td>
                        <td class="num"><?= $row['profit_factor'] !== null
                            ? e($row['profit_factor'])
                            : ((float)$row['gross_profit'] > 0 ? '&infin;' : '&mdash;') ?></td>
                        <td class="num pos"><?= $row['avg_win'] !== null ? fmt_money($row['avg_win']) : '&mdash;' ?></td>
                        <td class="num neg"><?= $row['avg_loss'] !== null ? fmt_money($row['avg_loss']) : '&mdash;' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">No closed trades yet.</div>
    <?php endif; ?>
</section>

<section class="card" style="margin-top: 18px;">
    <div class="card-head"><h2>By tag / strategy</h2></div>
    <?php if ($tagRows): ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Tag</th><th class="num">Trades</th><th class="num">Net</th>
                    <th class="num">Win rate</th><th class="num">Profit factor</th>
                    <th class="num">Avg win</th><th class="num">Avg loss</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tagRows as $row): ?>
                    <tr>
                        <td><span class="tag-chip" style="color: <?= e($row['color'] ?? '#6366f1') ?>; border-color: <?= e($row['color'] ?? '#6366f1') ?>55;"><?= e($row['label']) ?></span></td>
                        <td class="num"><?= (int)$row['trades'] ?></td>
                        <td class="num <?= pnl_class((float)$row['net']) ?>"><?= fmt_money($row['net']) ?></td>
                        <td class="num"><?= $row['win_rate'] !== null ? e($row['win_rate']) . '%' : '&mdash;' ?></td>
                        <td class="num"><?= $row['profit_factor'] !== null
                            ? e($row['profit_factor'])
                            : ((float)$row['gross_profit'] > 0 ? '&infin;' : '&mdash;') ?></td>
                        <td class="num pos"><?= $row['avg_win'] !== null ? fmt_money($row['avg_win']) : '&mdash;' ?></td>
                        <td class="num neg"><?= $row['avg_loss'] !== null ? fmt_money($row['avg_loss']) : '&mdash;' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">
            No tags on closed trades yet &mdash; tag trades (e.g. by setup) to see which strategies actually pay.
        </div>
    <?php endif; ?>
</section>

<section class="card" style="margin-top: 18px;">
    <div class="card-head"><h2>By holding duration</h2></div>
    <?php if ($durationRows): ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Bucket</th><th class="num">Trades</th><th class="num">Net</th><th class="num">Win rate</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($durationRows as $row): ?>
                    <tr>
                        <td><?= e($row['label']) ?></td>
                        <td class="num"><?= (int)$row['trades'] ?></td>
                        <td class="num <?= pnl_class((float)$row['net']) ?>"><?= fmt_money($row['net']) ?></td>
                        <td class="num"><?= $row['win_rate'] !== null ? e($row['win_rate']) . '%' : '&mdash;' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">No closed trades yet.</div>
    <?php endif; ?>
</section>

<section class="card" style="margin-top: 18px;">
    <div class="card-head"><h2>R multiples (trades with a recorded stop)</h2></div>
    <?php if ($rStats['n'] > 0): ?>
        <div class="stat-grid">
            <div class="stat-tile">
                <span class="stat-label">Expectancy</span>
                <span class="stat-value <?= pnl_class((float)$rStats['expectancy']) ?>"><?= e($rStats['expectancy']) ?>R</span>
                <span class="stat-sub">per trade, average</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Avg win</span>
                <span class="stat-value pos"><?= $rStats['avg_win'] !== null ? e($rStats['avg_win']) . 'R' : '&mdash;' ?></span>
                <span class="stat-sub">average winning trade</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Avg loss</span>
                <span class="stat-value neg"><?= $rStats['avg_loss'] !== null ? e($rStats['avg_loss']) . 'R' : '&mdash;' ?></span>
                <span class="stat-sub">average losing trade</span>
            </div>
        </div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Distribution</th><th class="num">Trades</th></tr></thead>
                <tbody>
                <?php foreach ($rBucketLabels as $i => $label): ?>
                    <tr>
                        <td><?= $label /* pre-encoded constant */ ?></td>
                        <td class="num"><?= (int)($rStats['buckets'][$i] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No R-multiple data yet.</strong><br>
            Enter a stop price on manual trades (imported fills don&rsquo;t carry stops) and R analytics unlock here.
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
