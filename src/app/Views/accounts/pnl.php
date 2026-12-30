<?php
$title = 'Accounts P&L';
$u = require_login();
require __DIR__ . '/../layout/header.php';
$shownAccounts = count($accounts);
$shownLabel = $shownAccounts . ' account' . ($shownAccounts === 1 ? '' : 's');
$winRate = static fn (array $a): string => ($rate = \App\Services\AccountPnl::winRate($a)) !== null ? e((string)$rate) . '%' : '&mdash;';
$providerOrder = (array)($providerOrder ?? []);
$hasCustomOrder = !empty($hasCustomOrder);
$presetLabels = (array)($presetLabels ?? []);
$from = (string)($from ?? '');
$to = (string)($to ?? '');
$activePreset = (string)($activePreset ?? 'all');
$periodLabel = (string)($periodLabel ?? 'All-time');
$returnPath = (string)($returnPath ?? '/accounts/pnl');
$columnMeta = (array)($columnMeta ?? []);
$columnLayout = (array)($columnLayout ?? []);
if (!$columnLayout) {
    foreach (array_keys($columnMeta) as $key) {
        $columnLayout[] = ['key' => $key, 'visible' => true];
    }
}
$visibleColumns = [];
foreach ($columnLayout as $col) {
    if (!empty($col['visible']) && isset($columnMeta[$col['key']])) {
        $visibleColumns[] = (string)$col['key'];
    }
}
$periodQuery = $activeOnly ? [] : ['active' => '0'];
$quickUrl = static fn (string $key): string => url('/accounts/pnl?' . http_build_query(array_merge($periodQuery, ['preset' => $key])));
?>
<div class="page-head">
    <div class="month-head">
        <h1>Accounts P&amp;L</h1>
        <a class="btn btn-sm" href="<?= url('/accounts') ?>">&lsaquo; Accounts overview</a>
    </div>
    <span class="muted"><?= e($periodLabel) ?> realized journal P&amp;L &middot; USD</span>
</div>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-body" style="padding-bottom: 12px;">
        <form method="get" action="<?= url('/accounts/pnl') ?>" class="toolbar" style="margin-bottom: 0;">
            <label class="field" style="margin-bottom: 0;">
                <span>Account status <?= info_tip('Checked hides archived accounts from the list and totals. Unchecked includes every account, active and archived.', 'below') ?></span>
                <span style="display: inline-flex; align-items: center; gap: 8px; padding-top: 7px; flex-wrap: wrap;">
                    <input type="hidden" name="active" value="0">
                    <input type="checkbox" name="active" value="1" <?= $activeOnly ? 'checked' : '' ?>
                           onchange="this.form.submit()" style="width: auto;">
                    <span class="muted small">Only active accounts &mdash; archived included when unchecked</span>
                </span>
            </label>
            <label class="field" style="margin-bottom: 0; min-width: 130px;">
                <span>Closed from (ET)</span>
                <input type="date" name="from" value="<?= e($from) ?>">
            </label>
            <label class="field" style="margin-bottom: 0; min-width: 130px;">
                <span>Closed to (ET)</span>
                <input type="date" name="to" value="<?= e($to) ?>">
            </label>
            <button type="submit" class="btn btn-sm">Apply</button>
        </form>
        <div class="toolbar" style="margin-top: 14px; margin-bottom: 0; align-items: center;">
            <span class="muted small">Quick period (closed, ET):</span>
            <div class="quick-range-btns">
                <?php foreach ($presetLabels as $key => $label): ?>
                    <a class="btn btn-sm<?= $activePreset === $key ? ' btn-primary' : '' ?>"
                       href="<?= e($quickUrl($key)) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<?php if (count($providerOrder) > 1): ?>
