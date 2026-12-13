<?php
$title = 'Trade #' . (int)$trade['id'];
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Trade #<?= (int)$trade['id'] ?></h1>
    <div style="display: flex; gap: 10px;">
        <a class="btn btn-sm" href="<?= url('/trades') ?>">&lsaquo; All trades</a>
        <a class="btn btn-sm" href="<?= url('/trades/' . (int)$trade['id'] . '/edit') ?>">Edit</a>
        <form method="post" action="<?= url('/trades/' . (int)$trade['id'] . '/delete') ?>" class="inline-form"
              onsubmit="return confirm('Delete this trade<?= $trade['created_from'] === 'import' ? ' (its raw fills will remain in the journal)' : '' ?>?')">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
        </form>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Net P&amp;L</span>
        <span class="stat-value <?= pnl_class((float)$trade['net_pnl']) ?>"><?= $trade['is_open'] ? '&mdash;' : fmt_money($trade['net_pnl']) ?></span>
        <span class="stat-sub"><?= $trade['is_open'] ? 'still open' : 'after commissions' ?></span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Gross P&amp;L</span>
        <span class="stat-value <?= pnl_class((float)$trade['gross_pnl']) ?>"><?= $trade['is_open'] ? '&mdash;' : fmt_money($trade['gross_pnl']) ?></span>
        <span class="stat-sub">before commissions</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Points</span>
        <span class="stat-value <?= pnl_class((float)$trade['points']) ?>"><?= e(fmt_points($trade['points'])) ?></span>
        <span class="stat-sub"><?= e($trade['symbol']) ?> @ $<?= e(rtrim(rtrim((string)$trade['point_value'], '0'), '.')) ?>/point</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Commission</span>
        <span class="stat-value"><?= fmt_money($trade['commission']) ?></span>
        <span class="stat-sub">total</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">R multiple</span>
        <span class="stat-value <?= pnl_class((float)($trade['r_multiple'] ?? 0)) ?>"><?= $trade['r_multiple'] !== null ? e($trade['r_multiple']) . 'R' : '&mdash;' ?></span>
        <span class="stat-sub"><?= $trade['stop_price'] !== null ? 'stop ' . e(fmt_price($trade['stop_price'])) : 'no stop recorded' ?></span>
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>Details</h2></div>
    <div class="table-scroll">
        <table class="table">
            <tbody>
            <tr>
                <th>Symbol</th><td class="symbol"><?= e($trade['raw_symbol']) ?></td>
                <th>Side</th>
                <td>
                    <?php if ($trade['is_open']): ?>
                        <span class="side side-open">open</span>
                    <?php endif; ?>
                    <span class="side side-<?= e($trade['side']) ?>"><?= e($trade['side']) ?></span>
                </td>
            </tr>
            <tr>
                <th>Quantity</th><td><?= (int)$trade['quantity'] ?> contract<?= (int)$trade['quantity'] === 1 ? '' : 's' ?></td>
                <th>Account</th><td class="muted"><?= e($trade['account_name']) ?></td>
            </tr>
            <tr>
                <th>Entry (ET)</th><td><?= e(fmt_price($trade['entry_price'])) ?> &middot; <?= e(ny_time($trade['entry_at'])) ?></td>
                <th>Exit (ET)</th>
                <td><?= $trade['exit_at'] !== null ? e(fmt_price($trade['exit_price'])) . ' &middot; ' . e(ny_time($trade['exit_at'])) : '&mdash;' ?></td>
            </tr>
            <tr>
                <th>Source</th>
                <td><?= $trade['created_from'] === 'import' ? 'Imported (fills below)' : 'Manual entry' ?></td>
                <th>Recorded</th><td class="muted"><?= e(ny_time($trade['created_at'])) ?></td>
            </tr>
            </tbody>
        </table>
    </div>
</section>

<?php if ($tags): ?>
    <div class="tag-chips" style="margin-bottom: 18px;">
        <?php foreach ($tags as $tag): ?>
            <span class="tag-chip" style="color: <?= e($tag['color']) ?>; border-color: <?= e($tag['color']) ?>55;">
                <?= e($tag['name']) ?>
            </span>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ((string)($trade['notes'] ?? '') !== ''): ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head"><h2>Notes</h2></div>
        <div class="card-body" style="white-space: pre-wrap;"><?= e($trade['notes']) ?></div>
    </section>
<?php endif; ?>

<?php if ($screenshots): ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head"><h2>Screenshots</h2></div>
        <div class="card-body">
            <div class="shot-grid">
                <?php foreach ($screenshots as $shot): ?>
                    <div class="shot">
                        <img src="<?= url('/screenshots/' . rawurlencode((string)$shot['filename'])) ?>" alt="Trade screenshot">
                        <div class="shot-bar">
                            <span class="muted small"><?= e(ny_time($shot['created_at'], 'M j, Y')) ?></span>
                            <form method="post" action="<?= url('/trades/' . (int)$trade['id'] . '/screenshots/' . (int)$shot['id'] . '/delete') ?>"
                                  onsubmit="return confirm('Remove this screenshot?')">
                                <?= csrf_field() ?>
                                <button type="submit" title="Remove">&times;</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($fills): ?>
    <section class="card">
        <div class="card-head"><h2>Raw fills (import)</h2></div>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Time (ET)</th><th>Side</th><th class="num">Qty</th>
                    <th class="num">Price</th><th class="num">Commission</th><th>Broker exec ID</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($fills as $f): ?>
                    <tr>
                        <td><?= e(ny_time($f['executed_at'])) ?></td>
                        <td><span class="side side-<?= e($f['side']) ?>"><?= e($f['side']) ?></span></td>
                        <td class="num"><?= (int)$f['quantity'] ?></td>
                        <td class="num"><?= e(fmt_price($f['price'])) ?></td>
                        <td class="num"><?= fmt_money($f['commission']) ?></td>
                        <td class="muted mono"><?= e($f['broker_exec_id']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
