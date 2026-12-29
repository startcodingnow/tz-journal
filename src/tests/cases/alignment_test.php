<?php
declare(strict_types=1);

/**
 * Clock-alignment and fingerprint-dedup contract tests (pure cores, no DB).
 * These lock in the self-healing behavior that protects imports from wrong
 * exporter clocks and cross-format duplicates.
 */

use App\Services\FillFingerprint;
use App\Services\NinjaTraderImporter;
use App\Services\OrdersImporter;
use App\Services\TradePackageImporter;

/* ------------------------------------------------------------------
 * Orders clock alignment (fill pairs vs market bars, 30-min granularity)
 * ------------------------------------------------------------------ */

/** Six fills at distinct prices, one candidate bar each => decisive pairs. */
function sixFills(int $offsetSec): array
{
    $base = strtotime('2026-12-10 14:00:00') + $offsetSec;
    $prices = [100.0, 101.0, 100.5, 102.0, 101.5, 103.0];
    $fills = [];
    foreach ($prices as $i => $p) {
        $fills[] = ['ts' => $base + $i * 65, 'price' => $p];
    }
    return $fills;
}

/** Tight bars: each contains exactly one fill price (0.25 slack respected). */
function tightBars(int $offsetSec): array
{
    $base = strtotime('2026-12-10 14:00:00') + $offsetSec;
    $bars = [];
    foreach ([100.0, 101.0, 100.5, 102.0, 101.5, 103.0] as $i => $p) {
        $t = $base + $i * 65;
        $t = (int)(floor($t / 60) * 60); // bar starts at the minute
        $bars[] = ['t' => $t, 'high' => $p + 0.25, 'low' => $p - 0.25];
    }
    return $bars;
}

test('orders clock: aligned file votes shift 0', function () {
    $fills = [1 => sixFills(5)];
    $market = [1 => tightBars(0)];
    // Claimed times carry +5s vs bar starts; the true bars sit at the same
    // minutes => everything votes 0.
    $r = OrdersImporter::clockShiftFromVotes($fills, $market);
    expect_eq($r, 0, 'aligned file corrects by 0');
});

test('orders clock: +4h travel file corrects by -4h', function () {
    $fills = [1 => sixFills(4 * 3600 + 5)]; // machine clock 4h fast
    $market = [1 => tightBars(0)];
    $r = OrdersImporter::clockShiftFromVotes($fills, $market);
    expect_eq($r, -4 * 3600, 'travel clock corrected');
});

test('orders clock: no market data => null (fall back to assumed tz)', function () {
    $fills = [1 => sixFills(5)];
    $r = OrdersImporter::clockShiftFromVotes($fills, [1 => []]);
    expect_null($r, 'no bars, no alignment');
});

test('orders clock: wide-range noise dilutes itself to null', function () {
    // Bars spanning +/-3h whose ranges cover every fill price: each pair
    // collects more than 8 distinct shift buckets => uninformative => null.
    $fills = [1 => sixFills(5)];
    $base = strtotime('2026-12-10 14:00:00');
    $bars = [];
    for ($m = -180; $m <= 180; $m++) {
        $bars[] = ['t' => $base + $m * 60, 'high' => 110.0, 'low' => 90.0];
    }
    $r = OrdersImporter::clockShiftFromVotes($fills, [1 => $bars]);
    expect_null($r, 'noisy market does not produce a confident correction');
});

/* ------------------------------------------------------------------
 * Cross-format fingerprint dedup
 * ------------------------------------------------------------------ */

function fill(int $dir, float $price, string $at, int $iid = 1, int $qty = 1): array
{
    return ['instrument_id' => $iid, 'dir' => $dir, 'qty' => $qty, 'price' => $price, 'executed_at' => $at];
}

test('fingerprint: exact grid execution match is dropped', function () {
    $f = fill(1, 100.0, '2026-12-10 15:14:40');
    $known = [OrdersImporter::fp(1, 'buy', 1, 100.0, '2026-12-10 15:14:40') => true];
    $r = OrdersImporter::filterFingerprintCore([$f], $known, []);
    expect_eq(count($r['kept']), 0, 'dropped');
    expect_eq($r['dups'], 1, 'counted as duplicate');
});

test('fingerprint: manual entry match within 2 minutes and one tick is dropped', function () {
    $f = fill(1, 100.0, '2026-12-10 15:14:40'); // typed entry was 27s early
    $manual = [[1, 1, 'buy', 100.0, strtotime('2026-12-10 15:14:13')]];
    $r = OrdersImporter::filterFingerprintCore([$f], [], $manual);
    expect_eq(count($r['kept']), 0, 'manual duplicate dropped');
});

