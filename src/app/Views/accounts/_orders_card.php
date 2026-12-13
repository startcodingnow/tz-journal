<?php
/** Partial: the Orders & costs card — expects $provider, $orders, $ordersCost, $payoutsPaid */
?>
<section class="card" style="margin-top: 18px;">
    <div class="card-head">
        <h2>Orders &amp; costs</h2>
        <span class="muted small">Eval purchases, resets, add-ons &mdash; never affect account value or return</span>
    </div>
    <div class="card-body">
        <form method="get" action="<?= url('/accounts/' . rawurlencode($provider) . '/export') ?>" class="toolbar" style="margin-top: 0; margin-bottom: 10px;">
            <span class="muted small" style="align-self: center;"><?= info_tip('CSV download of this provider\'s payouts and expenses for a period — semicolon-separated, comma decimals with two places (1225,38), all fields quoted. Empty dates = everything.', 'below') ?></span>
            <span class="muted small" style="align-self: center;">Tax export:</span>
            <label class="field" style="margin-bottom: 0; min-width: 90px;">
                <span>Year</span>
                <?php $taxYear = (int)(new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y'); ?>
                <select id="taxYear">
                    <option value="">&mdash;</option>
                    <option value="<?= $taxYear ?>"><?= $taxYear ?></option>
                    <option value="<?= $taxYear - 1 ?>"><?= $taxYear - 1 ?></option>
                    <option value="<?= $taxYear - 2 ?>"><?= $taxYear - 2 ?></option>
                </select>
            </label>
            <label class="field" style="margin-bottom: 0; min-width: 120px;">
                <span>From</span>
                <input type="date" name="from">
            </label>
            <label class="field" style="margin-bottom: 0; min-width: 120px;">
                <span>To</span>
                <input type="date" name="to">
            </label>
            <button type="submit" class="btn btn-sm" style="height: 33px;">Download CSV</button>
        </form>
        <script>
        (function () {
            var sel = document.getElementById('taxYear');
            if (!sel) { return; }
            var form = sel.closest('form');
            var from = form ? form.querySelector('[name="from"]') : null;
            var to = form ? form.querySelector('[name="to"]') : null;
            sel.addEventListener('change', function () {
                if (!from || !to) { return; }
                if (sel.value === '') {
                    from.value = '';
                    to.value = '';
                    return;
                }
                from.value = sel.value + '-01-01';
                to.value = sel.value + '-12-31';
            });
        })();
        </script>
        <?php if ($orders): ?>
            <?php $netPosition = $payoutsPaid - $ordersCost; ?>
            <div class="acct-meta" style="margin-bottom: 12px;">
                <div>
                    <span class="muted small">Net costs <?= info_tip('Everything you paid this provider: evaluation purchases, resets, add-ons. Refunds count back — a refunded order reduces the sum. Provider-level on purpose — the billing history carries no account number.', 'below') ?></span>
                    <div class="mono small"><?= $ordersCost > 0 ? '&minus;' : ($ordersCost < 0 ? '+' : '') ?><?= fmt_money(abs($ordersCost)) ?></div>
                </div>
                <div>
                    <span class="muted small">Payouts received <?= info_tip('Sum of paid prop payouts across this provider\'s accounts.', 'below') ?></span>
                    <div class="mono small">+<?= fmt_money($payoutsPaid) ?></div>
                </div>
                <div>
                    <span class="muted small">Net position <?= info_tip('Payouts received minus costs paid. Negative means the prop firm is still ahead of you.', 'below') ?></span>
                    <div class="mono small <?= pnl_class($netPosition) ?>"><?= ($netPosition >= 0 ? '+' : '&minus;') . fmt_money(abs($netPosition)) ?></div>
                </div>
            </div>
            <div class="table-scroll">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Status</th>
                            <th style="text-align: right;">Amount</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td class="mono small"><?= $o['order_ref'] !== null ? '#' . e((string)$o['order_ref']) : '&mdash;' ?></td>
                                <td class="mono small"><?= e((string)$o['order_date']) ?></td>
                                <td>
                                    <?= e((string)$o['product']) ?>
                                    <?php if ((string)($o['note'] ?? '') !== ''): ?>
                                        <span class="muted small">&middot; <?= e((string)$o['note']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="side <?= ($o['status'] === 'completed' || $o['status'] === 'refunded') ? 'side-long' : 'side-short' ?>"><?= e((string)$o['status']) ?></span></td>
                                <td class="mono small" style="text-align: right;">&minus;<?= fmt_money((float)$o['amount']) ?></td>
                                <td style="text-align: right;">
                                    <form method="post" action="<?= url('/accounts/orders/' . (int)$o['id'] . '/delete') ?>"
                                          onsubmit="return confirm('Remove this order?')">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="xfer-del">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= url('/accounts/' . rawurlencode($provider) . '/orders') ?>" class="toolbar" style="margin-top: <?= $orders ? '14px' : '0' ?>;">
            <?= csrf_field() ?>
            <label class="field" style="min-width: 110px;">
                <span>Order # <?= info_tip('Optional — with it, re-entering the same order never duplicates. Leave empty for one-off costs.', 'below') ?></span>
                <input type="text" name="order_ref" maxlength="64" placeholder="e.g. 13488509">
            </label>
            <label class="field" style="min-width: 130px;">
                <span>Date</span>
                <input type="date" name="order_date" required>
            </label>
            <label class="field" style="flex: 1; min-width: 180px;">
                <span>Product</span>
                <input type="text" name="product" maxlength="255" required placeholder="e.g. LucidFlex Reset 50K NT_TDV">
            </label>
            <label class="field" style="min-width: 100px;">
                <span>Amount</span>
                <input type="number" name="amount" min="0.01" step="0.01" required>
            </label>
            <label class="field" style="min-width: 110px;">
                <span>Status</span>
                <select name="status">
                    <option value="completed">Completed</option>
                    <option value="refunded">Refunded</option>
                    <option value="pending">Pending</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </label>
            <label class="field" style="min-width: 110px;">
                <span>Payment (optional)</span>
                <input type="text" name="payment_method" maxlength="50" placeholder="e.g. Credit Card">
            </label>
            <button type="submit" class="btn btn-sm">Record order</button>
        </form>
    </div>
</section>
