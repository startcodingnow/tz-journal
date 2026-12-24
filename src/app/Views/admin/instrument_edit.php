<?php
$title = 'Admin · Edit instrument';
$u = require_admin();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <div class="month-head">
        <h1>Edit instrument</h1>
        <a class="btn btn-sm" href="<?= url('/admin/instruments') ?>">&lsaquo; Instruments</a>
    </div>
    <span class="muted">Changes apply to new imports and manual entries; existing trades keep stored P&amp;L</span>
</div>

<?php if ($errors): ?>
    <ul class="error-list" style="margin: 0 0 18px;">
        <?php foreach ($errors as $err): ?>
            <li><?= e($err) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head">
        <h2><?= e($instrument['symbol']) ?> &mdash; <?= e($instrument['name']) ?></h2>
        <form method="post" action="<?= url('/admin/instruments/' . (int)$instrument['id'] . '/toggle') ?>" class="inline-form">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm"><?= (int)$instrument['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?></button>
        </form>
    </div>
    <form method="post" action="<?= url('/admin/instruments/' . (int)$instrument['id']) ?>" class="card-body">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label class="field">
                <span>Symbol</span>
                <input type="text" name="symbol" required maxlength="20" value="<?= e($old['symbol']) ?>">
            </label>
            <label class="field">
                <span>Name</span>
                <input type="text" name="name" required maxlength="100" value="<?= e($old['name']) ?>">
            </label>
            <label class="field">
                <span>Exchange</span>
                <input type="text" name="exchange" maxlength="20" value="<?= e($old['exchange']) ?>">
            </label>
            <label class="field">
                <span>Point value (USD per 1.0 point)</span>
                <input type="number" name="point_value" required min="0.0001" step="any" value="<?= e($old['point_value']) ?>">
            </label>
            <label class="field">
                <span>Tick size (points)</span>
                <input type="number" name="tick_size" required min="0.0001" step="any" value="<?= e($old['tick_size']) ?>">
            </label>
        </div>
        <div class="row-actions">
            <button type="submit" class="btn btn-primary">Save changes</button>
            <a class="btn" href="<?= url('/admin/instruments') ?>">Cancel</a>
        </div>
    </form>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