<section class="card provider-order-card" id="provider-order" style="margin-bottom: 18px;">
    <div class="card-head">
        <h2>Provider order</h2>
        <div class="card-actions">
            <span class="muted small">Providers are listed in this order; accounts are sorted A&ndash;Z within each provider.</span>
            <?php if ($hasCustomOrder): ?>
                <form method="post" action="<?= url('/accounts/pnl/provider-order') ?>" style="margin: 0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset">
                    <input type="hidden" name="return" value="<?= e($returnPath) ?>">
                    <button type="submit" class="btn btn-sm">Reset to default</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body provider-order-list">
        <?php foreach ($providerOrder as $idx => $provider): ?>
            <div class="provider-order-item">
                <span class="provider-order-pos"><?= (int)$idx + 1 ?></span>
                <span class="provider-order-name"><?= e($provider) ?></span>
                <span class="provider-order-moves">
                    <form method="post" action="<?= url('/accounts/pnl/provider-order') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="move">
                        <input type="hidden" name="return" value="<?= e($returnPath) ?>">
                        <input type="hidden" name="provider" value="<?= e($provider) ?>">
                        <input type="hidden" name="direction" value="up">
                        <button type="submit" class="btn btn-sm" title="Move up"
                                aria-label="Move <?= e($provider) ?> up"
                                <?= $idx === 0 ? 'disabled' : '' ?>>&uarr;</button>
                    </form>
                    <form method="post" action="<?= url('/accounts/pnl/provider-order') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="move">
                        <input type="hidden" name="return" value="<?= e($returnPath) ?>">
                        <input type="hidden" name="provider" value="<?= e($provider) ?>">
                        <input type="hidden" name="direction" value="down">
                        <button type="submit" class="btn btn-sm" title="Move down"
                                aria-label="Move <?= e($provider) ?> down"
                                <?= $idx === count($providerOrder) - 1 ? 'disabled' : '' ?>>&darr;</button>
                    </form>
                </span>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<details class="card columns-card" id="columns-manager" style="margin-bottom: 18px;">
    <summary class="card-head" style="cursor: pointer;">
        <span style="font-size: 16px; font-weight: 700;">Columns</span>
        <span class="muted small">Drag to reorder or uncheck to hide &mdash; saved per user</span>
    </summary>
    <div class="card-body">
        <form method="post" action="<?= url('/accounts/pnl/columns') ?>" id="columnsForm">
            <?= csrf_field() ?>
            <input type="hidden" name="return" value="<?= e($returnPath) ?>">
            <input type="hidden" name="order" value="<?= e(implode(',', array_column($columnLayout, 'key'))) ?>">
            <div class="col-list" id="columnList">
                <?php foreach ($columnLayout as $col): ?>
                    <?php
                    $colKey = (string)$col['key'];
                    if (!isset($columnMeta[$colKey])) {
                        continue;
                    }
                    $meta = $columnMeta[$colKey];
                    $locked = $colKey === 'account';
                    ?>
                    <div class="col-item" data-col-key="<?= e($colKey) ?>"<?= $locked ? ' data-locked="1"' : '' ?>>
                        <span class="col-drag" title="<?= $locked ? 'Account is always first' : 'Drag to reorder' ?>">&#8942;&#8942;</span>
                        <label>
                            <input type="checkbox" name="visible[<?= e($colKey) ?>]" value="1"
                                   <?= !empty($col['visible']) ? 'checked' : '' ?>
                                   <?= $locked ? 'disabled' : '' ?>>
                            <span><?= e((string)$meta['label']) ?></span>
                        </label>
                        <?php if ($locked): ?>
                            <span class="muted small">fixed first</span>
                        <?php else: ?>
                            <span class="col-arrows">
                                <button type="button" class="btn btn-sm" data-move="up" title="Move up"
                                        aria-label="Move <?= e((string)$meta['label']) ?> up">&uarr;</button>
                                <button type="button" class="btn btn-sm" data-move="down" title="Move down"
                                        aria-label="Move <?= e((string)$meta['label']) ?> down">&darr;</button>
                            </span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top: 12px; display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="submit" name="action" value="save" class="btn btn-sm btn-primary">Save columns</button>
                <button type="submit" name="action" value="reset" class="btn btn-sm">Reset to default</button>
            </div>
        </form>
    </div>
</details>

<div class="totals-bar">
    <div class="totals-item">
        <span class="t-label">Accounts shown</span>
        <span class="t-value"><?= (int)$summary['accounts'] ?></span>
        <span class="t-sub">
            <?= (int)$summary['active'] ?> active
            <?php if ((int)$summary['archived'] > 0): ?> &middot; <?= (int)$summary['archived'] ?> archived included<?php endif; ?>
        </span>
    </div>
    <div class="totals-item">
        <span class="t-label">Closed trades</span>
        <span class="t-value"><?= (int)$summary['trades'] ?></span>
        <span class="t-sub"><?= (int)$summary['wins'] ?>W / <?= (int)$summary['losses'] ?>L<?= $summary['win_rate'] !== null ? ' &middot; ' . e((string)$summary['win_rate']) . '% win rate' : '' ?></span>
    </div>
    <div class="totals-item">
        <span class="t-label">Net P&amp;L</span>
        <span class="t-value <?= pnl_class((float)$summary['net_pnl']) ?>"><?= fmt_money($summary['net_pnl']) ?></span>
        <span class="t-sub">after commissions</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Gross P&amp;L</span>
        <span class="t-value <?= pnl_class((float)$summary['gross_pnl']) ?>"><?= fmt_money($summary['gross_pnl']) ?></span>
        <span class="t-sub">before commissions</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Commissions</span>
        <span class="t-value"><?= fmt_money($summary['commission']) ?></span>
        <span class="t-sub">paid on closed trades</span>
    </div>
    <div class="totals-item">
        <span class="t-label">Packages P&amp;L</span>
        <span class="t-value <?= pnl_class((float)$summary['packages_net']) ?>"><?= fmt_money($summary['packages_net']) ?></span>
        <span class="t-sub">tracked separately (Charts)</span>
    </div>
