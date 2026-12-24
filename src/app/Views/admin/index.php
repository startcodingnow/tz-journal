<?php
$title = 'Admin · Members';
$u = require_admin();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <div class="month-head">
        <h1>Members</h1>
        <a class="btn btn-sm" href="<?= url('/admin/database') ?>">Database <?= info_tip('Storage usage: table sizes, exact row counts, market-bar coverage, per-user data footprint, imports, disk uploads.') ?></a>
        <a class="btn btn-sm" href="<?= url('/admin/instruments') ?>">Instruments</a>
    </div>
    <a class="btn btn-sm btn-primary" href="<?= url('/admin/users/new') ?>">+ Add member</a>
</div>

<section class="card">
    <div class="card-head"><h2>All users</h2></div>
    <div class="table-scroll">
        <table class="table">
            <thead>
            <tr>
                <th>Name</th><th>Email</th><th>Role</th><th>Status</th>
                <th class="num">Closed trades</th><th class="num">Net P&amp;L</th>
                <th class="num">Accounts</th><th>Last trade (ET)</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $usr): ?>
                <tr>
                    <td><a href="<?= url('/admin/user/' . (int)$usr['id']) ?>"><?= e($usr['name']) ?></a></td>
                    <td class="muted"><?= e($usr['email']) ?></td>
                    <td><?php if ($usr['role'] === 'admin'): ?><span class="badge">admin</span><?php else: ?><span class="muted small">member</span><?php endif; ?></td>
                    <td><?= (int)$usr['is_active'] === 1 ? '<span class="side side-long">active</span>' : '<span class="side side-short">disabled</span>' ?></td>
                    <td class="num"><?= (int)$usr['trades'] ?></td>
                    <td class="num <?= pnl_class((float)$usr['net_pnl']) ?>"><?= fmt_money($usr['net_pnl']) ?></td>
                    <td class="num"><?= (int)$usr['accounts'] ?></td>
                    <td class="muted"><?= $usr['last_trade'] !== null ? e(ny_time($usr['last_trade'], 'M j, Y')) : '&mdash;' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<p class="muted small" style="margin-top: 14px;">
    Members only ever see their own trades. As the admin you can review each member's journal,
    reset their password or deactivate them — their data is kept either way.
</p>
<?php require __DIR__ . '/../layout/footer.php'; ?>
