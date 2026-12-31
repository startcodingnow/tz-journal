<?php
$title = 'Trade Review';
$u = require_login();
require __DIR__ . '/../layout/header.php';

$leadHistory = (array)($leadHistory ?? []);
$scopeAccounts = (array)($scopeAccounts ?? []);
$scopeAccountId = (int)($scopeAccountId ?? 0);
$scopeKey = (string)($scopeKey ?? 'history');
$segments = (array)($segments ?? []);
$uncoveredBefore = (string)($uncoveredBefore ?? '');
$presetLabels = (array)($presetLabels ?? []);
$activePreset = (string)($activePreset ?? '30d');
$from = (string)($from ?? '');
$to = (string)($to ?? '');
$todayEt = (string)($todayEt ?? '');
$periodLabel = (string)($periodLabel ?? '');
$limit = (int)($limit ?? 10);
$limits = (array)($limits ?? []);
$summary = (array)($summary ?? []);
$best = (array)($best ?? []);
$worst = (array)($worst ?? []);
$bestSort = (string)($bestSort ?? 'net_pnl');
$bestDir = (string)($bestDir ?? 'desc');
$worstSort = (string)($worstSort ?? 'net_pnl');
$worstDir = (string)($worstDir ?? 'asc');
$baseQuery = (array)($baseQuery ?? []);
$columnMeta = (array)($columnMeta ?? []);
$columnLayout = (array)($columnLayout ?? []);
$returnPath = (string)($returnPath ?? '/review');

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

$sortParams = [
    'best_sort' => $bestSort,
    'best_dir' => $bestDir,
    'worst_sort' => $worstSort,
    'worst_dir' => $worstDir,
];
$baseForLinks = $baseQuery;
unset($baseForLinks['from'], $baseForLinks['to'], $baseForLinks['preset']);
$quickUrl = static function (string $preset) use ($baseForLinks, $sortParams): string {
    return url('/review?' . http_build_query(array_merge($baseForLinks, ['preset' => $preset], $sortParams)));
};
$sortUrl = static function (string $table, string $key) use ($baseQuery, $bestSort, $bestDir, $worstSort, $worstDir): string {
    $q = array_merge($baseQuery, [
        'best_sort' => $bestSort,
        'best_dir' => $bestDir,
        'worst_sort' => $worstSort,
        'worst_dir' => $worstDir,
    ]);
    $activeSort = $table === 'best' ? $bestSort : $worstSort;
    $activeDir = $table === 'best' ? $bestDir : $worstDir;
    $q[$table . '_sort'] = $key;
    $q[$table . '_dir'] = $activeSort === $key
        ? ($activeDir === 'asc' ? 'desc' : 'asc')
        : \App\Services\TradeReview::defaultDir($key);
    return url('/review?' . http_build_query($q));
};

$formPreset = $activePreset === 'custom' ? 'all' : $activePreset;
$bestTrade = $summary['best_trade'] ?? null;
$worstTrade = $summary['worst_trade'] ?? null;
?>
<div class="page-head">
    <div class="month-head">
        <h1>Trade Review</h1>
        <a class="btn btn-sm" href="<?= url('/accounts#lead-history') ?>">Lead account history</a>
    </div>
    <span class="muted">Best &amp; worst closed trades &middot; lead account scope &middot; ET &middot; USD</span>
</div>

<?php if (!$leadHistory): ?>
    <section class="card">
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No lead account history yet.</strong><br>
            Add your lead account (and any historical lead periods) on the
            <a href="<?= url('/accounts#lead-history') ?>">Accounts page</a>, then come back here to review its best and worst trades.
        </div>
    </section>
