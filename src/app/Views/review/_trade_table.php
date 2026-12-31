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
    <table class="table review-table" id="reviewTable-<?= e($tableKey) ?>"
           data-sort-key="<?= e($sortKey) ?>" data-sort-dir="<?= e($sortDir) ?>">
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
                        <span class="th-label"><?= e((string)$meta['label']) ?></span>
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
            <tr data-trade-id="<?= (int)$t['id'] ?>">
                <?php foreach ($visibleColumns as $colKey): ?>
                    <?php if ($colKey === 'closed'): ?>
                        <td data-col-key="closed" data-sort-value="<?= e((string)($t['exit_at'] ?? '')) ?>" class="mono small">
                            <a href="<?= e(url('/charts/trade/' . (int)$t['id'])) ?>" target="_blank" rel="noopener noreferrer"
                               title="Open chart in a new tab"><?= e(ny_time($t['exit_at'] ?? null, 'M j, Y H:i')) ?></a>
                        </td>
                    <?php elseif ($colKey === 'account'): ?>
                        <td data-col-key="account" data-sort-value="<?= e((string)($t['account_name'] ?? '')) ?>"><?= e($t['account_name'] ?? '') ?></td>
                    <?php elseif ($colKey === 'symbol'): ?>
                        <td data-col-key="symbol" data-sort-value="<?= e((string)($t['symbol'] ?? '')) ?>" class="symbol"><?= e($t['symbol'] ?? '') ?></td>
                    <?php elseif ($colKey === 'side'): ?>
                        <td data-col-key="side" data-sort-value="<?= e((string)($t['side'] ?? '')) ?>"><span class="side <?= ($t['side'] ?? '') === 'long' ? 'side-long' : 'side-short' ?>"><?= e($t['side'] ?? '') ?></span></td>
                    <?php elseif ($colKey === 'qty'): ?>
                        <td data-col-key="qty" data-sort-value="<?= (int)($t['quantity'] ?? 0) ?>" class="num"><?= (int)($t['quantity'] ?? 0) ?></td>
                    <?php elseif ($colKey === 'points'): ?>
                        <td data-col-key="points" data-sort-value="<?= e((string)(float)($t['points'] ?? 0)) ?>" class="num"><?= e(fmt_points($t['points'] ?? 0)) ?></td>
                    <?php elseif ($colKey === 'entry'): ?>
                        <td data-col-key="entry" data-sort-value="<?= e((string)(float)($t['entry_price'] ?? 0)) ?>" class="num mono"><?= e(fmt_price($t['entry_price'] ?? null)) ?></td>
                    <?php elseif ($colKey === 'exit'): ?>
                        <?php $exitNull = ($t['exit_price'] ?? null) === null; ?>
                        <td data-col-key="exit"<?= $exitNull ? ' data-sort-null="1"' : ' data-sort-value="' . e((string)(float)$t['exit_price']) . '"' ?> class="num mono"><?= e(fmt_price($t['exit_price'] ?? null)) ?></td>
                    <?php elseif ($colKey === 'duration'): ?>
                        <?php $durNull = ($t['duration_seconds'] ?? null) === null; ?>
                        <td data-col-key="duration"<?= $durNull ? ' data-sort-null="1"' : ' data-sort-value="' . (int)$t['duration_seconds'] . '"' ?> class="num"><?= fmt_duration(isset($t['duration_seconds']) ? (int)$t['duration_seconds'] : null) ?></td>
                    <?php elseif ($colKey === 'net_pnl'): ?>
                        <td data-col-key="net_pnl" data-sort-value="<?= e((string)(float)($t['net_pnl'] ?? 0)) ?>" class="num <?= pnl_class((float)($t['net_pnl'] ?? 0)) ?>"><strong><?= fmt_money($t['net_pnl'] ?? 0) ?></strong></td>
                    <?php elseif ($colKey === 'commissions'): ?>
                        <td data-col-key="commissions" data-sort-value="<?= e((string)(float)($t['commission'] ?? 0)) ?>" class="num"><?= fmt_money($t['commission'] ?? 0) ?></td>
                    <?php elseif ($colKey === 'gross_pnl'): ?>
                        <td data-col-key="gross_pnl" data-sort-value="<?= e((string)(float)($t['gross_pnl'] ?? 0)) ?>" class="num <?= pnl_class((float)($t['gross_pnl'] ?? 0)) ?>"><?= fmt_money($t['gross_pnl'] ?? 0) ?></td>
                    <?php elseif ($colKey === 'r_multiple'): ?>
                        <?php $rNull = ($t['r_multiple'] ?? null) === null; ?>
                        <td data-col-key="r_multiple"<?= $rNull ? ' data-sort-null="1"' : ' data-sort-value="' . e((string)(float)$t['r_multiple']) . '"' ?> class="num">
                            <?= !$rNull ? e(number_format((float)$t['r_multiple'], 2)) . 'R' : '<span class="muted">&mdash;</span>' ?>
                        </td>
                    <?php elseif ($colKey === 'tags'): ?>
                        <td data-col-key="tags" data-sort-value="<?= e((string)($t['tags'] ?? '')) ?>" class="small"><?= ($t['tags'] ?? '') !== '' ? e((string)$t['tags']) : '<span class="muted">&mdash;</span>' ?></td>
                    <?php elseif ($colKey === 'notes'): ?>
                        <td data-col-key="notes" data-sort-value="<?= e((string)($t['notes'] ?? '')) ?>" class="small review-note"><?= ($t['notes'] ?? '') !== '' ? e(mb_strimwidth((string)$t['notes'], 0, 60, '…')) : '<span class="muted">&mdash;</span>' ?></td>
                    <?php elseif ($colKey === 'rank'): ?>
                        <td data-col-key="rank" data-sort-value="<?= (int)($t['rank'] ?? 0) ?>" class="num muted"><?= (int)($t['rank'] ?? 0) ?></td>
                    <?php endif; ?>
                <?php endforeach; ?>
                <td class="review-action-cell"><a class="btn btn-sm" href="<?= e(url('/trades/' . (int)$t['id'])) ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
