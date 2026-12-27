<?php
/** Partial: archived accounts section (complete if-block) — expects $archived, $showArchived, $provider, $transfers. */
?>
<?php if ($archived): ?>
    <?php if (!$showArchived): ?>
        <div style="margin-top: 18px;">
            <a class="btn btn-sm" href="<?= url('/accounts/' . rawurlencode($provider)) ?>?archived=1">
                Show <?= count($archived) ?> archived account<?= count($archived) === 1 ? '' : 's' ?>
            </a>
        </div>
    <?php else: ?>
        <div class="page-head" style="margin-top: 26px;">
            <h2 style="margin: 0;">Archived (<?= count($archived) ?>)</h2>
            <a class="btn btn-sm" href="<?= url('/accounts/' . rawurlencode($provider)) ?>">Hide archived</a>
        </div>
        <div class="account-grid">
            <?php foreach ($archived as $a): ?>
                <section class="card" style="opacity: 0.65;">
                    <div class="card-head">
                        <h2><?= e($a['name']) ?></h2>
                        <span style="display: flex; align-items: center; gap: 8px;">
                            <span class="chip">archived</span>
                            <?= acct_status_chip((string)($a['account_status'] ?? 'active')) ?>
                            <form method="post" action="<?= url('/accounts/' . (int)$a['id'] . '/toggle-active') ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-primary">Restore</button>
                            </form>
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="acct-meta">
                            <div>
                                <span class="muted small">Broker account</span>
                                <div class="mono small"><?= e($a['broker_account_number']) ?></div>
                            </div>
                            <?php if (($a['account_type'] ?? '') !== ''): ?>
                                <div>
                                    <span class="muted small">Account type</span>
                                    <div class="small"><?= e($a['account_type']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if ($a['daily_loss_limit'] !== null): ?>
                                <div>
                                    <span class="muted small">DLL</span>
                                    <div class="mono small"><?= fmt_money($a['daily_loss_limit']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (($a['minimum_balance'] ?? null) !== null): ?>
                                <div>
                                    <span class="muted small">Min balance (MB)</span>
                                    <div class="mono small"><?= fmt_money($a['minimum_balance']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (($a['evaluation_profit_target'] ?? null) !== null): ?>
                                <div>
                                    <span class="muted small">Eval target</span>
                                    <div class="mono small"><?= fmt_money($a['evaluation_profit_target']) ?></div>
                                </div>
                            <?php endif; ?>
                            <div>
                                <span class="muted small">Journal P&amp;L</span>
                                <div class="mono small <?= pnl_class((float)$a['net_pnl']) ?>"><?= fmt_money($a['net_pnl']) ?></div>
                            </div>
                            <div>
                                <span class="muted small">Closed trades</span>
                                <div class="mono small"><?= (int)$a['trades'] ?></div>
                            </div>
                            <?php if ((int)$a['packages_n'] > 0): ?>
                                <div>
                                    <span class="muted small">Packages P&amp;L</span>
                                    <div class="mono small <?= pnl_class((float)$a['packages_net']) ?>"><?= fmt_money($a['packages_net']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php $archPaid = array_sum(array_map('floatval', array_filter(
                                $transfers[(int)$a['id']] ?? [],
                                static fn ($p): bool => ($p['kind'] ?? 'transfer') === 'payout' && ($p['payout_status'] ?? '') === 'paid'
                            ))); ?>
                            <?php if ($archPaid > 0): ?>
                                <div>
                                    <span class="muted small">Payouts paid</span>
                                    <div class="mono small"><?= fmt_money($archPaid) ?></div>
                                </div>
                            <?php endif; ?>
                            <div>
                                <span class="muted small">Archived accounts keep their trades</span>
                                <div class="muted small">Totals and insights still include them when you switch off &ldquo;Only active&rdquo; on the Dashboard.</div>
                            </div>
                        </div>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