</div>

<section class="card">
    <div class="card-head">
        <h2>All accounts (<?= $shownAccounts ?>) &mdash; <?= e($periodLabel) ?></h2>
        <span class="muted small">
            <?php if ($providerOrder): ?>
                Provider order: <?= implode(' &rarr; ', array_map(static fn (string $p): string => e($p), $providerOrder)) ?> &middot;
            <?php endif; ?>
            accounts A&ndash;Z within provider &middot; packages not included in net
        </span>
    </div>
    <?php if ($accounts): ?>
        <div class="table-scroll">
            <table class="table accounts-pnl-table">
                <thead>
                <tr>
                    <?php foreach ($visibleColumns as $colKey): ?>
                        <?php $meta = $columnMeta[$colKey]; ?>
                        <th<?= !empty($meta['num']) ? ' class="num"' : '' ?>>
                            <?= e((string)$meta['label']) ?>
                            <?php if (!empty($meta['tip'])): ?>
                                <?= info_tip((string)$meta['tip'], (string)($meta['tip_pos'] ?? 'below')) ?>
                            <?php endif; ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($accounts as $a): ?>
                    <?php
                    $isArchived = (int)$a['is_active'] === 0;
                    $providerUrl = url('/accounts/' . rawurlencode((string)$a['provider']) . ($isArchived ? '?archived=1' : ''));
                    ?>
                    <tr class="<?= $isArchived ? 'row-archived' : '' ?>">
                        <?php foreach ($visibleColumns as $colKey): ?>
                            <?php if ($colKey === 'account'): ?>
                                <td>
                                    <a class="acct-name" href="<?= e($providerUrl) ?>"><?= e($a['name']) ?></a>
                                    <?php $acctStatus = (string)($a['account_status'] ?? 'active'); ?>
                                    <?php if ($acctStatus !== 'active'): ?>
                                        <?= acct_status_chip($acctStatus) ?>
                                    <?php elseif ($isArchived): ?>
                                        <span class="chip chip-archived">archived</span>
                                    <?php endif; ?>
                                    <?php if (($a['account_type'] ?? '') !== '' || ($a['evaluation_profit_target'] ?? null) !== null): ?>
                                        <div class="muted small">
                                            <?= e($a['account_type'] ?? '') ?>
                                            <?php if (($a['evaluation_profit_target'] ?? null) !== null): ?>
                                                <?= ($a['account_type'] ?? '') !== '' ? ' &middot; ' : '' ?>target <?= fmt_money($a['evaluation_profit_target']) ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            <?php elseif ($colKey === 'provider'): ?>
                                <td><a href="<?= e($providerUrl) ?>"><?= e($a['provider']) ?></a></td>
                            <?php elseif ($colKey === 'broker_account'): ?>
                                <td class="mono small"><?= e($a['broker_account_number']) ?></td>
                            <?php elseif ($colKey === 'gross_pnl'): ?>
                                <td class="num <?= pnl_class((float)$a['gross_pnl']) ?>"><?= fmt_money($a['gross_pnl']) ?></td>
                            <?php elseif ($colKey === 'net_pnl'): ?>
                                <td class="num <?= pnl_class((float)$a['net_pnl']) ?>"><strong><?= fmt_money($a['net_pnl']) ?></strong></td>
                            <?php elseif ($colKey === 'packages_pnl'): ?>
                                <td class="num <?= pnl_class((float)$a['packages_net']) ?>">
                                    <?= (int)$a['packages_n'] > 0 ? fmt_money($a['packages_net']) : '<span class="muted">&mdash;</span>' ?>
                                </td>
                            <?php elseif ($colKey === 'win_rate'): ?>
                                <td class="num"><?= $winRate($a) ?></td>
                            <?php elseif ($colKey === 'w_l'): ?>
                                <td class="num"><?= (int)$a['wins'] ?> / <?= (int)$a['losses'] ?></td>
                            <?php elseif ($colKey === 'closed'): ?>
                                <td class="num"><?= (int)$a['trades'] ?></td>
                            <?php elseif ($colKey === 'min_balance'): ?>
                                <td class="num"><?= ($a['minimum_balance'] ?? null) !== null ? fmt_money($a['minimum_balance']) : '<span class="muted">&mdash;</span>' ?></td>
                            <?php elseif ($colKey === 'dll'): ?>
                                <td class="num"><?= ($a['daily_loss_limit'] ?? null) !== null ? fmt_money($a['daily_loss_limit']) : '<span class="muted">&mdash;</span>' ?></td>
                            <?php elseif ($colKey === 'commissions'): ?>
                                <td class="num"><?= fmt_money($a['commission']) ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr>
                    <?php foreach ($visibleColumns as $colKey): ?>
                        <?php if ($colKey === 'account'): ?>
                            <td>Total &mdash; <?= e($shownLabel) ?></td>
                        <?php elseif ($colKey === 'gross_pnl'): ?>
                            <td class="num <?= pnl_class((float)$summary['gross_pnl']) ?>"><?= fmt_money($summary['gross_pnl']) ?></td>
                        <?php elseif ($colKey === 'net_pnl'): ?>
                            <td class="num <?= pnl_class((float)$summary['net_pnl']) ?>"><strong><?= fmt_money($summary['net_pnl']) ?></strong></td>
                        <?php elseif ($colKey === 'packages_pnl'): ?>
                            <td class="num <?= pnl_class((float)$summary['packages_net']) ?>"><?= fmt_money($summary['packages_net']) ?></td>
                        <?php elseif ($colKey === 'win_rate'): ?>
                            <td class="num"><?= $summary['win_rate'] !== null ? e((string)$summary['win_rate']) . '%' : '&mdash;' ?></td>
                        <?php elseif ($colKey === 'w_l'): ?>
                            <td class="num"><?= (int)$summary['wins'] ?> / <?= (int)$summary['losses'] ?></td>
                        <?php elseif ($colKey === 'closed'): ?>
                            <td class="num"><?= (int)$summary['trades'] ?></td>
                        <?php elseif ($colKey === 'commissions'): ?>
                            <td class="num"><?= fmt_money($summary['commission']) ?></td>
                        <?php else: ?>
                            <td></td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
                </tfoot>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No accounts to show.</strong><br>
            <?php if ($activeOnly): ?>
                No active accounts &mdash; uncheck &ldquo;Only active accounts&rdquo; to include archived ones.
            <?php else: ?>
                <a href="<?= url('/accounts') ?>">Create an account</a> or import a NinjaTrader export first.
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    var form = document.getElementById('columnsForm');
    if (!form) return;
    var list = document.getElementById('columnList');
    var orderInput = form.querySelector('input[name="order"]');
    function items() { return Array.prototype.slice.call(list.querySelectorAll('.col-item')); }
    function sync() {
        orderInput.value = items().map(function (el) { return el.dataset.colKey; }).join(',');
    }
    var dragEl = null;
    items().forEach(function (el) {
        if (el.dataset.locked === '1') return;
        var handle = el.querySelector('.col-drag');
        if (handle) {
            handle.addEventListener('mousedown', function () { el.setAttribute('draggable', 'true'); });
        }
        el.addEventListener('dragstart', function (e) {
            dragEl = el;
            el.classList.add('dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', el.dataset.colKey); } catch (_) {}
            }
        });
        el.addEventListener('dragend', function () {
            el.setAttribute('draggable', 'false');
            el.classList.remove('dragging');
            dragEl = null;
            sync();
        });
    });
    function afterElement(y) {
        var els = Array.prototype.slice.call(list.querySelectorAll('.col-item:not(.dragging)'));
        for (var i = 0; i < els.length; i++) {
            var box = els[i].getBoundingClientRect();
            if (y < box.top + box.height / 2) return els[i];
        }
        return null;
    }
    list.addEventListener('dragover', function (e) {
        if (!dragEl) return;
        e.preventDefault();
        var after = afterElement(e.clientY);
        var locked = list.querySelector('.col-item[data-locked="1"]');
        if (after === locked) {
            var next = locked.nextElementSibling;
            if (next !== dragEl) list.insertBefore(dragEl, next);
            return;
        }
        if (after === null) {
            list.appendChild(dragEl);
        } else if (after !== dragEl) {
            list.insertBefore(dragEl, after);
        }
    });
    list.addEventListener('drop', function (e) {
        if (!dragEl) return;
        e.preventDefault();
        sync();
        dragEl.setAttribute('draggable', 'false');
    });
    form.addEventListener('submit', sync);
    form.querySelectorAll('[data-move]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var item = btn.closest('.col-item');
            if (!item || item.dataset.locked === '1') return;
            if (btn.dataset.move === 'up') {
                var prev = item.previousElementSibling;
                if (prev && prev.dataset.locked !== '1') list.insertBefore(item, prev);
            } else {
                var next = item.nextElementSibling;
                if (next) list.insertBefore(next, item);
            }
            sync();
        });
    });
})();
</script>
<?php require __DIR__ . '/../layout/footer.php'; ?>