<?php else: ?>
    <section class="card" style="margin-bottom: 18px;">
        <div class="card-body" style="padding-bottom: 12px;">
            <form method="get" action="<?= url('/review') ?>" class="toolbar" style="margin-bottom: 0;">
                <input type="hidden" name="preset" value="<?= e($formPreset) ?>">
                <?php foreach ($sortParams as $spKey => $spValue): ?>
                    <input type="hidden" name="<?= e($spKey) ?>" value="<?= e($spValue) ?>">
                <?php endforeach; ?>
                <label class="field">
                    <span>Account scope <?= info_tip('“Lead at the time” follows the lead-account timeline for each trade date. Pick a specific account to review only that lead account over the selected dates.', 'below') ?></span>
                    <select name="scope">
                        <option value="history" <?= $scopeKey === 'history' ? 'selected' : '' ?>>Lead at the time (history)</option>
                        <?php foreach ($scopeAccounts as $acct): ?>
                            <option value="account_<?= (int)$acct['id'] ?>" <?= $scopeAccountId === (int)$acct['id'] ? 'selected' : '' ?>>
                                <?= e($acct['name']) ?> — <?= e($acct['provider']) ?><?= (int)$acct['is_active'] === 0 ? ' (archived)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field" style="max-width: 130px;">
                    <span>Show</span>
                    <select name="n">
                        <?php foreach ($limits as $value => $label): ?>
                            <option value="<?= (int)$value ?>" <?= (int)$value === $limit ? 'selected' : '' ?>><?= e((string)$label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field" style="min-width: 130px;">
                    <span>Closed from (ET)</span>
                    <input type="date" name="from" value="<?= e($from) ?>">
                </label>
                <label class="field" style="min-width: 130px;">
                    <span>Closed to (ET)</span>
                    <input type="date" name="to" value="<?= e($to) ?>">
                </label>
                <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                <a class="btn btn-sm" href="<?= e(url('/review')) ?>">Reset</a>
            </form>
            <div class="toolbar" style="margin-top: 14px; margin-bottom: 0; align-items: center;">
                <span class="muted small">Quick period (closed, ET):</span>
                <div class="quick-range-btns">
                    <?php foreach ($presetLabels as $key => $label): ?>
                        <a class="btn btn-sm<?= $activePreset === $key ? ' btn-primary' : '' ?>"
                           href="<?= e($quickUrl((string)$key)) ?>"><?= e((string)$label) ?></a>
                    <?php endforeach; ?>
                </div>
                <span class="muted small" style="margin-left: auto;"><?= e($periodLabel) ?></span>
            </div>
        </div>
    </section>

    <?php if ($scopeAccountId > 0 && isset($scopeAccounts[$scopeAccountId])): ?>
        <div class="notice">
            Viewing only <strong><?= e($scopeAccounts[$scopeAccountId]['name']) ?></strong>
            <span class="muted">(<?= e($scopeAccounts[$scopeAccountId]['provider']) ?>)</span>
            &mdash; all of this account's closed trades in the selected period.
        </div>
    <?php elseif ($segments): ?>
        <div class="review-context">
            <span class="muted small">Lead at the time:</span>
            <?php foreach ($segments as $seg): ?>
                <span class="chip review-lead-chip">
                    <strong><?= e($seg['account_name']) ?></strong>
                    <span class="muted"><?= e($seg['from'] === $seg['to'] ? $seg['from'] : $seg['from'] . ' → ' . $seg['to']) ?></span>
                </span>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="notice">
            No lead account history covers the selected period.
            <a href="<?= url('/accounts#lead-history') ?>">Add lead history</a> or choose a specific account scope above.
        </div>
    <?php endif; ?>

    <?php if ($uncoveredBefore !== ''): ?>
        <div class="notice">
            Lead history begins <strong><?= e($uncoveredBefore) ?></strong>; earlier dates are excluded in “Lead at the time”.
            <a href="<?= url('/accounts#lead-history') ?>">Add earlier lead history</a> or choose a specific account scope.
        </div>
    <?php endif; ?>

    <details class="card columns-card" id="columns-manager" style="margin-bottom: 18px;">
        <summary class="card-head" style="cursor: pointer;">
            <span class="columns-summary-title">
                <span class="details-chevron" aria-hidden="true">&#9656;</span>
                <span style="font-size: 16px; font-weight: 700;">Columns &amp; visibility</span>
            </span>
            <span class="muted small">Click headers to sort &middot; drag headers to reorder &middot; show/hide and arrow buttons here &mdash; saved per user</span>
        </summary>
        <div class="card-body">
            <form method="post" action="<?= url('/review/columns') ?>" id="columnsForm">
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
                        ?>
                        <div class="col-item" data-col-key="<?= e($colKey) ?>">
                            <span class="col-drag grip" title="Drag to reorder" aria-hidden="true"></span>
                            <label>
                                <input type="checkbox" name="visible[<?= e($colKey) ?>]" value="1"
                                       <?= !empty($col['visible']) ? 'checked' : '' ?>>
                                <span><?= e((string)$meta['label']) ?></span>
                            </label>
                            <span class="col-arrows">
                                <button type="button" class="btn btn-sm" data-move="up" title="Move up"
                                        aria-label="Move <?= e((string)$meta['label']) ?> up">&uarr;</button>
                                <button type="button" class="btn btn-sm" data-move="down" title="Move down"
                                        aria-label="Move <?= e((string)$meta['label']) ?> down">&darr;</button>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top: 12px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                    <button type="submit" name="action" value="save" class="btn btn-sm btn-primary">Save columns</button>
                    <button type="submit" name="action" value="reset" class="btn btn-sm">Reset to default</button>
                    <span class="muted small">Default order: Closed, Account, Symbol, Side, QTY, Points, Entry, Exit, Duration, Net P&amp;L, Comm., Gross, R, Tags, Notes, #</span>
                </div>
            </form>
        </div>
    </details>

    <?php if ((int)($summary['trades'] ?? 0) === 0): ?>
        <section class="card">
            <div class="empty" style="margin: 0; border: 0;">
                <strong>No closed lead trades in this period.</strong><br>
                Widen the date range or pick another account scope above.
            </div>
        </section>
    <?php else: ?>
        <div class="stat-grid">
            <div class="stat-tile">
                <span class="stat-label">Closed trades</span>
                <span class="stat-value"><?= (int)$summary['trades'] ?></span>
                <span class="stat-sub"><?= (int)$summary['wins'] ?>W / <?= (int)$summary['losses'] ?>L</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Net P&amp;L</span>
                <span class="stat-value <?= pnl_class((float)$summary['net_pnl']) ?>"><?= fmt_money($summary['net_pnl']) ?></span>
                <span class="stat-sub">Gross <?= fmt_money($summary['gross_pnl']) ?> &middot; Comm <?= fmt_money($summary['commission']) ?></span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Win rate</span>
                <span class="stat-value"><?= $summary['win_rate'] !== null ? e((string)$summary['win_rate']) . '%' : '&mdash;' ?></span>
                <span class="stat-sub">wins / closed trades</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Avg win</span>
                <span class="stat-value pos"><?= $summary['avg_win'] !== null ? fmt_money($summary['avg_win']) : '&mdash;' ?></span>
                <span class="stat-sub">average winning trade</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Avg loss</span>
                <span class="stat-value neg"><?= $summary['avg_loss'] !== null ? fmt_money($summary['avg_loss']) : '&mdash;' ?></span>
                <span class="stat-sub">average losing trade</span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Best trade</span>
                <span class="stat-value <?= $bestTrade ? pnl_class((float)$bestTrade['net_pnl']) : '' ?>"><?= $bestTrade ? fmt_money($bestTrade['net_pnl']) : '&mdash;' ?></span>
                <span class="stat-sub"><?= $bestTrade ? e(($bestTrade['symbol'] ?? '') . ' · ' . ny_time($bestTrade['exit_at'] ?? null, 'M j, Y H:i')) : '&mdash;' ?></span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Worst trade</span>
                <span class="stat-value <?= $worstTrade ? pnl_class((float)$worstTrade['net_pnl']) : '' ?>"><?= $worstTrade ? fmt_money($worstTrade['net_pnl']) : '&mdash;' ?></span>
                <span class="stat-sub"><?= $worstTrade ? e(($worstTrade['symbol'] ?? '') . ' · ' . ny_time($worstTrade['exit_at'] ?? null, 'M j, Y H:i')) : '&mdash;' ?></span>
            </div>
        </div>

        <section class="card" style="margin-bottom: 18px;">
            <div class="card-head">
                <h2>Best trades &mdash; <?= e($limit === 0 ? 'all' : 'top ' . $limit) ?> by net P&amp;L</h2>
                <span class="muted small">Highest realized net P&amp;L in the selected period &middot; click a header to sort</span>
            </div>
            <?php
            $rows = $best;
            $tableKey = 'best';
            $sortKey = $bestSort;
            $sortDir = $bestDir;
            require __DIR__ . '/_trade_table.php';
            ?>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Worst trades &mdash; <?= e($limit === 0 ? 'all' : 'bottom ' . $limit) ?> by net P&amp;L</h2>
                <span class="muted small">Lowest realized net P&amp;L in the selected period &middot; click a header to sort</span>
            </div>
            <?php
            $rows = $worst;
            $tableKey = 'worst';
            $sortKey = $worstSort;
            $sortDir = $worstDir;
            require __DIR__ . '/_trade_table.php';
            ?>
        </section>
    <?php endif; ?>
<?php endif; ?>

<div class="toast" id="reviewToast" aria-live="polite"></div>

<script>
(function () {
    var form = document.getElementById('columnsForm');
    if (!form) return;
    var list = document.getElementById('columnList');
    var orderInput = form.querySelector('input[name="order"]');
    var formAction = form.getAttribute('action') || window.location.href;
    var toast = document.getElementById('reviewToast');
    var toastTimer = null;
    var tables = Array.prototype.slice.call(document.querySelectorAll('table.review-table'));

    function items() { return Array.prototype.slice.call(list.querySelectorAll('.col-item')); }
    function syncOrder() {
        orderInput.value = items().map(function (el) { return el.dataset.colKey; }).join(',');
    }
    function panelItem(key) {
        return list.querySelector('.col-item[data-col-key="' + key + '"]');
    }
    function movePanelItem(dragKey, targetKey, after) {
        var drag = panelItem(dragKey);
        var target = panelItem(targetKey);
        if (!drag || !target || drag === target) return;
        if (after) {
            list.insertBefore(drag, target.nextElementSibling);
        } else {
            list.insertBefore(drag, target);
        }
        syncOrder();
    }
    function showToast(text) {
        if (!toast) return;
        toast.textContent = text;
        toast.classList.add('show');
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toast.classList.remove('show');
        }, 2500);
    }
    function saveLayout() {
        syncOrder();
        if (!window.fetch || !window.FormData) {
            form.submit();
            return;
        }
        var data = new FormData(form);
        data.set('action', 'save');
        data.set('order', orderInput.value);
        fetch(formAction, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).then(function (resp) {
            return resp.json().then(function (json) {
                if (!resp.ok || !json.ok) throw new Error(json.error || 'Save failed');
                return json;
            });
        }).then(function () {
            showToast('Column order saved');
        }).catch(function () {
            showToast('Could not save — reloading');
            setTimeout(function () { window.location.reload(); }, 900);
        });
    }

    /* Columns panel: show/hide + drag/arrow order fallback. */
    var panelDrag = null;
    items().forEach(function (el) {
        var handle = el.querySelector('.col-drag');
        if (handle) {
            handle.addEventListener('mousedown', function () { el.setAttribute('draggable', 'true'); });
        }
        el.addEventListener('dragstart', function (e) {
            panelDrag = el;
            el.classList.add('dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', el.dataset.colKey); } catch (_) {}
            }
        });
        el.addEventListener('dragend', function () {
            el.setAttribute('draggable', 'false');
            el.classList.remove('dragging');
            panelDrag = null;
            syncOrder();
        });
    });
    function afterPanelElement(y) {
        var els = Array.prototype.slice.call(list.querySelectorAll('.col-item:not(.dragging)'));
        for (var i = 0; i < els.length; i++) {
            var box = els[i].getBoundingClientRect();
            if (y < box.top + box.height / 2) return els[i];
        }
        return null;
    }
    list.addEventListener('dragover', function (e) {
        if (!panelDrag) return;
        e.preventDefault();
        var after = afterPanelElement(e.clientY);
        if (after === null) {
            list.appendChild(panelDrag);
        } else if (after !== panelDrag) {
            list.insertBefore(panelDrag, after);
        }
    });
    list.addEventListener('drop', function (e) {
        if (!panelDrag) return;
        e.preventDefault();
        syncOrder();
        panelDrag.setAttribute('draggable', 'false');
    });
    form.addEventListener('submit', function () {
        syncOrder();
    });
    form.querySelectorAll('[data-move]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var item = btn.closest('.col-item');
            if (!item) return;
            if (btn.dataset.move === 'up') {
                var prev = item.previousElementSibling;
                if (prev) list.insertBefore(item, prev);
            } else {
                var next = item.nextElementSibling;
                if (next) list.insertBefore(next, item);
            }
            syncOrder();
        });
    });

    if (!tables.length) return;

    /* Click-to-sort client-side (no reload, so the page keeps its scroll position). */
    var stringSortCols = { closed: true, account: true, symbol: true, side: true, tags: true, notes: true };
    var defaultAscCols = { account: true, symbol: true, side: true, tags: true, notes: true, rank: true };
    function defaultDir(key) { return defaultAscCols[key] ? 'asc' : 'desc'; }
    var sortStates = {};
    tables.forEach(function (table) {
        var key = table.id === 'reviewTable-worst' ? 'worst' : 'best';
        sortStates[key] = {
            sort: table.dataset.sortKey || 'net_pnl',
            dir: table.dataset.sortDir || (key === 'worst' ? 'asc' : 'desc')
        };
    });

    function sortCell(row, key) {
        var td = row.querySelector('td[data-col-key="' + key + '"]');
        if (!td || td.dataset.sortNull === '1') return { isNull: true, value: '' };
        return { isNull: false, value: td.dataset.sortValue || '' };
    }
    function sortTableRows(table, key, dir) {
        var tbody = table.querySelector('tbody');
        if (!tbody) return;
        var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
        rows.sort(function (a, b) {
            var ca = sortCell(a, key);
            var cb = sortCell(b, key);
            if (ca.isNull && cb.isNull) return parseInt(a.dataset.tradeId || '0', 10) - parseInt(b.dataset.tradeId || '0', 10);
            if (ca.isNull) return 1;
            if (cb.isNull) return -1;
            var cmp;
            if (stringSortCols[key]) {
                cmp = ca.value.toLowerCase().localeCompare(cb.value.toLowerCase());
            } else {
                var na = parseFloat(ca.value);
                var nb = parseFloat(cb.value);
                if (isNaN(na)) na = 0;
                if (isNaN(nb)) nb = 0;
                cmp = na < nb ? -1 : (na > nb ? 1 : 0);
            }
            if (cmp !== 0) return dir === 'desc' ? -cmp : cmp;
            return parseInt(a.dataset.tradeId || '0', 10) - parseInt(b.dataset.tradeId || '0', 10);
        });
        rows.forEach(function (row) { tbody.appendChild(row); });
    }
    function updateHeaderIndicators(table, state) {
        Array.prototype.slice.call(table.querySelectorAll('thead th[data-col-key]')).forEach(function (th) {
            var link = th.querySelector('.th-sort');
            if (!link) return;
            var ind = link.querySelector('.sort-ind');
            if (th.dataset.colKey === state.sort) {
                link.classList.add('active');
                th.setAttribute('aria-sort', state.dir === 'asc' ? 'ascending' : 'descending');
                if (!ind) {
                    ind = document.createElement('span');
                    ind.className = 'sort-ind';
                    ind.setAttribute('aria-hidden', 'true');
                    link.appendChild(ind);
                }
                ind.textContent = state.dir === 'asc' ? '\u25B2' : '\u25BC';
            } else {
                link.classList.remove('active');
                th.removeAttribute('aria-sort');
                if (ind) ind.remove();
            }
        });
    }
    function setStateParams(u) {
        Object.keys(sortStates).forEach(function (tk) {
            u.searchParams.set(tk + '_sort', sortStates[tk].sort);
            u.searchParams.set(tk + '_dir', sortStates[tk].dir);
        });
    }
    function updateBrowserUrl() {
        try {
            var u = new URL(window.location.href);
            setStateParams(u);
            window.history.replaceState(null, '', u.pathname + u.search + u.hash);
        } catch (_) {}
    }
    function syncAllLinks() {
        Array.prototype.slice.call(document.querySelectorAll('table.review-table .th-sort')).forEach(function (a) {
            var table = a.closest('table.review-table');
            var th = a.closest('th[data-col-key]');
            if (!table || !th) return;
            var tk = table.id === 'reviewTable-worst' ? 'worst' : 'best';
            var key = th.dataset.colKey;
            var u = new URL(a.getAttribute('href'), window.location.origin);
            Object.keys(sortStates).forEach(function (stateKey) {
                var st = sortStates[stateKey];
                if (stateKey === tk) {
                    u.searchParams.set(stateKey + '_sort', key);
                    u.searchParams.set(stateKey + '_dir', st.sort === key ? (st.dir === 'asc' ? 'desc' : 'asc') : defaultDir(key));
                } else {
                    u.searchParams.set(stateKey + '_sort', st.sort);
                    u.searchParams.set(stateKey + '_dir', st.dir);
                }
            });
            a.setAttribute('href', u.pathname + u.search + u.hash);
        });
        Array.prototype.slice.call(document.querySelectorAll('.quick-range-btns a')).forEach(function (a) {
            var u = new URL(a.getAttribute('href'), window.location.origin);
            setStateParams(u);
            a.setAttribute('href', u.pathname + u.search + u.hash);
        });
        Array.prototype.slice.call(document.querySelectorAll('input[name="best_sort"], input[name="best_dir"], input[name="worst_sort"], input[name="worst_dir"]')).forEach(function (inp) {
            var isDir = inp.name.slice(-4) === '_dir';
            var tk = inp.name.slice(0, 5) === 'worst' ? 'worst' : 'best';
            inp.value = isDir ? sortStates[tk].dir : sortStates[tk].sort;
        });
        var returnInput = form.querySelector('input[name="return"]');
        if (returnInput) {
            var ru = new URL(returnInput.value, window.location.origin);
            setStateParams(ru);
            returnInput.value = ru.pathname + ru.search + ru.hash;
        }
    }
    Array.prototype.slice.call(document.querySelectorAll('table.review-table .th-sort')).forEach(function (link) {
        link.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
            var table = link.closest('table.review-table');
            var th = link.closest('th[data-col-key]');
            if (!table || !th) return;
            e.preventDefault();
            var tk = table.id === 'reviewTable-worst' ? 'worst' : 'best';
            var key = th.dataset.colKey;
            var st = sortStates[tk];
            var newDir = st.sort === key ? (st.dir === 'asc' ? 'desc' : 'asc') : defaultDir(key);
            st.sort = key;
            st.dir = newDir;
            table.dataset.sortKey = key;
            table.dataset.sortDir = newDir;
            sortTableRows(table, key, newDir);
            updateHeaderIndicators(table, st);
            updateBrowserUrl();
            syncAllLinks();
        });
    });

    /* Direct drag-and-drop reordering on table headers (syncs all Review tables). */
    var headerDragKey = null;
    var headerDrop = null;

    function firstHeaderRow() {
        return tables[0].querySelector('thead tr');
    }
    function headerKeys() {
        return Array.prototype.slice.call(firstHeaderRow().querySelectorAll('th[data-col-key]'))
            .map(function (th) { return th.dataset.colKey; });
    }
    function clearHeaderDrop() {
        tables.forEach(function (table) {
            Array.prototype.slice.call(table.querySelectorAll('.col-drop-before, .col-drop-after'))
                .forEach(function (th) { th.classList.remove('col-drop-before', 'col-drop-after'); });
        });
        headerDrop = null;
    }
    function orderRow(row, keys) {
        var cells = {};
        var action = null;
        Array.prototype.slice.call(row.children).forEach(function (cell) {
            if (cell.classList.contains('review-action-cell')) {
                action = cell;
            } else if (cell.dataset && cell.dataset.colKey) {
                cells[cell.dataset.colKey] = cell;
            }
        });
        keys.forEach(function (key) {
            if (cells[key]) row.appendChild(cells[key]);
        });
        if (action) row.appendChild(action);
    }
    function reorderAllTables(keys) {
        tables.forEach(function (table) {
            Array.prototype.slice.call(table.querySelectorAll('thead tr, tbody tr'))
                .forEach(function (row) { orderRow(row, keys); });
        });
    }
    function findHeader(target, row) {
        var el = target;
        while (el && el !== row) {
            if (el.tagName === 'TH' && el.dataset && el.dataset.colKey) return el;
            el = el.parentElement;
        }
        return null;
    }
    function dropSide(th, clientX) {
        var box = th.getBoundingClientRect();
        return clientX > box.left + box.width / 2;
    }
    tables.forEach(function (table) {
        var theadRow = table.querySelector('thead tr');
        if (!theadRow) return;
        theadRow.addEventListener('dragstart', function (e) {
            var th = findHeader(e.target, theadRow);
            if (!th) return;
            headerDragKey = th.dataset.colKey;
            th.classList.add('dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', headerDragKey); } catch (_) {}
            }
        });
        theadRow.addEventListener('dragover', function (e) {
            if (!headerDragKey) return;
            var th = findHeader(e.target, theadRow);
            if (!th || th.dataset.colKey === headerDragKey) {
                clearHeaderDrop();
                return;
            }
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            clearHeaderDrop();
            var after = dropSide(th, e.clientX);
            th.classList.add(after ? 'col-drop-after' : 'col-drop-before');
            headerDrop = { key: th.dataset.colKey, after: after };
        });
        theadRow.addEventListener('dragleave', function (e) {
            if (!headerDragKey) return;
            if (!theadRow.contains(e.relatedTarget)) clearHeaderDrop();
        });
        theadRow.addEventListener('drop', function (e) {
            if (!headerDragKey || !headerDrop) return;
            e.preventDefault();
            var dragKey = headerDragKey;
            var targetKey = headerDrop.key;
            var after = headerDrop.after;
            clearHeaderDrop();
            if (dragKey === targetKey) return;
            var keys = headerKeys().filter(function (k) { return k !== dragKey; });
            var idx = keys.indexOf(targetKey);
            if (idx >= 0) {
                keys.splice(after ? idx + 1 : idx, 0, dragKey);
            } else {
                keys.push(dragKey);
            }
            reorderAllTables(keys);
            movePanelItem(dragKey, targetKey, after);
            saveLayout();
        });
        theadRow.addEventListener('dragend', function () {
            tables.forEach(function (t) {
                Array.prototype.slice.call(t.querySelectorAll('th.dragging'))
                    .forEach(function (th) { th.classList.remove('dragging'); });
            });
            clearHeaderDrop();
            headerDragKey = null;
        });
    });
})();
</script>
<?php require __DIR__ . '/../layout/footer.php'; ?>