test('fingerprint: beyond the tolerance window the fill is kept', function () {
    $f = fill(1, 100.0, '2026-12-10 15:14:40');
    $tooLate = [[1, 1, 'buy', 100.0, strtotime('2026-12-10 15:12:39')]]; // 121s away
    $r = OrdersImporter::filterFingerprintCore([$f], [], $tooLate);
    expect_eq(count($r['kept']), 1, 'kept: time beyond tolerance');

    $wrongPrice = [[1, 1, 'buy', 100.50, strtotime('2026-12-10 15:14:13')]]; // half a tick over
    $r = OrdersImporter::filterFingerprintCore([$f], [], $wrongPrice);
    expect_eq(count($r['kept']), 1, 'kept: price beyond tolerance');

    $wrongSide = [[1, 1, 'sell', 100.0, strtotime('2026-12-10 15:14:13')]];
    $r = OrdersImporter::filterFingerprintCore([$f], [], $wrongSide);
    expect_eq(count($r['kept']), 1, 'kept: wrong side');

    $wrongInstrument = [[2, 1, 'buy', 100.0, strtotime('2026-12-10 15:14:13')]];
    $r = OrdersImporter::filterFingerprintCore([$f], [], $wrongInstrument);
    expect_eq(count($r['kept']), 1, 'kept: wrong instrument');
});

test('fingerprint: execution-grid sell fill shape matches shared core', function () {
    // Grid fills carry dir/qty keys (not order-report keys); the shared
    // FillFingerprint core must match them against stored executions and
    // manual trade entry/exit sides.
    $grid = ['instrument_id' => 1, 'dir' => -1, 'qty' => 1, 'price' => 99.5, 'executed_at' => '2026-12-10 15:14:40'];
    $known = [FillFingerprint::fp(1, 'sell', 1, 99.5, '2026-12-10 15:14:40') => true];
    $r = FillFingerprint::filterCore([$grid], $known, []);
    expect_eq(count($r['kept']), 0, 'grid sell fill dropped by exact fingerprint');
    expect_eq($r['dups'], 1, 'counted');

    // Manual short trade: entry= sell, exit= buy.
    $manual = [[1, 1, 'sell', 99.5, strtotime('2026-12-10 15:14:13')]];
    $r = FillFingerprint::filterCore([$grid], [], $manual);
    expect_eq(count($r['kept']), 0, 'grid sell fill dropped by manual short entry');
    expect_eq($r['dups'], 1, 'counted');
});

test('fingerprint: orders importer aliases share the same implementation', function () {
    $f = fill(1, 100.0, '2026-12-10 15:14:40');
    $known = [FillFingerprint::fp(1, 'buy', 1, 100.0, '2026-12-10 15:14:40') => true];
    expect_eq(OrdersImporter::fp(1, 'buy', 1, 100.0, '2026-12-10 15:14:40'), FillFingerprint::fp(1, 'buy', 1, 100.0, '2026-12-10 15:14:40'), 'same fp');
    $a = OrdersImporter::filterFingerprintCore([$f], $known, []);
    $b = FillFingerprint::filterCore([$f], $known, []);
    expect_eq($a, $b, 'same core result');
});

test('fingerprint: unknown fill passes through untouched', function () {
    $f = fill(-1, 99.0, '2026-12-10 16:00:00');
    $r = OrdersImporter::filterFingerprintCore([$f], [], []);
    expect_eq(count($r['kept']), 1, 'kept');
    expect_eq($r['dups'], 0, 'no duplicates');
    expect_eq($r['kept'][0]['price'], 99.0, 'payload unchanged');
});

test('grid commission fallback: zero/blank uses account fallback, file value wins', function () {
    expect_close(NinjaTraderImporter::resolveFillCommission(0.0, 1, 0.39), 0.39, 'live 1 lot fallback');
    expect_close(NinjaTraderImporter::resolveFillCommission(0.0, 2, 0.50), 1.00, 'Lucid 2 lots fallback');
    expect_close(NinjaTraderImporter::resolveFillCommission(0.0, 1, 0.0), 0.0, 'commission-free sim fallback');
    expect_close(NinjaTraderImporter::resolveFillCommission(0.39, 1, 0.50), 0.39, 'positive file value kept');
    expect_close(NinjaTraderImporter::resolveFillCommission(0.0, 1, null), 0.0, 'no fallback keeps zero');
});

/* ------------------------------------------------------------------
 * Package clock alignment (end-stamped packages vs start-stamped market)
 * ------------------------------------------------------------------ */

