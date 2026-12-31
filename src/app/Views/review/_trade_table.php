<?php
$rows = (array)($rows ?? []);
$showAccountColumn = !empty($showAccountColumn);
$rankMode = (string)($rankMode ?? 'best');
$limit = (int)($limit ?? 10);
?>
<div class="table-scroll">
    <table class="table review-table">
        <thead>
        <tr>
            <th class="num">#</th>
            <th>Closed (ET)</th>
            <?php if ($showAccountColumn): ?><th>Account</th><?php endif; ?>
            <th>Symbol</th>
            <th>Side</th>
            <th class="num">Qty</th>
            <th class="num">Entry</th>
            <th class="num">Exit</th>
            <th class="num">Duration</th>
            <th class="num">Points</th>
            <th class="num">Gross</th>
            <th class="num">Comm.</th>
            <th class="num">Net P&amp;L</th>
            <th class="num">R</th>
            <th>Tags</th>
            <th>Notes</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $i => $t): ?>
            <tr>
                <td class="num muted"><?= (int)$i + 1 ?></td>
                <td class="mono small"><?= e(ny_time($t['exit_at'] ?? null, 'M j, Y H:i')) ?></td>
                <?php if ($showAccountColumn): ?><td><?= e($t['account_name'] ?? '') ?></td><?php endif; ?>
                <td class="symbol"><?= e($t['symbol'] ?? '') ?></td>
                <td><span class="side <?= ($t['side'] ?? '') === 'long' ? 'side-long' : 'side-short' ?>"><?= e($t['side'] ?? '') ?></span></td>
                <td class="num"><?= (int)($t['quantity'] ?? 0) ?></td>
                <td class="num mono"><?= e(fmt_price($t['entry_price'] ?? null)) ?></td>
                <td class="num mono"><?= e(fmt_price($t['exit_price'] ?? null)) ?></td>
                <td class="num"><?= fmt_duration(isset($t['duration_seconds']) ? (int)$t['duration_seconds'] : null) ?></td>
                <td class="num"><?= e(fmt_points($t['points'] ?? 0)) ?></td>
                <td class="num <?= pnl_class((float)($t['gross_pnl'] ?? 0)) ?>"><?= fmt_money($t['gross_pnl'] ?? 0) ?></td>
                <td class="num"><?= fmt_money($t['commission'] ?? 0) ?></td>
                <td class="num <?= pnl_class((float)($t['net_pnl'] ?? 0)) ?>"><strong><?= fmt_money($t['net_pnl'] ?? 0) ?></strong></td>
                <td class="num">
                    <?= ($t['r_multiple'] ?? null) !== null ? e(number_format((float)$t['r_multiple'], 2)) . 'R' : '<span class="muted">&mdash;</span>' ?>
                </td>
                <td class="small"><?= ($t['tags'] ?? '') !== '' ? e((string)$t['tags']) : '<span class="muted">&mdash;</span>' ?></td>
                <td class="small review-note"><?= ($t['notes'] ?? '') !== '' ? e(mb_strimwidth((string)$t['notes'], 0, 60, '…')) : '<span class="muted">&mdash;</span>' ?></td>
                <td><a class="btn btn-sm" href="<?= e(url('/trades/' . (int)$t['id'])) ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
