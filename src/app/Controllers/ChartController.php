<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\MarketBar;
use App\Models\Trade;
use App\Models\TradePackage;

class ChartController
{
    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        // Optional ET date range (by trade/package day). Default: last 30 days —
        // with journal trades included the full history is too long for one page.
        $et = new \DateTimeZone('America/New_York');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : '';
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : '';
        $filtered = $from !== '' || $to !== '';
        if ($from === '') {
            $from = (new \DateTimeImmutable('now', $et))->modify('-29 days')->format('Y-m-d');
        }
        $fromUtc = (new \DateTimeImmutable($from . ' 00:00:00', $et))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $toUtc = $to !== ''
            ? (new \DateTimeImmutable($to . ' 23:59:59', $et))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')
            : (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $packages = TradePackage::forUser($userId);
        $trades = Trade::journalForCharts($userId, $fromUtc, $toUtc);

        // Which journal trades already have a package charting them?
        $packageTimes = [];
        foreach ($packages as $p) {
            $key = (int)$p['account_id'] . ':' . (int)$p['instrument_id'];
            $packageTimes[$key][] = (float)strtotime((string)$p['first_event_utc']);
        }

        $rows = [];
        foreach ($packages as $p) {
            $ts = (float)strtotime((string)$p['first_event_utc']);
            if ($ts < strtotime($fromUtc) || $ts > strtotime($toUtc)) {
                continue;
            }
            $rows[] = ['ts' => $ts, 'kind' => 'package', 'p' => $p];
        }
        foreach ($trades as $t) {
            $key = (int)$t['account_id'] . ':' . (int)$t['instrument_id'];
            $entryTs = (float)strtotime((string)$t['entry_at']);
            if (isset($packageTimes[$key])) {
                foreach ($packageTimes[$key] as $pt) {
                    if (abs($pt - $entryTs) <= 120) {
                        continue 2; // the package already charts this trade
                    }
                }
            }
            $rows[] = ['ts' => $entryTs, 'kind' => 'trade', 't' => $t];
        }
        usort($rows, static fn ($a, $b) => $b['ts'] <=> $a['ts']);

        view('charts/index', [
            'rows' => $rows,
            'from' => $filtered ? $from : '',
            'to' => $to,
            'filtered' => $filtered,
            'packageCount' => count(array_filter($rows, static fn ($r) => $r['kind'] === 'package')),
            'tradeCount' => count(array_filter($rows, static fn ($r) => $r['kind'] === 'trade')),
        ]);
    }

    /** Journal trade charted against the shared market bars (no package needed). */
    public function trade(string $id): void
    {
        $user = require_login();
        $t = Trade::findForUser((int)$user['id'], (int)$id);
        if (!$t || (int)$t['is_open'] === 1) {
            view('errors/404', [], 404);
        }

        $instrumentId = (int)$t['instrument_id'];
        $entryTs = (int)strtotime((string)$t['entry_at']);
        $exitTs = (int)strtotime((string)$t['exit_at']);

        $coverage = MarketBar::coverage($instrumentId);
        $hasMarketData = $coverage !== null
            && MarketBar::hasBarsBetween(
                $instrumentId,
                gmdate('Y-m-d H:i:s', $entryTs - 21600),
                gmdate('Y-m-d H:i:s', $exitTs + 21600)
            );

        // Initial view: the trade's session at native resolution.
        $sessionFrom = gmdate('Y-m-d 00:00:00', $entryTs);
        $sessionTo = gmdate('Y-m-d 23:59:59', $entryTs);
        $tf = MarketBar::resolutionFor($instrumentId, $sessionFrom, $sessionTo);
        $barRows = MarketBar::fetchRange($instrumentId, $tf, $sessionFrom, $sessionTo);

        $etZone = new \DateTimeZone('America/New_York');
        $etShift = 0;
        if ($barRows) {
            $etShift = (new \DateTimeImmutable($barRows[0]['time'], new \DateTimeZone('UTC')))
                ->setTimezone($etZone)->getOffset();
        }

        // Market bars are START-stamped: markers snap DOWN into their bar.
        $chartBars = [];
        foreach ($barRows as $b) {
            $chartBars[] = [
                'time' => strtotime($b['time']) + $etShift,
                'open' => (float)$b['open'],
                'high' => (float)$b['high'],
                'low' => (float)$b['low'],
                'close' => (float)$b['close'],
            ];
        }

        $GREEN = '#22c55e';
        $RED = '#f0524f';
        $isLong = $t['side'] === 'long';
        $snap = static fn (int $ts): int => (int)(floor($ts / ($tf * 60)) * ($tf * 60));

        $fmtPrice = rtrim(rtrim(sprintf('%.2F', (float)$t['entry_price']), '0'), '.');
        $markers = [
            [
                'time' => $snap($entryTs) + $etShift,
                'position' => $isLong ? 'belowBar' : 'aboveBar',
                'color' => $isLong ? $GREEN : $RED,
                'shape' => $isLong ? 'arrowUp' : 'arrowDown',
                'text' => 'Entry ' . $fmtPrice . ' × ' . (int)$t['quantity'],
            ],
            [
                'time' => $snap($exitTs) + $etShift,
                'position' => $isLong ? 'aboveBar' : 'belowBar',
                'color' => $isLong ? $RED : $GREEN,
                'shape' => $isLong ? 'arrowDown' : 'arrowUp',
                'text' => 'Exit ' . rtrim(rtrim(sprintf('%.2F', (float)$t['exit_price']), '0'), '.') . ' × ' . (int)$t['quantity'],
            ],
        ];
        $priceLines = [
            [
                'price' => (float)$t['entry_price'],
                'color' => $isLong ? $GREEN : $RED,
                'lineWidth' => 1,
                'lineStyle' => 2,
                'axisLabelVisible' => false,
                'title' => 'Entry ' . $fmtPrice,
            ],
            [
                'price' => (float)$t['exit_price'],
                'color' => $isLong ? $RED : $GREEN,
                'lineWidth' => 1,
                'lineStyle' => 2,
                'axisLabelVisible' => false,
                'title' => 'Exit ' . rtrim(rtrim(sprintf('%.2F', (float)$t['exit_price']), '0'), '.'),
            ],
        ];

        $chart = [
            'bars' => $chartBars,
            'markers' => $markers,
            'priceLines' => $priceLines,
        ];

        view('charts/trade', [
            't' => $t,
            'chart' => $chart,
            'hasMarketData' => $hasMarketData,
            'tf' => $tf,
            'market' => [
                'symbol' => (string)$t['symbol'],
                'has' => $hasMarketData,
                'presets' => $this->marketPresets($instrumentId, $entryTs, $coverage),
                'etShift' => $etShift,
            ],
        ]);
    }