function pkgSample(string $claimedUtc, float $h, float $l): array
{
    return ['u' => $claimedUtc, 'h' => $h, 'l' => $l];
}

function mktBar(string $startUtc, float $h, float $l): array
{
    return [strtotime($startUtc) => [$h, $l]];
}

/** Union merge: preserves integer (timestamp) keys, unlike array_merge. */
function mktBars(array ...$bars): array
{
    $out = [];
    foreach ($bars as $b) {
        $out += $b;
    }
    return $out;
}

test('package clock: the real-world +2h exporter bug is corrected', function () {
    // Package claims BarTimeUtc 11:16 (end-stamped); true bar is 13:16
    // end-stamped == market bar start-stamped at 13:15 with the same OHLC.
    $samples = [
        pkgSample('2026-12-10 11:16:00', 100.5, 99.5),
        pkgSample('2026-12-10 11:17:00', 101.5, 100.5),
        pkgSample('2026-12-10 11:18:00', 102.5, 101.5),
        pkgSample('2026-12-10 11:19:00', 103.5, 102.5),
    ];
    $market = mktBars(
        mktBar('2026-12-10 13:15:00', 100.5, 99.5),
        mktBar('2026-12-10 13:16:00', 101.5, 100.5),
        mktBar('2026-12-10 13:17:00', 102.5, 101.5),
        mktBar('2026-12-10 13:18:00', 103.5, 102.5),
    );
    $r = TradePackageImporter::alignShiftFromBars($samples, $market);
    expect_eq($r, 2 * 3600, 'corrected by exactly +2h');
});

test('package clock: aligned file returns 0', function () {
    $samples = [
        pkgSample('2026-12-10 13:16:00', 100.5, 99.5),
        pkgSample('2026-12-10 13:17:00', 101.5, 100.5),
        pkgSample('2026-12-10 13:18:00', 102.5, 101.5),
    ];
    $market = mktBars(
        mktBar('2026-12-10 13:15:00', 100.5, 99.5),
        mktBar('2026-12-10 13:16:00', 101.5, 100.5),
        mktBar('2026-12-10 13:17:00', 102.5, 101.5),
    );
    $r = TradePackageImporter::alignShiftFromBars($samples, $market);
    expect_eq($r, 0, 'already aligned');
});

test('package clock: no market data => null', function () {
    $samples = [
        pkgSample('2026-12-10 13:16:00', 100.5, 99.5),
        pkgSample('2026-12-10 13:17:00', 101.5, 100.5),
        pkgSample('2026-12-10 13:18:00', 102.5, 101.5),
    ];
    expect_null(TradePackageImporter::alignShiftFromBars($samples, []), 'no bars');
});

test('package clock: scattered matches without majority => null', function () {
    $samples = [
        pkgSample('2026-12-10 13:16:00', 100.5, 99.5),
        pkgSample('2026-12-10 13:17:00', 101.5, 100.5),
        pkgSample('2026-12-10 13:18:00', 102.5, 101.5),
    ];
    // Each sample's OHLC occurs once, at three DIFFERENT shifts: no majority.
    $market = mktBars(
        mktBar('2026-12-10 12:15:00', 100.5, 99.5),
        mktBar('2026-12-10 14:16:00', 101.5, 100.5),
        mktBar('2026-12-10 13:17:00', 102.5, 101.5),
    );
    expect_null(TradePackageImporter::alignShiftFromBars($samples, $market), 'no confident fingerprint');
});

test('package fingerprints: flat bars are excluded, real ranges kept, capped at 8', function () {
    $rows = [];
    foreach ([1.0, 2.0, 3.0, 4.0, 4.5, 5.0, 6.0, 7.0, 8.0, 9.0, 10.0, 11.0] as $i => $span) {
        $rows[] = ['row' => [
            'high' => (string)(100 + $span),
            'low' => (string)(100 + $span - 1.0),
            'bartimeutc' => sprintf('2026-12-10 13:%02d:00', $i + 10),
        ], 'line' => $i + 2];
    }
    // Flat bar: h == l, range 0 => filtered.
    $rows[] = ['row' => ['high' => '200', 'low' => '200', 'bartimeutc' => '2026-12-10 13:30:00'], 'line' => 99];
    $samples = TradePackageImporter::fingerprintSamples($rows);
    expect_true(count($samples) <= 8, 'capped at 8 samples');
    expect_true(count($samples) >= 3, 'enough candidates survive');
    foreach ($samples as $s) {
        expect_true($s['h'] - $s['l'] >= 1.0, 'every sample has a real range');
    }
});
