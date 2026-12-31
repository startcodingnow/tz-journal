<?php
/** Partial: one active account card — included inside the foreach in provider.php; expects $a, $twrByAccount, $transfers */
$acctBaseFee = (float)config('fees.nt_commission_per_side', 0.39);
$acctAllInFee = $acctBaseFee + 0.55;
?>
        <section class="card">
            <div class="card-head">
                <h2><?= e($a['name']) ?></h2>
                <span style="display: flex; align-items: center; gap: 8px;">
                    <span class="chip"><?= e($a['provider']) ?></span>
                    <?php if ((int)($currentLeadId ?? 0) === (int)$a['id']): ?><span class="chip chip-lead" title="Current copy-trading lead account">Lead</span><?php endif; ?>
                    <?php if (($a['account_status'] ?? 'active') !== 'active'): ?><?= acct_status_chip((string)$a['account_status']) ?><?php endif; ?>
                    <form method="post" action="<?= url('/accounts/' . (int)$a['id'] . '/toggle-active') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm" title="Hide this account from lists and the dashboard">Archive</button>
                    </form>
                </span>
            </div>
            <div class="card-body">
                <div class="acct-meta">
                    <div>
                        <span class="muted small">Broker account <?= info_tip('The account number as reported by your broker or platform exports.', 'below') ?></span>
                        <div class="mono small"><?= e($a['broker_account_number']) ?></div>
                    </div>
                    <?php if (($a['account_type'] ?? '') !== ''): ?>
                        <div>
                            <span class="muted small">Account type</span>
                            <div class="small"><?= e($a['account_type']) ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if (strcasecmp((string)$a['provider'], 'NinjaTrader') !== 0): ?>
                        <div>
                            <span class="muted small">Daily loss limit (DLL) <?= info_tip('Daily Loss Limit — maximum loss allowed in one trading session.', 'below') ?></span>
                            <div class="mono small"><?= $a['daily_loss_limit'] !== null ? fmt_money($a['daily_loss_limit']) : '&mdash;' ?></div>
                        </div>
                        <div>
                            <span class="muted small">Min balance (MB) <?= info_tip('Minimum Balance — current account floor. Trailing accounts move it up as profits set new highs; update it from your prop dashboard when it changes.', 'below') ?></span>
                            <div class="mono small"><?= $a['minimum_balance'] !== null ? fmt_money($a['minimum_balance']) : '&mdash;' ?></div>
                        </div>
                        <div>
                            <span class="muted small">Eval target <?= info_tip('When closed-trade net P&L reaches this target, the account is marked Passed evaluation and archived automatically.', 'below') ?></span>
                            <div class="mono small"><?= ($a['evaluation_profit_target'] ?? null) !== null ? fmt_money($a['evaluation_profit_target']) : '&mdash;' ?></div>
                        </div>
                    <?php endif; ?>
                    <div>
                        <span class="muted small">Journal P&amp;L <?= info_tip('Realized net of journal trades (executions-grid imports + manual entries). NinjaTrader chart packages are tracked separately.', 'below') ?></span>
                        <div class="mono small <?= pnl_class((float)$a['net_pnl']) ?>"><?= fmt_money($a['net_pnl']) ?></div>
                    </div>
                    <div>
                        <span class="muted small">Closed trades</span>
                        <div class="mono small"><?= (int)$a['trades'] ?></div>
                    </div>
                    <?php if ((int)$a['packages_n'] > 0): ?>
                        <div>
                            <span class="muted small">Packages P&amp;L <?= info_tip('Sum of NinjaTrader trade-package results (TradePnL per package, see the Charts page). Not included in account value — chart packages are analysis objects, not journal trades.', 'below') ?></span>
                            <div class="mono small <?= pnl_class((float)$a['packages_net']) ?>"><?= fmt_money($a['packages_net']) ?></div>
                        </div>
                    <?php endif; ?>
                    <div>
                        <span class="muted small">Created (ET)</span>
                        <div class="mono small"><?= e(ny_time($a['created_at'], 'M j, Y')) ?></div>
                    </div>
                </div>

                <form method="post" action="<?= url('/accounts/' . (int)$a['id']) ?>" class="toolbar">
                    <?= csrf_field() ?>
                    <label class="field">
                        <span>Display name</span>
                        <input type="text" name="name" value="<?= e($a['name']) ?>" required maxlength="100">
                    </label>
                    <label class="field">
                        <span>Account type / plan <?= info_tip('Prop firm plan/account type, e.g. LucidFlex 50K Evaluation or Tradeify Select 50K Evaluation. When a Lucid evaluation (LFE…) passes, the new funded account (LFF…) is a separate account with a fresh initial balance.', 'below') ?></span>
                        <input type="text" name="account_type" value="<?= e($a['account_type'] ?? '') ?>" maxlength="80"
                               placeholder="e.g. LucidFlex 50K Evaluation">
                    </label>
                    <label class="field">
                        <span>Status <?= info_tip('Active = trading. Passed = evaluation passed (the funded account LFF… is separate and resets to the initial balance). Breached = hard drawdown breach. Closed = retired. Passed/breached/closed accounts are archived automatically.', 'below') ?></span>
                        <select name="account_status">
                            <?php foreach (['active' => 'Active', 'passed' => 'Passed evaluation', 'breached' => 'Breached', 'closed' => 'Closed'] as $statusKey => $statusLabel): ?>
                                <option value="<?= e($statusKey) ?>" <?= ($a['account_status'] ?? 'active') === $statusKey ? 'selected' : '' ?>><?= e($statusLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field">
                        <span>Commission mode</span>
                        <select name="commission_mode">
                            <option value="per_execution" <?= $a['commission_mode'] === 'per_execution' ? 'selected' : '' ?>>Per fill (sum entry + exit)</option>
                            <option value="round_turn_once" <?= $a['commission_mode'] === 'round_turn_once' ? 'selected' : '' ?>>Round turn (count once)</option>
                        </select>
                    </label>
                    <label class="field">
                        <span>Additional fee per side <?= info_tip('Fees your export does not carry, added per contract per fill at import. NinjaTrader Free plan micros: exchange + NFA + clearing $0.36 + $0.19 = $0.55 per side — the broker-commission-only export plus this matches the typical all-in ' . fmt_money($acctAllInFee) . ' per side.', 'below') ?></span>
                        <input type="number" name="extra_fee_per_side" min="0" step="0.01"
                               value="<?= $a['extra_fee_per_side'] !== null ? e(rtrim(rtrim(sprintf('%.2F', (float)$a['extra_fee_per_side']), '0'), '.')) : '' ?>"
                               placeholder="e.g. 0.55">
                    </label>
                    <label class="field">
                        <span>Fallback commission per side <?= info_tip('Used only when an execution-grid export reports 0/blank commission on a fill. Enter the broker base commission per side (e.g. 0.39 for NinjaTrader live, 0.50 for Lucid, 0.00 for commission-free sim accounts); the additional fee above is still added. Leave empty to keep the file value as-is.', 'below') ?></span>
                        <input type="number" name="fallback_commission_per_side" min="0" step="0.01"
                               value="<?= ($a['fallback_commission_per_side'] ?? null) !== null ? e(rtrim(rtrim(sprintf('%.2F', (float)$a['fallback_commission_per_side']), '0'), '.')) : '' ?>"
                               placeholder="e.g. 0.39">
                    </label>
                    <label class="field">
                        <span>Daily loss limit (DLL, optional) <?= info_tip('Daily Loss Limit — maximum loss allowed in one trading session. Hitting it is normally a soft breach (trading pauses until the next session), not an account failure.', 'below') ?></span>
                        <input type="number" name="daily_loss_limit" min="0" step="0.01"
                               value="<?= $a['daily_loss_limit'] !== null ? e(rtrim(rtrim(sprintf('%.2F', (float)$a['daily_loss_limit']), '0'), '.')) : '' ?>"
                               placeholder="e.g. 600">
                    </label>
                    <label class="field">
                        <span>Minimum balance (MB, optional) <?= info_tip('Minimum Balance — the current minimum balance floor for this account. Trailing accounts move it up as profits set new highs; update it from your prop dashboard when it changes.', 'below') ?></span>
                        <input type="number" name="minimum_balance" min="0" step="0.01"
                               value="<?= $a['minimum_balance'] !== null ? e(rtrim(rtrim(sprintf('%.2F', (float)$a['minimum_balance']), '0'), '.')) : '' ?>"
                               placeholder="e.g. 48000">
                    </label>
                    <label class="field">
                        <span>Evaluation profit target (optional) <?= info_tip('Auto-pass threshold for an evaluation account. When closed-trade net P&L reaches this amount (e.g. $3,000 for a 50K LucidFlex / Tradeify Select evaluation), the account is marked Passed evaluation and archived automatically. Leave empty to disable automation.', 'below') ?></span>
                        <input type="number" name="evaluation_profit_target" min="0" step="0.01"
                               value="<?= ($a['evaluation_profit_target'] ?? null) !== null ? e(rtrim(rtrim(sprintf('%.2F', (float)$a['evaluation_profit_target']), '0'), '.')) : '' ?>"
                               placeholder="e.g. 3000">
                    </label>
                    <label class="field">
                        <span>Starting balance (optional) <?= info_tip('The initial balance of this account. A funded account created after passing an evaluation starts over at its initial balance (e.g. $50,000 for LucidFlex 50K), not at the evaluation ending balance.', 'below') ?></span>
                        <input type="number" name="starting_balance" min="0" step="0.01"
                               value="<?= $a['starting_balance'] !== null ? e(rtrim(rtrim(sprintf('%.2F', (float)$a['starting_balance']), '0'), '.')) : '' ?>"
                               placeholder="e.g. 50000">
                    </label>
                    <label class="field">
                        <span>Funded on (optional) <?= info_tip('For funded accounts, the date the funded account started (a new account after passing an evaluation starts on its own date).', 'below') ?></span>
                        <input type="date" name="funded_at" value="<?= $a['funded_at'] !== null ? e((string)$a['funded_at']) : '' ?>">
                    </label>
                    <button type="submit" class="btn">Save</button>
                </form>

                <form method="post" action="<?= url('/accounts/' . (int)$a['id'] . '/clear') ?>" class="clear-form"
                      onsubmit="return confirm('Clear ALL trades and fills of <?= e($a['name']) ?>? This cannot be undone.')">
                    <?= csrf_field() ?>
                    <label class="field">
                        <span class="muted small">Clear trades &mdash; type the broker account number (or name) to confirm</span>
                        <input type="text" name="confirm" required autocomplete="off">
                    </label>
                    <button type="submit" class="btn btn-danger btn-sm">Clear trades of this account</button>
                </form>

                <div class="clear-form">
                    <?php if ($a['starting_balance'] !== null): ?>
                        <?php $accountValue = (float)$a['starting_balance'] + (float)$a['net_pnl'] + (float)$a['transfers_net']; ?>
                        <?php $acctTwr = $twrByAccount[(int)$a['id']] ?? null; ?>
                        <div class="acct-meta" style="margin-bottom: 12px;">
                            <div>
                                <span class="muted small">Starting balance <?= info_tip('The balance you entered when the account was funded — not P&L.', 'below') ?></span>
                                <div class="mono small"><?= fmt_money($a['starting_balance']) ?></div>
                            </div>
                            <div>
                                <span class="muted small">Funded on</span>
                                <div class="mono small"><?= $a['funded_at'] !== null ? e((string)$a['funded_at']) : '&mdash;' ?></div>
                            </div>
                            <div>
                                <span class="muted small">Cash flow <?= info_tip('Deposits minus withdrawals — changes the account value but never your trading P&L or return.', 'below') ?></span>
                                <div class="mono small <?= pnl_class((float)$a['transfers_net']) ?>"><?= fmt_money($a['transfers_net']) ?></div>
                            </div>
                            <div>
                                <span class="muted small">Account value <?= info_tip('Starting balance + journal P&L + deposits minus withdrawals. Chart packages are not included.', 'below') ?></span>
                                <div class="mono small <?= pnl_class($accountValue) ?>"><?= fmt_money($accountValue) ?></div>
                            </div>
                            <?php if ($acctTwr !== null): ?>
                                <div>
                                    <span class="muted small">Return % (TWR) <?= info_tip('Time-weighted return of journal trades since funding: the account life is split at every deposit and withdrawal, each stretch measured on the money at work, results chained. Flows never distort it.', 'below') ?></span>
                                    <div class="mono small <?= pnl_class((float)$acctTwr['twr_pct']) ?>"><?= e($acctTwr['twr_pct']) ?>%</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= url('/accounts/' . (int)$a['id'] . '/transfers') ?>" class="toolbar">
                        <?= csrf_field() ?>
                        <label class="field" style="min-width: 130px;">
                            <span>Transfer</span>
                            <select name="direction">
                                <option value="deposit">Deposit</option>
                                <option value="withdrawal">Withdrawal</option>
                            </select>
                        </label>
                        <label class="field" style="min-width: 140px;">
                            <span>Date</span>
                            <input type="date" name="transfer_date" required>
                        </label>
                        <label class="field" style="min-width: 110px;">
                            <span>Amount</span>
                            <input type="number" name="amount" min="0.01" step="0.01" required>
                        </label>
                        <label class="field" style="flex: 1; min-width: 120px;">
                            <span>Note (optional)</span>
                            <input type="text" name="note" maxlength="255">
                        </label>
                        <button type="submit" class="btn btn-sm">Add</button>
                    </form>

                    <?php $acctTransfers = array_values(array_filter(
                        $transfers[(int)$a['id']] ?? [],
                        static fn ($x): bool => ($x['kind'] ?? 'transfer') === 'transfer'
                    )); ?>
                    <?php $acctPayouts = array_values(array_filter(
                        $transfers[(int)$a['id']] ?? [],
                        static fn ($x): bool => ($x['kind'] ?? 'transfer') === 'payout'
                    )); ?>
                    <?php if ($acctTransfers): ?>
                        <?php foreach ($acctTransfers as $xfer): ?>
                            <div class="xfer-row">
                                <span class="mono muted small"><?= e((string)$xfer['transfer_date']) ?></span>
                                <span class="side <?= $xfer['direction'] === 'deposit' ? 'side-long' : 'side-short' ?>"><?= e($xfer['direction']) ?></span>
                                <span class="mono small <?= pnl_class($xfer['direction'] === 'deposit' ? (float)$xfer['amount'] : -(float)$xfer['amount']) ?>">
                                    <?= ($xfer['direction'] === 'deposit' ? '+' : '-') . fmt_money($xfer['amount']) ?>
                                </span>
                                <?php if ((string)($xfer['note'] ?? '') !== ''): ?>
                                    <span class="muted small" style="flex: 1; overflow: hidden; text-overflow: ellipsis;"><?= e((string)$xfer['note']) ?></span>
                                <?php endif; ?>
                                <form method="post" action="<?= url('/accounts/' . (int)$a['id'] . '/transfers/' . (int)$xfer['id'] . '/delete') ?>"
                                      onsubmit="return confirm('Remove this <?= e($xfer['direction']) ?>?')">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="xfer-del">&times;</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php $acctPayoutsPaid = array_sum(array_map('floatval', array_filter(
                        $acctPayouts,
                        static fn ($p): bool => ($p['payout_status'] ?? '') === 'paid'
                    ))); ?>
                    <?php if ($acctPayouts): ?>
                        <div class="acct-meta" style="margin: 14px 0 8px;">
                            <div>
                                <span class="muted small">Prop payouts <?= info_tip('Payouts requested from the prop firm on this account. Paid payouts count as withdrawals on the approval date — they reduce the account value and chain into the time-weighted return. Pending ones are recorded but do not count until approved.', 'below') ?></span>
                                <div class="mono small">
                                    <?= count($acctPayouts) ?> payout<?= count($acctPayouts) === 1 ? '' : 's' ?> &middot;
                                    <span class="side side-short"><?= fmt_money($acctPayoutsPaid) ?></span> paid
                                    <?php $payoutsPending = count(array_filter($acctPayouts, static fn ($p): bool => ($p['payout_status'] ?? '') === 'pending')); ?>
                                    <?php if ($payoutsPending > 0): ?> &middot; <span class="muted"><?= $payoutsPending ?> pending<?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php foreach ($acctPayouts as $p): ?>
                            <div class="xfer-row">
                                <span class="mono muted small">req <?= e((string)$p['request_date']) ?></span>
                                <span class="mono muted small">&rarr; <?= ($p['payout_status'] ?? '') === 'paid' ? e((string)$p['transfer_date']) : 'not approved' ?></span>
                                <span class="side <?= ($p['payout_status'] ?? '') === 'paid' ? 'side-long' : (($p['payout_status'] ?? '') === 'denied' ? 'side-short' : '') ?>"><?= e((string)$p['payout_status']) ?></span>
                                <span class="mono small <?= pnl_class(-(float)$p['amount']) ?>">&minus;<?= fmt_money($p['amount']) ?></span>
                                <form method="post" action="<?= url('/accounts/' . (int)$a['id'] . '/transfers/' . (int)$p['id'] . '/delete') ?>"
                                      onsubmit="return confirm('Remove this payout?')">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="xfer-del">&times;</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <form method="post" action="<?= url('/accounts/' . (int)$a['id'] . '/payouts') ?>" class="toolbar" style="margin-top: 10px;">
                        <?= csrf_field() ?>
                        <span class="muted small" style="align-self: center;">Payout:</span>
                        <label class="field" style="min-width: 130px;">
                            <span>Requested</span>
                            <input type="date" name="request_date" required>
                        </label>
                        <label class="field" style="min-width: 130px;">
                            <span>Approved <?= info_tip('The day the money moves. Required for status &ldquo;paid&rdquo;; leave empty while pending.', 'below') ?></span>
                            <input type="date" name="approval_date">
                        </label>
                        <label class="field" style="min-width: 110px;">
                            <span>Amount</span>
                            <input type="number" name="amount" min="0.01" step="0.01" required>
                        </label>
                        <label class="field" style="min-width: 110px;">
                            <span>Status</span>
                            <select name="status">
                                <option value="paid">Paid</option>
                                <option value="pending">Pending</option>
                                <option value="denied">Denied</option>
                            </select>
                        </label>
                        <button type="submit" class="btn btn-sm">Record payout</button>
                    </form>
                </div>
            </div>
        </section>
