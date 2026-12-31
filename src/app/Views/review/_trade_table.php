<?php
$rows = (array)($rows ?? []);
$tableKey = (string)($tableKey ?? 'best');
$visibleColumns = (array)($visibleColumns ?? []);
$columnMeta = (array)($columnMeta ?? []);
$sortKey = (string)($sortKey ?? 'net_pnl');
$sortDir = (string)($sortDir ?? 'desc');
$sortUrl = $sortUrl ?? static fn (string $table, string $key): string => '#';
?>
<div class="table-scroll">
    <table class="table review-table" id="reviewTable-<?= e($tableKey) ?>">
        <thead>
        <tr>
            <?php foreach ($visibleColumns as $colKey): ?>
                <?php
                $meta = $columnMeta[$colKey] ?? ['label' => $colKey];
                $isSorted = $sortKey === $colKey;
                $thClass = 'review-col-header' . (!empty($meta['num']) ? ' num' : '');
                ?>
                <th class="<?= e($thClass) ?>"
                    data-col-key="<?= e($colKey) ?>"
                    draggable="true"
                   <?= $isSorted ? ' aria-sort="' . ($sortDir === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>
                    title="Click to sort &middot; drag to reorder">
                    <span class="grip header-grip" aria-hidden="true"></span>
                    <a class="th-sort<?= $isSorted ? ' active' : '' ?>"
                       href="<?= e($sortUrl($tableKey, $colKey)) ?>"
                       draggable="false">
                        <?= e((string)$meta['label']) ?>
                        <?php if ($isSorted): ?>
                            <span class="sort-ind" aria-hidden="true"><?= $sortDir === 'asc' ? '&#9650;' : '&#9660;' ?></span>
                        <?php endif; ?>
                    </a>
                </th>
            <?php endforeach; ?>
            <th class="review-action-col"></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $t): ?>
            <tr>
                <?php foreach ($visibleColumns as $colKey): ?>
                    <?php if ($colKey === 'closed'): ?>
                        <td data-col-key="closed" class="mono small"><?= e(ny_time($t['exit_at'] ?? null, 'M j, Y H:i')) ?></td>
                    <?php elseif ($colKey === 'account'): ?>
                        <td data-col-key="account"><?= e($t['account_name'] ?? '') ?></td>
                    <?php elseif ($colKey === 'symbol'): ?>
                        <td data-col-key="symbol" class="symbol"><?= e($t['symbol'] ?? '') ?></td>
                    <?php elseif ($colKey === 'side'): ?>
                        <td data-col-key="side"><span class="side <?= ($t['side'] ?? '') === 'long' ? 'side-long' : 'side-short' ?>"><?= e($t['side'] ?? '') ?></span></td>
                    <?php elseif ($colKey === 'qty'): ?>
                        <td data-col-key="qty" class="num"><?= (int)($t['quantity'] ?? 0) ?></td>
                    <?php elseif ($colKey === 'points'): ?>
                        <td data-col-key="points" class="num"><?= e(fmt_points($t['points'] ?? 0)) ?></td>
                    <?php elseif ($colKey === 'entry'): ?>
                        <td data-col-key="entry" class="num mono"><?= e(fmt_price($t['entry_price'] ?? null)) ?></td>
                    <?php elseif ($colKey === 'exit'): ?>
                        <td data-col-key="exit" class="num mono"><?= e(fmt_price($t['exit_price'] ?? null)) ?></td>
                    <?php elseif ($colKey === 'duration'): ?>
                        <td data-col-key="duration" class="num"><?= fmt_duration(isset($t['duration_seconds']) ? (int)$t['duration_seconds'] : null) ?></td>
                    <?php elseif ($colKey === 'net_pnl'): ?>
                        <td data-col-key="net_pnl" class="num <?= pnl_class((float)($t['net_pnl'] ?? 0)) ?>"><strong><?= fmt_money($t['net_pnl'] ?? 0) ?></strong></td>
                    <?php elseif ($colKey === 'commissions'): ?>
                        <td data-col-key="commissions" class="num"><?= fmt_money($t['commission'] ?? 0) ?></td>
                    <?php elseif ($colKey === 'gross_pnl'): ?>
                        <td data-col-key="gross_pnl" class="num <?= pnl_class((float)($t['gross_pnl'] ?? 0)) ?>"><?= fmt_money($t['gross_pnl'] ?? 0) ?></td>
                    <?php elseif ($colKey === 'r_multiple'): ?>
                        <td data-col-key="r_multiple" class="num">
                            <?= ($t['r_multiple'] ?? null) !== null ? e(number_format((float)$t['r_multiple'], 2)) . 'R' : '<span class="muted">&mdash;</span>' ?>
                        </td>
                    <?php elseif ($colKey === 'tags'): ?>
                        <td data-col-key="tags" class="small"><?= ($t['tags'] ?? '') !== '' ? e((string)$t['tags']) : '<span class="muted">&mdash;</span>' ?></td>
                    <?php elseif ($colKey === 'notes'): ?>
                        <td data-col-key="notes" class="small review-note"><?= ($t['notes'] ?? '') !== '' ? e(mb_strimwidth((string)$t['notes'], 0, 60, '…')) : '<span class="muted">&mdash;</span>' ?></td>
                    <?php elseif ($colKey === 'rank'): ?>
                        <td data-col-key="rank" class="num muted"><?= (int)($t['rank'] ?? 0) ?></td>
                    <?php endif; ?>
                <?php endforeach; ?>
                <td class="review-action-cell"><a class="btn btn-sm" href="<?= e(url('/trades/' . (int)$t['id'])) ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
