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
                    <th>Account</th>
                    <th>Provider</th>
                    <th>Broker account</th>
                    <th class="num">DLL <?= info_tip('Daily Loss Limit — maximum loss allowed in one trading session. Hitting it is normally a soft breach: trading pauses until the next session, not an account failure.', 'below') ?></th>
                    <th class="num">Min balance <?= info_tip('Minimum Balance (MB) — current minimum balance floor for the account. Trailing floors move up as profits set new highs; update from the prop dashboard when it changes.', 'below') ?></th>
                    <th class="num">Closed</th>
                    <th class="num">W / L <?= info_tip('Winning vs losing closed trades in this account: a trade with net P&L above $0 is a win, below $0 a loss; breakeven trades count in neither.', 'below') ?></th>
                    <th class="num">Win rate</th>
                    <th class="num">Gross P&amp;L <?= info_tip('Total gross result of closed trades before commissions: price move × point value × quantity, summed across the account.', 'below') ?></th>
                    <th class="num">Commissions</th>
                    <th class="num">Net P&amp;L <?= info_tip('Total realized result after commissions: gross P&L minus commissions and extra per-side fees. This is the account\'s journal P&L.', 'below') ?></th>
                    <th class="num">Packages P&amp;L <?= info_tip('Sum of NinjaTrader chart trade-package results (TradePnL from the Charts page) for this account. Packages are tracked separately and are not included in Gross or Net P&L.', 'below-left') ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($accounts as $a): ?>
                    <?php
                    $isArchived = (int)$a['is_active'] === 0;
                    $providerUrl = url('/accounts/' . rawurlencode((string)$a['provider']) . ($isArchived ? '?archived=1' : ''));
                    ?>
                    <tr class="<?= $isArchived ? 'row-archived' : '' ?>">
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
                        <td>
                            <a href="<?= e($providerUrl) ?>"><?= e($a['provider']) ?></a>
                        </td>
                        <td class="mono small"><?= e($a['broker_account_number']) ?></td>
                        <td class="num"><?= ($a['daily_loss_limit'] ?? null) !== null ? fmt_money($a['daily_loss_limit']) : '<span class="muted">&mdash;</span>' ?></td>
                        <td class="num"><?= ($a['minimum_balance'] ?? null) !== null ? fmt_money($a['minimum_balance']) : '<span class="muted">&mdash;</span>' ?></td>
                        <td class="num"><?= (int)$a['trades'] ?></td>
                        <td class="num"><?= (int)$a['wins'] ?> / <?= (int)$a['losses'] ?></td>
                        <td class="num"><?= $winRate($a) ?></td>
                        <td class="num <?= pnl_class((float)$a['gross_pnl']) ?>"><?= fmt_money($a['gross_pnl']) ?></td>
                        <td class="num"><?= fmt_money($a['commission']) ?></td>
                        <td class="num <?= pnl_class((float)$a['net_pnl']) ?>"><strong><?= fmt_money($a['net_pnl']) ?></strong></td>
                        <td class="num <?= pnl_class((float)$a['packages_net']) ?>">
                            <?= (int)$a['packages_n'] > 0 ? fmt_money($a['packages_net']) : '<span class="muted">&mdash;</span>' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr>
                    <td colspan="5">Total &mdash; <?= e($shownLabel) ?></td>
                    <td class="num"><?= (int)$summary['trades'] ?></td>
                    <td class="num"><?= (int)$summary['wins'] ?> / <?= (int)$summary['losses'] ?></td>
                    <td class="num"><?= $summary['win_rate'] !== null ? e((string)$summary['win_rate']) . '%' : '&mdash;' ?></td>
                    <td class="num <?= pnl_class((float)$summary['gross_pnl']) ?>"><?= fmt_money($summary['gross_pnl']) ?></td>
                    <td class="num"><?= fmt_money($summary['commission']) ?></td>
                    <td class="num <?= pnl_class((float)$summary['net_pnl']) ?>"><strong><?= fmt_money($summary['net_pnl']) ?></strong></td>
                    <td class="num <?= pnl_class((float)$summary['packages_net']) ?>"><?= fmt_money($summary['packages_net']) ?></td>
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
<?php require __DIR__ . '/../layout/footer.php'; ?>
