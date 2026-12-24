<?php
$title = 'Trade chart · #' . (int)$t['id'];
$u = require_login();
require __DIR__ . '/../layout/header.php';

$durationSeconds = null;
if ($t['entry_at'] !== null && $t['exit_at'] !== null) {
    $a = strtotime((string)$t['entry_at']);
    $b = strtotime((string)$t['exit_at']);
    if ($a !== false && $b !== false && $b >= $a) {
        $durationSeconds = $b - $a;
    }
}
?>
<div class="page-head">
    <div class="month-head">
        <h1><?= e($t['symbol']) ?> <span class="muted" style="font-size: 16px;"><?= e($t['side']) ?> <?= (int)$t['quantity'] ?><?= $t['created_from'] === 'manual' ? ' · manual' : '' ?></span></h1>
        <a class="btn btn-sm" href="<?= url('/charts') ?>">&lsaquo; All charts</a>
    </div>
    <span class="muted">
        <?= e($t['account_name']) ?> &middot;
        <?= e(ny_time((string)$t['entry_at'], 'M j, H:i:s')) ?> &ndash; <?= e(ny_time((string)$t['exit_at'], 'H:i:s')) ?> (ET)
    </span>
</div>

<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Net P&amp;L <?= info_tip('Journal net: points × point value × quantity − commissions. Manual entries carry the commission you typed.') ?></span>
        <span class="stat-value <?= pnl_class((float)$t['net_pnl']) ?>"><?= fmt_money($t['net_pnl']) ?></span>
        <span class="stat-sub">journal record</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Points <?= info_tip('Signed price move in instrument points.') ?></span>
        <span class="stat-value <?= pnl_class((float)$t['points']) ?>"><?= e(fmt_price($t['points'])) ?></span>
        <span class="stat-sub">entry to exit</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Entry &rarr; Exit</span>
        <span class="stat-value" style="font-size: 17px;"><?= e(fmt_price($t['entry_price'])) ?> &rarr; <?= e(fmt_price($t['exit_price'])) ?></span>
        <span class="stat-sub"><?= (int)$t['quantity'] ?> contract<?= (int)$t['quantity'] === 1 ? '' : 's' ?></span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Commission</span>
        <span class="stat-value"><?= fmt_money($t['commission']) ?></span>
        <span class="stat-sub">per journal record</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Duration <?= info_tip('Entry fill to exit fill.') ?></span>
        <span class="stat-value"><?= $durationSeconds !== null ? e(fmt_duration($durationSeconds)) : '&mdash;' ?></span>
        <span class="stat-sub">in the market</span>
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head">
        <h2 id="chartTitle"><?= e($t['symbol']) ?> &mdash; <?= e($t['account_name']) ?></h2>
        <span style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
            <?php if (!empty($market['has'])): ?>
                <?php foreach ($market['presets'] as $p): ?>
                    <button type="button" class="btn btn-sm range-btn" data-from="<?= e($p['from']) ?>" data-to="<?= e($p['to']) ?>"><?= e($p['label']) ?></button>
                <?php endforeach; ?>
            <?php endif; ?>
            <button type="button" class="btn btn-sm" id="expandChart">Expand &#9974;</button>
        </span>
    </div>
    <div class="chart-panel" id="chartPanelWrap"><div id="pkgChart"></div></div>
    <div id="chartNotice" class="chart-notice" hidden></div>
    <div class="card-body muted small" style="padding: 6px 14px 10px;">
        <?php if ($hasMarketData): ?>
            Mouse wheel: zoom &middot; drag chart: pan &middot; Expand: fullscreen, Esc to leave.
            The chart is built from your imported session-bar history &mdash; ET Day/CME Session/Week/Month/3 Months/All data
            extend it, coarser resolutions load automatically for wide ranges. Volume and VWAP are overlaid.
        <?php else: ?>
            No imported bar data covers this trade yet. Import the matching session bars
            (or a NinjaTrader <span class="mono">Last.txt</span> history file) and the chart fills in here.
        <?php endif; ?>
    </div>
</section>