    public function show(string $id): void
    {
        $user = require_login();
        $pkg = TradePackage::findForUser((int)$user['id'], (int)$id);
        if (!$pkg) {
            view('errors/404', [], 404);
        }

        $bars = TradePackage::bars((int)$pkg['id']);
        $events = TradePackage::events((int)$pkg['id']);

        $utc = new \DateTimeZone('UTC');
        $etZone = new \DateTimeZone('America/New_York');

        // ET display shift (seconds at the package's first bar), applied to every
        // bar and marker time so the chart axis shows ET wall-clock. DST-exact for
        // any package not spanning the 2 AM Sunday switch (documented in the view).
        $etShift = 0;
        if ($bars) {
            $firstBar = new \DateTimeImmutable((string)$bars[0]['bar_ts_utc'], $utc);
            $etShift = $firstBar->setTimezone($etZone)->getOffset();
        }

        $chartBars = [];
        foreach ($bars as $b) {
            $chartBars[] = [
                'time' => strtotime((string)$b['bar_ts_utc']) + $etShift,
                'open' => (float)$b['open'],
                'high' => (float)$b['high'],
                'low' => (float)$b['low'],
                'close' => (float)$b['close'],
            ];
        }

        $GREEN = '#22c55e';
        $RED = '#f0524f';

        $markers = [];
        $priceLines = [];
        foreach ($events as $ev) {
            // Bars are end-stamped (the 11:46 bar covers 11:45:00-11:45:59), and the
            // exporter attaches each event to exactly such a bar row. Anchor markers
            // to that bar: the minute containing the event, rounded UP to its end stamp.
            $time = (int)(floor(strtotime((string)$ev['event_utc']) / 60) * 60) + 60 + $etShift;
            $price = (float)$ev['price'];
            $isLong = $ev['side'] === 'long';
            $label = $ev['event_type'] === 'PARTIAL_EXIT'
                ? 'Partial'
                : ucfirst(strtolower((string)$ev['event_type']));
            $text = $label . ' ' . (int)$ev['qty'] . ' @ ' . rtrim(rtrim(sprintf('%.2F', $price), '0'), '.');

            switch ($ev['event_type']) {
                case 'ENTRY':
                    $markers[] = [
                        'time' => $time,
                        'position' => $isLong ? 'belowBar' : 'aboveBar',
                        'color' => $isLong ? $GREEN : $RED,
                        'shape' => $isLong ? 'arrowUp' : 'arrowDown',
                        'text' => $text,
                    ];
                    $priceLines[] = [
                        'price' => $price,
                        'color' => $isLong ? $GREEN : $RED,
                        'lineWidth' => 1,
                        'lineStyle' => 2, // dashed
                        'axisLabelVisible' => false,
                        'title' => 'Entry ' . rtrim(rtrim(sprintf('%.2F', $price), '0'), '.'),
                    ];
                    break;
                case 'ADD':
                    $markers[] = [
                        'time' => $time,
                        'position' => $isLong ? 'belowBar' : 'aboveBar',
                        'color' => $isLong ? $GREEN : $RED,
                        'shape' => 'circle',
                        'text' => $text,
                    ];
                    break;
                case 'PARTIAL_EXIT':
                    $markers[] = [
                        'time' => $time,
                        'position' => $isLong ? 'aboveBar' : 'belowBar',
                        'color' => $isLong ? $RED : $GREEN,
                        'shape' => $isLong ? 'arrowDown' : 'arrowUp',
                        'text' => $text,
                    ];
                    break;
                case 'EXIT':
                default:
                    $markers[] = [
                        'time' => $time,
                        'position' => $isLong ? 'aboveBar' : 'belowBar',
                        'color' => $isLong ? $RED : $GREEN,
                        'shape' => $isLong ? 'arrowDown' : 'arrowUp',
                        'text' => $text,
                    ];
                    break;
            }
        }

        $chart = [
            'bars' => $chartBars,
            'markers' => $markers,
            'priceLines' => $priceLines,
        ];

        // Shared market-data context: when bar data exists for this instrument,
        // the trade chart can extend far beyond the 30/30 package window.
        $instrumentId = (int)$pkg['instrument_id'];
        $coverage = MarketBar::coverage($instrumentId);
        $firstEventTs = (int)strtotime((string)$pkg['first_event_utc']);
        $lastEventTs = (int)strtotime((string)$pkg['last_event_utc']);
        $hasMarketData = $coverage !== null
            && MarketBar::hasBarsBetween(
                $instrumentId,
                gmdate('Y-m-d H:i:s', $firstEventTs - 21600),
                gmdate('Y-m-d H:i:s', $lastEventTs + 21600)
            );

        // Preset ranges (UTC), backward-biased: levels worth reviewing form
        // BEFORE the trade, so context extends to its left.
        $presets = $this->marketPresets($instrumentId, $firstEventTs, $coverage);

        view('charts/show', [
            'pkg' => $pkg,
            'bars' => $bars,
            'events' => $events,
            'chart' => $chart,
            'market' => [
                'symbol' => (string)$pkg['symbol'],
                'has' => $hasMarketData,
                'presets' => $presets,
                'etShift' => $etShift,
            ],
        ]);
    }

