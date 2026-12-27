<?php
$title = 'Import trades';
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Import trades</h1>
    <span class="muted">NinjaTrader execution exports &middot; USD &middot; times in New York (ET)</span>
</div>

<div id="dropzone" class="dropzone" data-url="<?= url('/import') ?>" data-csrf="<?= e(csrf_token()) ?>"
     data-trades-url="<?= url('/trades') ?>" data-dash-url="<?= url('/') ?>">
    <input type="file" id="file-input" accept=".csv,.txt,text/csv,text/plain" multiple hidden>
    <div class="dz-icon">
        <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
             stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
            <polyline points="17 8 12 3 7 8"/>
            <line x1="12" y1="3" x2="12" y2="15"/>
        </svg>
    </div>
    <strong>Drop one or more NinjaTrader exports here</strong>
    <span class="muted dz-hint">or click to browse &mdash; every .csv / .txt in the selection is imported, one after the other</span>
</div>

<div id="dz-status" class="notice" hidden></div>
<div id="dz-result"></div>

<section class="card" style="margin-top: 22px;">
    <div class="card-head"><h2>How it works</h2></div>
    <div class="card-body muted">
        <ul class="compact-list">
            <li>The drop zone auto-detects <strong>four</strong> NinjaTrader export types by their header:
                the <strong>executions grid</strong> from the desktop app (fills &rarr; your journal),
                the <strong>web app Orders report</strong> (comma-delimited with a <span class="mono">Fill Time</span> + <span class="mono">Status</span> header &rarr; your journal,
                <strong>session bars</strong> (1-minute bars with <span class="mono">Instrument</span> + <span class="mono">BarTimeUtc</span> but no <span class="mono">TradeId</span> &rarr; shared chart history; re-imports are free), and
                <strong>trade packages</strong> (files with a <span class="mono">TradeId</span> + <span class="mono">BarTimeUtc</span> header &rarr; the
                <a href="<?= url('/charts') ?>" style="color: inherit;">Charts page</a>).
                Mix them freely in one drop &mdash; each file routes by its header.</li>
            <li>Select or drop <strong>as many exports as you like</strong> &mdash; they import one after the other and
                you get a combined summary. Overlapping files are safe: imports are deduplicated by NinjaTrader
                execution ID (grid) or by TradeId and bar timestamp (packages), so rows you have already
                imported are simply skipped.</li>
            <li>Fills are paired into round-turn trades automatically: partial exits, stacked entries and reversals
                included. A position that is still open at the end of a file shows as an open trade and is excluded
                from your stats until a later export brings its exit.</li>
            <li>If you drop files that continue an open position across export boundaries, pick them in
                chronological order so the pairing sees the fills in the order they happened.</li>
            <li>Broker accounts found in the files are created for you automatically (e.g. your Lucid accounts).</li>
            <li>Unknown instruments are skipped and reported here &mdash; add them to the specs table first so P&amp;L
                is always computed from correct contract data.</li>
            <li>Commissions come from the file and follow each account's commission mode.</li>
        </ul>
    </div>
</section>

<section class="card" style="margin-top: 22px;">
    <div class="card-head"><h2>Import history</h2></div>
    <?php if ($imports): ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>When (ET)</th>
                    <th>File</th>
                    <th class="num">Rows read</th>
                    <th class="num">Imported</th>
                    <th class="num">Duplicate</th>
                    <th class="num">Skipped</th>
                    <th class="num">Trades new / updated</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($imports as $imp): ?>
                    <tr>
                        <td><?= e(ny_time($imp['created_at'])) ?></td>
                        <td><?= e($imp['source_file']) ?></td>
                        <td class="num"><?= (int)$imp['rows_read'] ?></td>
                        <td class="num"><?= (int)$imp['rows_imported'] ?></td>
                        <td class="num"><?= (int)$imp['rows_duplicate'] ?></td>
                        <td class="num"><?= (int)$imp['rows_skipped'] ?></td>
                        <td class="num"><?= (int)$imp['trades_created'] ?> / <?= (int)$imp['trades_updated'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty" style="margin: 0; border: 0;">No imports yet.</div>
    <?php endif; ?>
</section>

<script>
(function () {
    var dz = document.getElementById('dropzone');
    var input = document.getElementById('file-input');
    var result = document.getElementById('dz-result');
    var running = false;

    dz.addEventListener('click', function (e) {
        if (e.target === input) return;
        input.click();
    });

    ['dragenter', 'dragover'].forEach(function (evt) {
        dz.addEventListener(evt, function (e) {
            e.preventDefault();
            e.stopPropagation();
            dz.classList.add('drag');
        });
    });
    ['dragleave', 'drop'].forEach(function (evt) {
        dz.addEventListener(evt, function (e) {
            e.preventDefault();
            e.stopPropagation();
            dz.classList.remove('drag');
        });
    });
    dz.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files.length) {
            handleFiles(e.dataTransfer.files);
        }
    });
    input.addEventListener('change', function () {
        if (input.files.length) {
            handleFiles(input.files);
        }
        input.value = '';
    });

    function handleFiles(fileList) {
        if (running) return;
        var csvs = [];
        var ignored = 0;
        for (var i = 0; i < fileList.length; i++) {
            var name = fileList[i].name.toLowerCase();
            if (name.slice(-4) === '.csv' || name.slice(-4) === '.txt') {
                csvs.push(fileList[i]);
            } else {
                ignored++;
            }
        }
        if (!csvs.length) {
            renderError('No .csv or .txt files in the selection.');
            return;
        }
        runQueue(csvs, ignored);
    }

    function fdFor(file) {
        var fd = new FormData();
        fd.append('file', file);
        fd.append('_csrf', dz.dataset.csrf);
        return fd;
    }

    function runQueue(files, ignoredCount) {
        running = true;
        var t = { read: 0, imported: 0, dup: 0, skip: 0, created: 0, updated: 0, open: 0, net: 0.0, failed: 0, accounts: [], errors: [], passed: [] };

        result.innerHTML =
            '<div class="panel-ok"><strong><span id="dz-head">Importing ' + files.length +
            ' file' + (files.length === 1 ? '' : 's') + '&hellip;</span></strong>' +
            '<ul class="queue-list" id="dz-queue"></ul>' +
            '<div id="dz-totals"></div></div>';
        var q = document.getElementById('dz-queue');

        var chain = Promise.resolve();
        files.forEach(function (file) {
            chain = chain.then(function () {
                var li = document.createElement('li');
                li.textContent = 'Importing ' + esc(file.name) + ' \u2026';
                q.appendChild(li);

                return fetch(dz.dataset.url, { method: 'POST', body: fdFor(file) })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.ok) {
                            li.className = 'q-err';
                            li.textContent = esc(file.name) + ' \u2014 failed: ' + esc(data.error || 'unknown error');
                            t.failed++;
                            return;
                        }
                        li.className = 'q-ok';
                        var bits = [data.rows_imported + ' fill' + (data.rows_imported === 1 ? '' : 's') + ' imported'];
                        if (data.rows_duplicate) bits.push(data.rows_duplicate + ' duplicate');
                        if (data.rows_skipped) bits.push(data.rows_skipped + ' skipped');
                        bits.push(data.trades_created + ' new trade' + (data.trades_created === 1 ? '' : 's'));
                        if (data.trades_updated) bits.push(data.trades_updated + ' updated');
                        li.textContent = esc(file.name) + ' \u2014 ' + bits.join(', ');

                        t.read += (data.rows_read || 0);
                        t.imported += (data.rows_imported || 0);
                        t.dup += (data.rows_duplicate || 0);
                        t.skip += (data.rows_skipped || 0);
                        t.created += (data.trades_created || 0);
                        t.updated += (data.trades_updated || 0);
                        t.open += (data.open_trades || 0);
                        t.net += (data.net_pnl || 0);
                        (data.accounts || []).forEach(function (a) {
                            var known = false;
                            for (var j = 0; j < t.accounts.length; j++) {
                                if (t.accounts[j].name === a.name) {
                                    t.accounts[j].rows += a.rows;
                                    known = true;
                                    break;
                                }
                            }
                            if (!known) t.accounts.push({ name: a.name, rows: a.rows });
                        });
                        (data.errors || []).forEach(function (err) {
                            t.errors.push(esc(file.name) + ': ' + err);
                        });
                        (data.evaluation_passed || []).forEach(function (p) {
                            t.passed.push(p);
                        });
                    })
                    .catch(function () {
                        li.className = 'q-err';
                        li.textContent = esc(file.name) + ' \u2014 upload failed (if your session expired, reload the page and try again)';
                        t.failed++;
                    });
            });
        });

        chain.then(function () {
            running = false;
            document.getElementById('dz-head').textContent =
                'Import complete \u2014 ' + files.length + ' file' + (files.length === 1 ? '' : 's') + ' processed';
            document.getElementById('dz-totals').innerHTML = totalsHtml(t, files.length, ignoredCount);
        });
    }

    function totalsHtml(t, fileCount, ignoredCount) {
        var html = '<div class="result-grid">';
        var tiles = [
            ['Files processed', fileCount, ''],
            ['Fills imported', t.imported, ''],
            ['Duplicates skipped', t.dup, ''],
            ['Rows skipped', t.skip, t.skip > 0 ? 'neg' : ''],
            ['Trades created', t.created, ''],
            ['Trades updated', t.updated, ''],
            ['Open positions', t.open, ''],
            ['Failed files', t.failed, t.failed > 0 ? 'neg' : '']
        ];
        tiles.forEach(function (tile) {
            html += '<div class="result-tile"><span class="r-label">' + tile[0] + '</span>' +
                '<span class="r-num ' + tile[2] + '">' + tile[1] + '</span></div>';
        });
        html += '<div class="result-tile"><span class="r-label">Net of new trades</span>' +
            '<span class="r-num ' + (t.net > 0 ? 'pos' : (t.net < 0 ? 'neg' : '')) + '">' + usd(t.net) + '</span></div>';
        html += '</div>';

        if (ignoredCount > 0) {
            html += '<p class="muted small">' + ignoredCount + ' non-CSV/TXT file' + (ignoredCount === 1 ? ' was' : 's were') + ' ignored.</p>';
        }
        if (t.accounts.length) {
            html += '<div class="chips">';
            t.accounts.forEach(function (a) {
                html += '<span class="chip">' + esc(a.name) + ' &middot; ' + a.rows + ' fills</span>';
            });
            html += '</div>';
        }
        if (t.errors.length) {
            html += '<ul class="error-list">';
            t.errors.slice(0, 50).forEach(function (err) {
                html += '<li>' + esc(err) + '</li>';
            });
            html += '</ul>';
        }
        if (t.passed.length) {
            html += '<ul class="compact-list" style="margin-top: 12px;">';
            t.passed.forEach(function (p) {
                html += '<li><strong>' + esc(p.name) + '</strong> passed its evaluation (' +
                    usd(p.net_pnl) + ' vs ' + usd(p.target) + ' target) &mdash; marked Passed evaluation and archived.</li>';
            });
            html += '</ul>';
        }
        html += '<div style="margin-top: 14px; display: flex; gap: 10px;">' +
            '<a class="btn btn-primary" href="' + dz.dataset.tradesUrl + '">View trades</a>' +
            '<a class="btn" href="' + dz.dataset.dashUrl + '">Dashboard</a></div>';
        return html;
    }

    function renderError(message) {
        result.innerHTML = '<div class="panel-err"><strong>Import failed.</strong><br>' + esc(message) + '</div>';
    }

    function usd(v) {
        return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(v || 0);
    }

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
})();
</script>
<?php require __DIR__ . '/../layout/footer.php'; ?>
