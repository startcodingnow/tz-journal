<?php
$title = 'Accounts · ' . $provider;
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <div class="month-head">
        <h1><?= e($provider) ?></h1>
        <a class="btn btn-sm" href="<?= url('/accounts') ?>">&lsaquo; All accounts</a>
        <a class="btn btn-sm" href="<?= url('/accounts/pnl') ?>">P&amp;L list</a>
    </div>
    <span class="muted">
        <?= count($accounts) ?> account<?= count($accounts) === 1 ? '' : 's' ?> &middot;
        <?= (int)$totalTrades ?> closed trade<?= (int)$totalTrades === 1 ? '' : 's' ?> &middot;
        net <span class="<?= pnl_class((float)$totalNet) ?>"><?= fmt_money($totalNet) ?></span> &middot; USD
        <?php if ($archived): ?>&middot; <span class="<?= $showArchived ? '' : 'muted' ?>"><?= count($archived) ?> archived</span><?php endif; ?>
    </span>
</div>

<div class="account-grid">
    <?php foreach ($accounts as $a): ?>
        <?php require __DIR__ . '/_account_card.php'; ?>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/_orders_card.php'; ?>

<?php require __DIR__ . '/_archived.php'; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
