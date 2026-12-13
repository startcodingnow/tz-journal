<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Shared 1-minute bar storage plus pre-built higher timeframes.
 *
 * Market data is public price data — this table deliberately has NO user_id;
 * every member benefits from anyone's bar import. Bars are start-stamped:
 * a row at 09:30:00 covers 09:30:00-09:30:59.
 *
 * Higher timeframes (5/15/60/240/1440 minutes) are rebuilt from the tf=1
 * layer after each import, so any zoom level — one session or the entire
 * imported history — is always a small indexed range query, never a
 * runtime aggregation over hundreds of thousands of rows.
 */
class MarketBar
{
    /** Available timeframes in minutes (tf=1 is the source of truth). */
    public const TIMEFRAMES = \App\Constants::BAR_TIMEFRAMES;

    /** Soft cap on bars per chart payload. */
    private const MAX_BARS = \App\Constants::MAX_CHART_BARS;

    /** Chunk size for aggregate rebuilds (rows fetched per pass). */
    private const REBUILD_CHUNK_SECONDS = \App\Constants::REBUILD_CHUNK_DAYS * 86400;

    /**
     * @param array<int, array{time: string, open: float, high: float, low: float, close: float, volume: int}> $rows
     */
    public static function upsertBatch(int $instrumentId, int $tf, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $values = [];
            $params = [];
            foreach ($chunk as $r) {
                $values[] = '(?, ?, ?, ?, ?, ?, ?, ?)';
                $params[] = $instrumentId;
                $params[] = $tf;
                $params[] = $r['time'];
                $params[] = $r['open'];
                $params[] = $r['high'];
                $params[] = $r['low'];
                $params[] = $r['close'];
                $params[] = $r['volume'];
            }
            db()->prepare(
                'INSERT INTO market_bars (instrument_id, tf, bar_time_utc, open, high, low, close, volume)
                 VALUES ' . implode(',', $values) . '
                 ON DUPLICATE KEY UPDATE
                    open = VALUES(open), high = VALUES(high), low = VALUES(low),
                    close = VALUES(close), volume = VALUES(volume)'
            )->execute($params);
        }
    }

    /**
     * Rebuild all higher timeframes from the tf=1 layer for a UTC range.
     * Reads the DB (not the importing file) so re-imports over partially
     * covered ranges merge correctly. Chunked to bound memory.
     */
    public static function rebuildAggregates(int $instrumentId, string $fromUtc, string $toUtc): void
    {
        $from = strtotime($fromUtc);
        $to = strtotime($toUtc);

        $tfs = array_slice(self::TIMEFRAMES, 1); // everything above 1 minute

        for ($chunkStart = $from; $chunkStart <= $to; $chunkStart += self::REBUILD_CHUNK_SECONDS) {
            $chunkEnd = min($chunkStart + self::REBUILD_CHUNK_SECONDS - 1, $to);
            $fromStr = gmdate('Y-m-d H:i:s', (int)$chunkStart);
            $toStr = gmdate('Y-m-d H:i:s', (int)$chunkEnd);

            $stmt = db()->prepare(
                'SELECT bar_time_utc, open, high, low, close, volume FROM market_bars
                 WHERE instrument_id = ? AND tf = 1 AND bar_time_utc >= ? AND bar_time_utc <= ?
                 ORDER BY bar_time_utc'
            );
            $stmt->execute([$instrumentId, $fromStr, $toStr]);
            $rows = [];
            foreach ($stmt->fetchAll() as $r) {
                $rows[] = [
                    't' => strtotime((string)$r['bar_time_utc']),
                    'o' => (float)$r['open'],
                    'h' => (float)$r['high'],
                    'l' => (float)$r['low'],
                    'c' => (float)$r['close'],
                    'v' => (int)$r['volume'],
                ];
            }
            if (!$rows) {
                continue;
            }

            foreach ($tfs as $tf) {
                $bucketed = self::aggregateRows($rows, $tf);
                if ($bucketed) {
                    self::upsertBatch($instrumentId, $tf, $bucketed);
                }
            }
        }
    }

    /**
     * Pure bucketing: fold 1-minute rows into a higher timeframe. The first
     * member sets the open, the last member the close, highs/lows merge,
     * volumes sum. Direct indexed writes only — a local array copy would
     * never reach the bucket (a real bug this method once had).
     *
     * @param array<int, array{t: int, o: float, h: float, l: float, c: float, v: int}> $rows
     * @param int $tf timeframe in minutes
     * @return array<int, array{time: string, open: float, high: float, low: float, close: float, volume: int}>
     */
    public static function aggregateRows(array $rows, int $tf): array
    {
        $bucketed = [];
        foreach ($rows as $r) {
            $bucket = (int)(floor((int)$r['t'] / ($tf * 60)) * ($tf * 60));
            if (!isset($bucketed[$bucket])) {
                $bucketed[$bucket] = [
                    'time' => gmdate('Y-m-d H:i:s', $bucket),
                    'open' => (float)$r['o'],
                    'high' => (float)$r['h'],
                    'low' => (float)$r['l'],
                    'close' => (float)$r['c'],
                    'volume' => (int)$r['v'],
                ];
            } else {
                $bucketed[$bucket]['high'] = max($bucketed[$bucket]['high'], (float)$r['h']);
                $bucketed[$bucket]['low'] = min($bucketed[$bucket]['low'], (float)$r['l']);
                $bucketed[$bucket]['close'] = (float)$r['c'];
                $bucketed[$bucket]['volume'] += (int)$r['v'];
            }
        }
        return array_values($bucketed);
    }

    /**
     * Smallest timeframe whose bar count for the range stays under the
     * payload cap — minute bars for a day, hourly for months, daily for years.
     */
    public static function resolutionFor(int $instrumentId, string $fromUtc, string $toUtc): int
    {
        $seconds = max(1, (int)strtotime($toUtc) - (int)strtotime($fromUtc));
        foreach (self::TIMEFRAMES as $tf) {
            if ($seconds / ($tf * 60) <= self::MAX_BARS) {
                return $tf;
            }
        }
        return self::TIMEFRAMES[count(self::TIMEFRAMES) - 1];
    }

    /**
     * @return array<int, array{time: string, open: float, high: float, low: float, close: float, volume: int}>
     */
    public static function fetchRange(int $instrumentId, int $tf, string $fromUtc, string $toUtc): array
    {
        $stmt = db()->prepare(
            'SELECT bar_time_utc, open, high, low, close, volume FROM market_bars
             WHERE instrument_id = ? AND tf = ? AND bar_time_utc >= ? AND bar_time_utc <= ?
             ORDER BY bar_time_utc'
        );
        $stmt->execute([$instrumentId, $tf, $fromUtc, $toUtc]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[] = [
                'time' => (string)$r['bar_time_utc'],
                'open' => (float)$r['open'],
                'high' => (float)$r['high'],
                'low' => (float)$r['low'],
                'close' => (float)$r['close'],
                'volume' => (int)$r['volume'],
            ];
        }
        return $out;
    }

    /**
     * Earliest/latest tf=1 bar for an instrument (the "All imported" bounds),
     * or null when nothing is stored.
     *
     * @return array{from: string, to: string}|null
     */
    public static function coverage(int $instrumentId): ?array
    {
        $stmt = db()->prepare(
            'SELECT MIN(bar_time_utc) AS f, MAX(bar_time_utc) AS t FROM market_bars
             WHERE instrument_id = ? AND tf = 1'
        );
        $stmt->execute([$instrumentId]);
        $row = $stmt->fetch();
        if (!$row || $row['f'] === null) {
            return null;
        }
        return ['from' => (string)$row['f'], 'to' => (string)$row['t']];
    }

    /** Is there any tf=1 bar for this instrument inside a UTC window? */
    public static function hasBarsBetween(int $instrumentId, string $fromUtc, string $toUtc): bool
    {
        $stmt = db()->prepare(
            'SELECT 1 FROM market_bars
             WHERE instrument_id = ? AND tf = 1 AND bar_time_utc >= ? AND bar_time_utc <= ?
             LIMIT 1'
        );
        $stmt->execute([$instrumentId, $fromUtc, $toUtc]);
        return (bool)$stmt->fetch();
    }

    /** Total bar count at one timeframe (import summary / cleanup helper). */
    public static function countBars(int $instrumentId, int $tf = 1): int
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM market_bars WHERE instrument_id = ? AND tf = ?');
        $stmt->execute([$instrumentId, $tf]);
        return (int)$stmt->fetchColumn();
    }
}
