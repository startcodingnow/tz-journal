<?php
$title = 'Member · ' . $member['name'];
$u = require_admin();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>
        <?= e($member['name']) ?>
        <?php if ($member['role'] === 'admin'): ?><span class="badge">admin</span><?php endif; ?>
        <?php if ((int)$member['is_active'] === 0): ?><span class="side side-short">disabled</span><?php endif; ?>
    </h1>
    <a class="btn btn-sm" href="<?= url('/admin') ?>">&lsaquo; All members</a>
</div>

<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Net P&amp;L</span>
        <span class="stat-value <?= pnl_class((float)$stats['net_pnl']) ?>"><?= fmt_money($stats['net_pnl']) ?></span>
        <span class="stat-sub"><?= (int)$stats['trades'] ?> closed trades</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Win rate</span>
        <span class="stat-value"><?= $stats['win_rate'] !== null ? e($stats['win_rate']) . '%' : '&mdash;' ?></span>
        <span class="stat-sub"><?= (int)$stats['wins'] ?>W / <?= (int)$stats['losses'] ?>L</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Profit factor</span>
        <span class="stat-value"><?= $stats['profit_factor'] !== null ? e($stats['profit_factor']) : ($stats['gross_profit'] > 0 ? '&infin;' : '&mdash;') ?></span>
        <span class="stat-sub">gross win &divide; gross loss</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Commissions</span>
        <span class="stat-value"><?= fmt_money($stats['commission']) ?></span>
        <span class="stat-sub">paid on closed trades</span>
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>Accounts</h2></div>
    <?php if ($accounts): ?>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Name</th><th>Provider</th><th>Broker account</th><th>Commission mode</th></tr></thead>
                <tbody>
                <?php foreach ($accounts as $a): ?>
                    <tr>
                        <td><?= e($a['name']) ?></td>
                        <td class="muted"><?= e($a['provider']) ?></td>
                        <td class="muted mono"><?= e($a['broker_account_number']) ?></td>
                        <td class="muted"><?= e($a['commission_mode']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">No accounts yet.</div>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>Recent trades</h2></div>
    <?php if ($recent): ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Closed (ET)</th><th>Symbol</th><th>Side</th><th class="num">Qty</th>
                    <th class="num">Entry</th><th class="num">Exit</th><th class="num">Net P&amp;L</th><th>Account</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recent as $t): ?>
                    <tr>
                        <td><?= e(ny_time($t['is_open'] ? $t['entry_at'] : $t['exit_at'], 'M j, H:i')) ?></td>
                        <td class="symbol"><?= e($t['symbol']) ?></td>
                        <td><span class="side side-<?= e($t['side']) ?>"><?= e($t['side']) ?></span></td>
                        <td class="num"><?= (int)$t['quantity'] ?></td>
                        <td class="num"><?= e(fmt_price($t['entry_price'])) ?></td>
                        <td class="num"><?= e(fmt_price($t['exit_price'])) ?></td>
                        <td class="num <?= pnl_class((float)$t['net_pnl']) ?>"><?= $t['is_open'] ? '&mdash;' : fmt_money($t['net_pnl']) ?></td>
                        <td class="muted"><?= e($t['account_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">No trades yet.</div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-head"><h2>Management</h2></div>
    <div class="card-body" style="display: flex; flex-wrap: wrap; gap: 24px; align-items: flex-end;">
        <form method="post" action="<?= url('/admin/users/' . (int)$member['id'] . '/reset') ?>">
            <?= csrf_field() ?>
            <label class="field" style="margin-bottom: 6px;">
                <span>New password (user sets their own on next login)</span>
                <input type="password" name="password" required autocomplete="new-password" style="min-width: 240px;">
            </label>
            <?= password_policy_hint() ?>
            <button type="submit" class="btn" style="margin-top: 8px;">Reset password</button>
        </form>
        <form method="post" action="<?= url('/admin/users/' . (int)$member['id'] . '/toggle') ?>"
              onsubmit="return confirm('<?= (int)$member['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?> <?= e($member['name']) ?>?')">
            <?= csrf_field() ?>
            <button type="submit" class="btn <?= (int)$member['is_active'] === 1 ? 'btn-danger' : 'btn-primary' ?>">
                <?= (int)$member['is_active'] === 1 ? 'Deactivate member' : 'Reactivate member' ?>
            </button>
        </form>
    </div>
</section>

<section class="card" style="margin-top: 18px; border-color: rgba(240, 82, 79, .45);">
    <div class="card-head"><h2 style="color: var(--red);">Danger zone</h2></div>
    <div class="card-body">
        <p class="muted small" style="margin-top: 0;">
            Permanently deletes <strong>all trading data</strong> of <?= e($member['name']) ?>: trades, raw fills,
            accounts, imports, tags and screenshots. The login itself stays intact — the journal simply starts
            empty and can be refilled by re-importing. This cannot be undone.
        </p>
        <form method="post" action="<?= url('/admin/users/' . (int)$member['id'] . '/wipe') ?>">
            <?= csrf_field() ?>
            <label class="field" style="max-width: 380px;">
                <span>Type <strong><?= e($member['name']) ?></strong> to confirm</span>
                <input type="text" name="confirm" required autocomplete="off">
            </label>
            <button type="submit" class="btn btn-danger">Delete all trading data</button>
        </form>
    </div>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