<script>window.__PKG__ = <?= json_encode($chart, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
<script>window.__MARKET__ = <?= json_encode($market, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
<script src="<?= asset_url('assets/js/vendor/lightweight-charts.standalone.production.js') ?>"></script>
<script>
(function () {
    var P = window.__PKG__;
    var M = window.__MARKET__ || {has: false};
    var el = document.getElementById('pkgChart');
    if (typeof LightweightCharts === 'undefined' || !el || !P.bars.length) return;

    var chart = LightweightCharts.createChart(el, {
        layout: {
            background: { type: 'solid', color: '#0b0e14' },
            textColor: '#8a93ab',
            fontSize: 11
        },
        grid: {
            vertLines: { color: 'rgba(35, 44, 64, 0.5)' },
            horzLines: { color: 'rgba(35, 44, 64, 0.5)' }
        },
        timeScale: { timeVisible: true, secondsVisible: false, borderColor: '#232c40' },
        rightPriceScale: { borderColor: '#232c40' },
        crosshair: { mode: LightweightCharts.CrosshairMode.Normal },
        autoSize: true
    });

    var series = chart.addCandlestickSeries({
        upColor: '#22c55e',
        downColor: '#f0524f',
        borderVisible: false,
        wickUpColor: '#22c55e',
        wickDownColor: '#f0524f'
    });
    var volumeSeries = chart.addHistogramSeries({
        priceFormat: { type: 'volume' },
        priceScaleId: '',
        scaleMargins: { top: 0.82, bottom: 0 },
        lastValueVisible: false,
        priceLineVisible: false
    });
    var vwapSeries = chart.addLineSeries({
        color: '#4f8cff',
        lineWidth: 1,
        lastValueVisible: false,
        priceLineVisible: false,
        crosshairMarkerVisible: false
    });

    function volumeData(bars) {
        return bars.map(function (b) {
            return {
                time: b.time,
                value: b.volume || 0,
                color: (b.close >= b.open) ? 'rgba(34, 197, 94, 0.35)' : 'rgba(240, 82, 79, 0.35)'
            };
        });
    }

    function vwapData(bars) {
        var cumPV = 0, cumV = 0, out = [];
        bars.forEach(function (b) {
            var v = b.volume || 0;
            var tp = ((b.high + b.low + b.close) / 3);
            cumPV += tp * v;
            cumV += v;
            out.push({ time: b.time, value: cumV > 0 ? cumPV / cumV : b.close });
        });
        return out;
    }

    function setChartData(bars) {
        series.setData(bars);
        volumeSeries.setData(volumeData(bars));
        vwapSeries.setData(vwapData(bars));
    }

    setChartData(P.bars);
    if (P.markers.length) {
        series.setMarkers(P.markers);
    }
    (P.priceLines || []).forEach(function (pl) {
        series.createPriceLine(pl);
    });

    chart.timeScale().fitContent();

    var noticeEl = document.getElementById('chartNotice');
    function showNotice(msg) {
        if (!noticeEl) return;
        noticeEl.textContent = msg || '';
        noticeEl.hidden = !msg;
    }

    var titleEl = document.getElementById('chartTitle');
    var baseTitle = titleEl ? titleEl.textContent : '';
    var tfLabels = {1: '1-minute', 5: '5-minute', 15: '15-minute', 60: '1-hour', 240: '4-hour', 1440: 'daily'};

    function setBusy(on) {
        document.querySelectorAll('.range-btn').forEach(function (b) { b.disabled = on; });
    }

    // Market bars are start-stamped: markers snap DOWN into the bar that
    // contains the event (exact minute at tf=1, the bucket when wider).
    function snappedMarkers(tf) {
        return (P.markers || []).map(function (m) {
            var t = Math.floor((m.time - M.etShift) / (tf * 60)) * (tf * 60) + M.etShift;
            return Object.assign({}, m, { time: t });
        });
    }

    function loadMarket(from, to) {
        setBusy(true);
        showNotice('');
        var url = <?= json_encode(url('/charts/bars')) ?> +
            '?symbol=' + encodeURIComponent(M.symbol) +
            '&from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to);
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                setBusy(false);
                if (!d.ok) {
                    showNotice(d.error || 'Could not load that market range.');
                    return;
                }
                if (!d.bars.length) {
                    showNotice('No ' + (M.symbol || 'market') + ' bars found in this range. Previous chart kept — try a wider preset or import more bar history.');
                    return;
                }
                setChartData(d.bars);
                if (P.markers.length) {
                    series.setMarkers(snappedMarkers(d.tf));
                }
                if (titleEl) {
                    titleEl.textContent = baseTitle + ' — ' + (tfLabels[d.tf] || (d.tf + '-minute'));
                }
                chart.timeScale().fitContent();
            })
            .catch(function () {
                setBusy(false);
                showNotice('Failed to load market data for that range. Check your connection and try again.');
            });
    }

    document.querySelectorAll('.range-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            loadMarket(btn.dataset.from, btn.dataset.to);
        });
    });

    var fsBtn = document.getElementById('expandChart');
    var fsOn = false;
    function setFullscreen(on) {
        fsOn = on;
        if (on) {
            document.body.classList.add('chart-fs');
            fsBtn.innerHTML = 'Collapse &#10062;';
        } else {
            document.body.classList.remove('chart-fs');
            fsBtn.innerHTML = 'Expand &#9974;';
        }
        chart.timeScale().fitContent();
    }
    if (fsBtn) {
        fsBtn.addEventListener('click', function () {
            setFullscreen(!fsOn);
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && fsOn) {
            setFullscreen(false);
        }
    });
})();
</script>
<?php require __DIR__ . '/../layout/footer.php'; ?>