    /** JSON: shared market bars for a UTC range (AJAX from the trade chart). */
    public function bars(): void
    {
        require_login();

        $symbol = strtoupper(trim((string)($_GET['symbol'] ?? '')));
        $from = trim((string)($_GET['from'] ?? ''));
        $to = trim((string)($_GET['to'] ?? ''));

        header('Content-Type: application/json; charset=utf-8');

        if ($symbol === '' || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $to)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid parameters.']);
            return;
        }
        if (strtotime($to) <= strtotime($from)) {
            echo json_encode(['ok' => false, 'error' => 'Empty range.']);
            return;
        }

        $stmt = db()->prepare('SELECT id FROM instruments WHERE symbol = ? AND is_active = 1');
        $stmt->execute([$symbol]);
        $instrumentId = $stmt->fetchColumn();
        if ($instrumentId === false) {
            echo json_encode(['ok' => false, 'error' => 'Unknown instrument.']);
            return;
        }
        $instrumentId = (int)$instrumentId;

        $tf = MarketBar::resolutionFor($instrumentId, $from, $to);
        $rows = MarketBar::fetchRange($instrumentId, $tf, $from, $to);

        // Constant ET display shift anchored at the first bar — the same
        // approach (and documented DST caveat) as the package chart.
        $etShift = 0;
        if ($rows) {
            $etShift = (new \DateTimeImmutable($rows[0]['time'], new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone('America/New_York'))->getOffset();
        }

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'time' => strtotime($r['time']) + $etShift,
                'open' => $r['open'],
                'high' => $r['high'],
                'low' => $r['low'],
                'close' => $r['close'],
                'volume' => $r['volume'],
            ];
        }

        echo json_encode(['ok' => true, 'tf' => $tf, 'bars' => $out]);
    }

    /**
     * Range presets (UTC) around an anchor timestamp, backward-biased so the
     * context extends to the trade's left. Appends "All data" when the
     * instrument has imported bars.
     *
     * @param array{from: string, to: string}|null $coverage
     * @return array<int, array{label: string, from: string, to: string}>
     */
    private function marketPresets(int $instrumentId, int $anchorTs, ?array $coverage): array
    {
        $dayStart = (int)strtotime(gmdate('Y-m-d', $anchorTs) . ' 00:00:00');
        $dayEnd = $dayStart + 86400 - 1;
        $mkRange = static fn (string $label, int $fromTs, int $toTs): array => [
            'label' => $label,
            'from' => gmdate('Y-m-d H:i:s', $fromTs),
            'to' => gmdate('Y-m-d H:i:s', $toTs),
        ];
        $presets = [
            $mkRange('Session', $dayStart, $dayEnd),
            $mkRange('Week', $dayStart - 7 * 86400, $dayEnd + 86400),
            $mkRange('Month', $dayStart - 30 * 86400, $dayEnd + 86400),
            $mkRange('3 Months', $dayStart - 90 * 86400, $dayEnd + 86400),
        ];
        if ($coverage !== null) {
            $presets[] = ['label' => 'All data', 'from' => $coverage['from'], 'to' => $coverage['to']];
        }
        return $presets;
    }
}
