<?php
$title = 'Trade chart · ' . $pkg['trade_id_label'];
$u = require_login();
require __DIR__ . '/../layout/header.php';

$durationSeconds = null;
if ($pkg['first_event_utc'] !== null && $pkg['last_event_utc'] !== null) {
    $a = DateTimeImmutable::createFromFormat('Y-m-d H:i:s.v', (string)$pkg['first_event_utc']);
    $b = DateTimeImmutable::createFromFormat('Y-m-d H:i:s.v', (string)$pkg['last_event_utc']);
    if ($a !== false && $b !== false) {
        $durationSeconds = (int)($b->getTimestamp() - $a->getTimestamp());
    }
}
?>
<div class="page-head">
    <div class="month-head">
        <h1><?= e($pkg['symbol']) ?> <span class="muted" style="font-size: 16px;"><?= e($pkg['trade_id_label']) ?></span></h1>
        <a class="btn btn-sm" href="<?= url('/charts') ?>">&lsaquo; All charts</a>
    </div>
    <span class="muted">
        <?= e($pkg['account_name']) ?> &middot;
        <?= e(ny_time((string)$pkg['first_event_utc'], 'M j, H:i:s')) ?> &ndash; <?= e(ny_time((string)$pkg['last_event_utc'], 'H:i:s')) ?> (ET)
    </span>
</div>

