<?php
$title = 'Admin · Instruments';
$u = require_admin();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <div class="month-head">
        <h1>Instruments</h1>
        <a class="btn btn-sm" href="<?= url('/admin') ?>">&lsaquo; Members</a>
    </div>
    <span class="muted">Contract specs used to compute P&amp;L for imports and manual trades</span>
</div>

<?php if ($errors): ?>
    <ul class="error-list" style="margin: 0 0 18px;">
        <?php foreach ($errors as $err): ?>
            <li><?= e($err) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>All instruments</h2></div>
    <div class="table-scroll">
        <table class="table">
            <thead>
            <tr>
                <th>Symbol</th><th>Name</th><th>Exchange</th>
                <th class="num">Point value</th><th class="num">Tick size</th>
                <th>Status</th><th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($instruments as $inst): ?>
                <tr>
                    <td class="symbol"><?= e($inst['symbol']) ?></td>
                    <td><?= e($inst['name']) ?></td>
                    <td class="muted"><?= e($inst['exchange']) ?></td>
                    <td class="num mono"><?= e(fmt_money($inst['point_value'])) ?>/pt</td>
                    <td class="num mono"><?= e(fmt_price($inst['tick_size'])) ?></td>
                    <td>
                        <?php if ((int)$inst['is_active'] === 1): ?>
                            <span class="side side-long">active</span>
                        <?php else: ?>
                            <span class="side side-short">inactive</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="row-actions">
                            <a class="btn btn-sm" href="<?= url('/admin/instruments/' . (int)$inst['id']) ?>">Edit</a>
                            <form method="post" action="<?= url('/admin/instruments/' . (int)$inst['id'] . '/toggle') ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm"><?= (int)$inst['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-head"><h2>Add instrument</h2></div>
    <form method="post" action="<?= url('/admin/instruments') ?>" class="card-body">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label class="field">
                <span>Symbol</span>
                <input type="text" name="symbol" required maxlength="20" placeholder="e.g. MNQ" value="<?= e($old['symbol']) ?>">
            </label>
            <label class="field">
                <span>Name</span>
                <input type="text" name="name" required maxlength="100" placeholder="e.g. Micro E-mini Nasdaq-100" value="<?= e($old['name']) ?>">
            </label>
            <label class="field">
                <span>Exchange</span>
                <input type="text" name="exchange" maxlength="20" placeholder="CME" value="<?= e($old['exchange']) ?>">
            </label>
            <label class="field">
                <span>Point value (USD per 1.0 point)</span>
                <input type="number" name="point_value" required min="0.0001" step="any" placeholder="2.00" value="<?= e($old['point_value']) ?>">
            </label>
            <label class="field">
                <span>Tick size (points)</span>
                <input type="number" name="tick_size" required min="0.0001" step="any" placeholder="0.25" value="<?= e($old['tick_size']) ?>">
            </label>
        </div>
        <p class="muted small">
            Migrated / deleted instruments can be deactivated instead of removed — existing trades and imports keep
            their historical specs. Currency is USD-only.
        </p>
        <button type="submit" class="btn btn-primary">Add instrument</button>
    </form>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
