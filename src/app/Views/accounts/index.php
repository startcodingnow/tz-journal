<?php
$title = 'Accounts';
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Accounts</h1>
    <div class="card-actions">
        <span class="muted">Grouped by broker provider &mdash; click one to manage its accounts</span>
        <a class="btn btn-sm btn-primary" href="<?= url('/accounts/pnl') ?>">Accounts P&amp;L list</a>
    </div>
</div>

<?php require __DIR__ . '/_lead_history.php'; ?>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>Add account manually</h2></div>
    <form method="post" action="<?= url('/accounts') ?>" class="card-body toolbar">
        <?= csrf_field() ?>
        <label class="field">
            <span>Display name</span>
            <input type="text" name="name" required maxlength="100" placeholder="e.g. Swing &mdash; Interactive Brokers">
        </label>
        <label class="field">
            <span>Provider (optional)</span>
            <input type="text" name="provider" maxlength="50" placeholder="e.g. Interactive Brokers">
        </label>
        <label class="field">
            <span>Broker account number (optional)</span>
            <input type="text" name="broker_account_number" maxlength="64" placeholder="auto-generated if empty">
        </label>
        <label class="field">
            <span>Commission mode</span>
            <select name="commission_mode">
                <option value="per_execution">Per fill &mdash; sum entry + exit commissions</option>
                <option value="round_turn_once">Round turn &mdash; file repeats the fee, count once</option>
            </select>
        </label>
        <button type="submit" class="btn btn-primary">Add account</button>
    </form>
</section>

<?php if ($providers): ?>
<div class="provider-grid">
    <?php foreach ($providers as $p): ?>
        <a class="provider-card" href="<?= url('/accounts/' . rawurlencode((string)$p['provider'])) ?>">
            <span class="p-arrow">&rsaquo;</span>
            <span class="p-name"><?= e($p['provider']) ?></span>
            <span class="p-meta muted">
                <?= (int)$p['accounts'] ?> account<?= (int)$p['accounts'] === 1 ? '' : 's' ?> &middot;
                <?= (int)$p['trades'] ?> closed trade<?= (int)$p['trades'] === 1 ? '' : 's' ?>
                <?php if ((int)$p['archived'] > 0): ?> &middot; <?= (int)$p['archived'] ?> archived<?php endif; ?>
            </span>
            <span class="p-net <?= pnl_class((float)$p['net_pnl']) ?>"><?= fmt_money($p['net_pnl']) ?></span>
        </a>
    <?php endforeach; ?>
</div>
<?php else: ?>
<section class="card">
    <div class="empty" style="margin: 0; border: 0;">
        <strong>No accounts yet.</strong><br>
        Import a NinjaTrader export and accounts are created for you &mdash; or add one manually above
        to log trades by hand.
    </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