<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Net P&amp;L <?= info_tip('Package result as exported by NinjaTrader (TradePnL), commissions excluded here and shown separately.') ?></span>
        <span class="stat-value <?= pnl_class((float)$pkg['net_pnl']) ?>"><?= fmt_money($pkg['net_pnl']) ?></span>
        <span class="stat-sub">TradePnL from export</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Commission <?= info_tip('Total cost of this trade: per-side fee (' . fmt_money($feeBase) . ' NT base + ' . fmt_money($feeExtra) . ' account add-on = ' . fmt_money($feePerSide) . ') × contracts × sides (entry + exit). Scales with quantity — 1 lot = ' . fmt_money($feePerSide * 2) . ', 2 lots = ' . fmt_money($feePerSide * 4) . ', etc. Auto-computed when the NT export writes TradeCommission = 0.') ?></span>
        <span class="stat-value"><?= fmt_money($pkg['commission']) ?></span>
        <span class="stat-sub"><?= e(fmt_money($feePerSide)) ?> per side per contract</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Duration <?= info_tip('Time between the first entry event and the last exit event of this package.') ?></span>
        <span class="stat-value"><?= fmt_duration($durationSeconds) ?></span>
        <span class="stat-sub">first entry to last exit</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Events</span>
        <span class="stat-value"><?= (int)$pkg['events_count'] ?></span>
        <span class="stat-sub">entries, adds, exits</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Bars</span>
        <span class="stat-value"><?= (int)$pkg['bars_count'] ?></span>
        <span class="stat-sub">1-minute candles around the trade</span>
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head">
        <h2 id="chartTitle"><?= e($pkg['raw_symbol']) ?> &mdash; 1-minute bars (ET)</h2>
        <span style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
            <?php if (!empty($market['has'])): ?>
                <button type="button" class="btn btn-sm" id="btnRangeTrade">Trade window</button>
                <?php foreach ($market['presets'] as $p): ?>
                    <button type="button" class="btn btn-sm range-btn" data-from="<?= e($p['from']) ?>" data-to="<?= e($p['to']) ?>"><?= e($p['label']) ?></button>
                <?php endforeach; ?>
            <?php endif; ?>
            <button type="button" class="btn btn-sm" id="expandChart">Expand &#9974;</button>
        </span>
    </div>
    <div class="chart-panel" id="chartPanelWrap"><div id="pkgChart"></div></div>
    <div class="card-body muted small" style="padding: 6px 14px 10px;">
        Mouse wheel: zoom &middot; drag chart: pan &middot; drag the price axis: vertical scale &middot;
        Expand: fullscreen, Esc to leave. The default view is your NinjaTrader export&rsquo;s
        PRE/POST window around the trade.
        <?php if (!empty($market['has'])): ?>
            The <strong>Session / Week / Month / All data</strong> buttons extend the chart from
            your imported session-bar history &mdash; coarser resolutions load automatically for wide ranges.
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <div class="card-head"><h2>Events</h2></div>
    <div class="table-scroll">
        <table class="table">
            <thead>
            <tr>
                <th>#</th><th>Time (ET)</th><th>Type</th><th>Side</th>
                <th class="num">Qty</th><th class="num">Price</th><th>Order</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($events as $ev): ?>
                <tr>
                    <td class="muted"><?= (int)$ev['seq'] ?></td>
                    <td class="mono"><?= e(ny_time_ms((string)$ev['event_utc'])) ?></td>
                    <td><span class="side <?= $ev['event_type'] === 'ENTRY' ? 'side-long' : ($ev['event_type'] === 'EXIT' ? 'side-short' : 'side-open') ?>"><?= e(strtolower(str_replace('_', ' ', (string)$ev['event_type']))) ?></span></td>
                    <td><span class="side side-<?= e($ev['side']) ?>"><?= e($ev['side']) ?></span></td>
                    <td class="num"><?= (int)$ev['qty'] ?></td>
                    <td class="num"><?= e(fmt_price($ev['price'])) ?></td>
                    <td class="muted"><?= e((string)($ev['order_name'] ?? '—')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body">
        <p class="muted small" style="margin: 0;">
            Bars come from the export&rsquo;s <span class="mono">BarTimeUtc</span>; event times were converted from the
            exporting machine&rsquo;s clock using the offset derived from each file. Everything is stored in UTC and
            displayed in New York time &mdash; if a package spans the 2 AM Sunday DST switch, wall-clock labels after
            the switch can be off by an hour within that package (the chart shape stays exact).
        </p>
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
    series.setData(P.bars);
    if (P.markers.length) {
        series.setMarkers(P.markers);
    }
    (P.priceLines || []).forEach(function (pl) {
        series.createPriceLine(pl);
    });

    chart.timeScale().fitContent();

    // --- Shared market-data ranges -------------------------------------
    var titleEl = document.getElementById('chartTitle');
    var baseTitle = titleEl ? titleEl.textContent : '';
    var tfLabels = {1: '1-minute', 5: '5-minute', 15: '15-minute', 60: '1-hour', 240: '4-hour', 1440: 'daily'};

    function setBusy(on) {
        document.querySelectorAll('.range-btn, #btnRangeTrade').forEach(function (b) { b.disabled = on; });
    }

    // Market bars are start-stamped, so markers snap DOWN into the bar that
    // contains the event. tf=1 → the exact minute; wider views → the bucket.
    function snappedMarkers(tf) {
        return (P.markers || []).map(function (m) {
            var t = Math.floor((m.time - M.etShift) / (tf * 60)) * (tf * 60) + M.etShift;
            return Object.assign({}, m, { time: t });
        });
    }

    function loadMarket(from, to) {
        setBusy(true);
        var url = <?= json_encode(url('/charts/bars')) ?> +
            '?symbol=' + encodeURIComponent(M.symbol) +
            '&from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to);
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                setBusy(false);
                if (!d.ok || !d.bars.length) return;
                series.setData(d.bars);
                if (P.markers.length) {
                    series.setMarkers(snappedMarkers(d.tf));
                }
                if (titleEl) {
                    titleEl.textContent = baseTitle.replace('1-minute', tfLabels[d.tf] || (d.tf + '-minute'));
                }
                chart.timeScale().fitContent();
            })
            .catch(function () { setBusy(false); });
    }

    document.querySelectorAll('.range-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            loadMarket(btn.dataset.from, btn.dataset.to);
        });
    });

    var tradeBtn = document.getElementById('btnRangeTrade');
    if (tradeBtn) {
        tradeBtn.addEventListener('click', function () {
            series.setData(P.bars);
            if (P.markers.length) {
                series.setMarkers(P.markers);
            }
            if (titleEl) {
                titleEl.textContent = baseTitle;
            }
            chart.timeScale().fitContent();
        });
    }

    // Fullscreen toggle: wheel zooms, drag pans, Esc always leaves.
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
