<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\MarketBar;

/**
 * Imports full-session / multi-day 1-minute bar exports (comma-delimited).
 *
 * Expected header (start-stamped bars — a row at 09:30:00 covers
 * 09:30:00-09:30:59; BarTimeUtc is authoritative):
 *
 *   Instrument,BarTimeLocal,BarTimeUtc,Open,High,Low,Close,Volume
 *   MNQ DEC26,2026-12-10 09:30:00,2026-12-10 14:30:00,26650.25,26675.5,26640,26660.75,13291
 *
 * Any number of instruments and days per file. Rows are upserted by
 * (instrument, timestamp) — re-importing is always safe — and the higher
 * timeframes (5/15/60/240/1440 min) are rebuilt from the stored 1-minute
 * layer afterwards, so the entire imported history is instantly chartable
 * at any zoom level.
 */
class SessionBarsImporter
{
    private \PDO $db;
    private int $userId;

    /** @var array<string, array<string, mixed>> root symbol => spec */
    private array $instrumentsByRoot = [];

    /** @var array<int, array{min: ?string, max: ?string, bars: int, symbol: string}> */
    private array $spanByInstrument = [];

    public function __construct(\PDO $db, int $userId)
    {
        $this->db = $db;
        $this->userId = $userId;
        foreach ($db->query('SELECT id, symbol FROM instruments WHERE is_active = 1')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $this->instrumentsByRoot[strtoupper((string)$row['symbol'])] = ['id' => (int)$row['id'], 'symbol' => (string)$row['symbol']];
        }
    }

    /**
     * @return array<string, mixed> summary compatible with the import queue UI
     */
    public function import(string $path, string $originalName): array
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('The file could not be opened.');
        }

        $firstLine = (string)(stream_get_line($handle, 8192, "\n") ?: '');
        if (trim($firstLine) === '') {
            fclose($handle);
            throw new \RuntimeException('The file is empty.');
        }

        // NinjaTrader-native bar export: headerless, semicolon-delimited,
        // "YYYYMMDD HHMMSS;Open;High;Low;Close;Volume", timestamps UTC and
        // END-stamped (row 151600 covers 15:15:00-15:15:59). Instrument comes
        // from the file name ("MNQ 12-26.Last.txt" -> MNQ).
        if (preg_match('/^\d{8} \d{6};/', trim($firstLine))) {
            rewind($handle);
            return $this->importNative($handle, $originalName, trim($firstLine));
        }

        // CSV format with header (the documented script spec).
        rewind($handle);
        return $this->importCsv($handle, $firstLine, $originalName);
    }

    /**
     * @return array<string, mixed>
     */
    private function importNative($handle, string $originalName, string $firstRow): array
    {
        $base = basename($originalName);
        if (!preg_match('/^([A-Z0-9]+)[ _-]/', strtoupper($base), $m)) {
            fclose($handle);
            throw new \RuntimeException('Could not derive the instrument from the file name "' . $base . '" — expected e.g. "MNQ 12-26.Last.txt".');
        }
        $root = $this->resolveInstrumentRoot($m[1]);
        if ($root === null) {
            fclose($handle);
            throw new \RuntimeException('Unknown instrument "' . $m[1] . '" derived from the file name "' . $base . '".');
        }
        $instrumentId = $this->instrumentsByRoot[$root]['id'];
        $instrumentName = $this->instrumentsByRoot[$root]['symbol'];

        $summary = $this->blankSummary();

        $this->db->beginTransaction();
        try {
            $this->beginImport($originalName);
            $importId = (int)$this->db->lastInsertId();

            /** @var array<int, array{time: string, open: float, high: float, low: float, close: float, volume: int}> $batch */
            $batch = [];
            $batchSize = 0;
            $spanMin = null;
            $spanMax = null;
            $line = $firstRow;
            $lineNo = 1;
            do {
                $lineNo++;
                $line = trim($line);
                if ($line !== '' && preg_match('/^(\d{8} \d{6});([^;]*);([^;]*);([^;]*);([^;]*);([^;]*)$/', $line, $fm)) {
                    $dt = \DateTimeImmutable::createFromFormat('Ymd His', $fm[1], new \DateTimeZone('UTC'));
                    $o = $this->num($fm[2]);
                    $h = $this->num($fm[3]);
                    $l = $this->num($fm[4]);
                    $c = $this->num($fm[5]);
                    if ($dt === false || $o === null || $h === null || $l === null || $c === null) {
                        $summary['rows_skipped']++;
                    } else {
                        // end-stamped -> start-stamped
                        $time = $dt->modify('-60 seconds')->format('Y-m-d H:i:s');
                        $volRaw = trim($fm[6]);
                        $batch[] = [
                            'time' => $time,
                            'open' => $o, 'high' => $h, 'low' => $l, 'close' => $c,
                            'volume' => $volRaw !== '' ? (int)$volRaw : 0,
                        ];
                        if ($batchSize >= 2000) {
                            MarketBar::upsertBatch($instrumentId, 1, $batch);
                            $summary['rows_imported'] += count($batch);
                            $batch = [];
                            $batchSize = 0;
                        } else {
                            $batchSize = count($batch);
                        }
                        $spanMin = $spanMin === null || strcmp($time, $spanMin) < 0 ? $time : $spanMin;
                        $spanMax = $spanMax === null || strcmp($time, $spanMax) > 0 ? $time : $spanMax;
                        $summary['rows_read']++;
                    }
                } elseif ($line !== '') {
                    $summary['rows_skipped']++;
                    if (count($summary['errors']) < 10) {
                        $summary['errors'][] = "Line $lineNo: unparseable row — skipped.";
                    }
                }
            } while (($line = (string)(fgets($handle) ?: '')) !== '');
            fclose($handle);

            if ($batch) {
                /** @var array<int, array{time: string, open: float, high: float, low: float, close: float, volume: int}> $batchOut */
                $batchOut = array_values($batch);
                MarketBar::upsertBatch($instrumentId, 1, $batchOut);
                $summary['rows_imported'] += count($batchOut);
            }

            if ($spanMin !== null) {
                MarketBar::rebuildAggregates($instrumentId, $spanMin, $spanMax);
                $summary['instruments'][] = ['name' => $instrumentName, 'bars' => $summary['rows_imported'], 'from' => $spanMin, 'to' => $spanMax];
            }

            $this->finishImport($summary, $importId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function importCsv($handle, string $headerLine, string $originalName): array
    {
        $headerLine = str_replace("\xEF\xBB\xBF", '', $headerLine);
        $header = [];
        foreach (str_getcsv($headerLine, ',') as $name) {
            $header[] = strtolower(trim((string)$name));
        }
        $col = array_flip($header);

        foreach (['instrument', 'bartimeutc', 'open', 'high', 'low', 'close'] as $required) {
            if (!isset($col[$required])) {
                fclose($handle);
                throw new \RuntimeException('Missing required column "' . $required . '" — this importer expects a 1-minute bar export (Instrument, BarTimeUtc, Open, High, Low, Close[, Volume]).');
            }
        }

        $summary = $this->blankSummary();

        $this->db->beginTransaction();
        try {
            $findImport = $this->db->prepare(
                'INSERT INTO imports (user_id, provider, source_file, format_key) VALUES (?, ?, ?, ?)'
            );
            $findImport->execute([$this->userId, 'NinjaTrader', mb_substr($originalName, 0, 255), 'market_bars']);
            $importId = (int)$this->db->lastInsertId();

            /** @var array<int, array<int, array{time: string, open: float, high: float, low: float, close: float, volume: int}>> $batch */
            $batch = [];       // instrument_id => rows buffered for upsert
            $batchSize = 0;
            $lineNo = 1;

            // The handle was rewound by import() after format detection —
            // consume the header line so it is never parsed as data.
            fgets($handle);

            while (($line = fgets($handle)) !== false) {
                $lineNo++;
                $line = trim((string)$line);
                if ($line === '') {
                    continue;
                }
                $summary['rows_read']++;

                $cells = str_getcsv($line, ',');
                if (count($cells) < count($header)) {
                    $cells = array_pad($cells, count($header), '');
                }
                $row = [];
                foreach ($header as $idx => $name) {
                    $row[$name] = trim((string)($cells[$idx] ?? ''));
                }

                $rawSymbol = $row['instrument'];
                $root = $this->resolveInstrumentRoot($rawSymbol);
                if ($root === null) {
                    $summary['rows_skipped']++;
                    if (count($summary['errors']) < 10) {
                        $summary['errors'][] = "Line $lineNo: unknown instrument \"$rawSymbol\" — row skipped.";
                    }
                    continue;
                }
                $instrumentId = $this->instrumentsByRoot[$root]['id'];

                $time = $this->parseUtcTime($row['bartimeutc']);
                if ($time === null) {
                    $summary['rows_skipped']++;
                    if (count($summary['errors']) < 10) {
                        $summary['errors'][] = "Line $lineNo: unparseable BarTimeUtc \"{$row['bartimeutc']}\" — row skipped.";
                    }
                    continue;
                }

                $open = $this->num($row['open']);
                $high = $this->num($row['high']);
                $low = $this->num($row['low']);
                $close = $this->num($row['close']);
                if ($open === null || $high === null || $low === null || $close === null) {
                    $summary['rows_skipped']++;
                    if (count($summary['errors']) < 10) {
                        $summary['errors'][] = "Line $lineNo: invalid OHLC values — row skipped.";
                    }
                    continue;
                }
                $volumeRaw = $row['volume'] ?? '';
                $volume = $volumeRaw !== '' ? (int)$this->num($volumeRaw) : 0;

                $batch[$instrumentId][] = [
                    'time' => $time,
                    'open' => $open,
                    'high' => $high,
                    'low' => $low,
                    'close' => $close,
                    'volume' => $volume,
                ];
                $batchSize++;

                // Track per-instrument span for the aggregate rebuild.
                $span = $this->spanByInstrument[$instrumentId] ?? ['min' => null, 'max' => null, 'bars' => 0, 'symbol' => $this->instrumentsByRoot[$root]['symbol']];
                $span['min'] = $span['min'] === null || strcmp($time, $span['min']) < 0 ? $time : $span['min'];
                $span['max'] = $span['max'] === null || strcmp($time, $span['max']) > 0 ? $time : $span['max'];
                $span['bars']++;
                $this->spanByInstrument[$instrumentId] = $span;

                if ($batchSize >= 2000) {
                    $this->flushBatch($batch, $summary);
                    $batch = [];
                    $batchSize = 0;
                }
            }
            fclose($handle);

            if ($batch) {
                $this->flushBatch($batch, $summary);
            }

            // Rebuild higher timeframes from the stored 1-minute layer.
            foreach ($this->spanByInstrument as $instrumentId => $span) {
                MarketBar::rebuildAggregates($instrumentId, (string)$span['min'], (string)$span['max']);
                $summary['instruments'][] = [
                    'name' => $span['symbol'],
                    'bars' => $span['bars'],
                    'from' => $span['min'],
                    'to' => $span['max'],
                ];
            }

            $this->db->prepare(
                'UPDATE imports SET rows_read = ?, rows_imported = ?, rows_skipped = ? WHERE id = ?'
            )->execute([$summary['rows_read'], $summary['rows_imported'], $summary['rows_skipped'], $importId]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $summary;
    }

    /** @return array<string, mixed> */
    private function blankSummary(): array
    {
        return [
            'rows_read' => 0,
            'rows_imported' => 0,
            'rows_duplicate' => 0,
            'rows_skipped' => 0,
            'trades_created' => 0,
            'trades_updated' => 0,
            'open_trades' => 0,
            'net_pnl' => 0.0,
            'accounts' => [],
            'errors' => [],
            'instruments' => [],
        ];
    }

    private function beginImport(string $originalName): void
    {
        $this->db->prepare(
            'INSERT INTO imports (user_id, provider, source_file, format_key) VALUES (?, ?, ?, ?)'
        )->execute([$this->userId, 'NinjaTrader', mb_substr($originalName, 0, 255), 'market_bars']);
    }

    /** @param array<string, mixed> $summary */
    private function finishImport(array $summary, int $importId): void
    {
        $this->db->prepare(
            'UPDATE imports SET rows_read = ?, rows_imported = ?, rows_skipped = ? WHERE id = ?'
        )->execute([$summary['rows_read'], $summary['rows_imported'], $summary['rows_skipped'], $importId]);
    }

    /** @param array<int, array<int, array<string, mixed>>> $batch instrument_id => buffered rows */
    private function flushBatch(array $batch, array &$summary): void
    {
        foreach ($batch as $instrumentId => $rows) {
            MarketBar::upsertBatch($instrumentId, 1, $rows);
            $summary['rows_imported'] += count($rows);
        }
    }

    /** Resolve "MNQ DEC26" → "MNQ" by progressively shorter prefixes. */
    private function resolveInstrumentRoot(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));
        for ($len = strlen($symbol); $len >= 1; $len--) {
            $prefix = rtrim(substr($symbol, 0, $len));
            if (isset($this->instrumentsByRoot[$prefix])) {
                return $prefix;
            }
        }
        return null;
    }

    /** Parse a UTC datetime, return normalized 'Y-m-d H:i:s' or null. */
    private function parseUtcTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $raw, new \DateTimeZone('UTC'));
        if ($dt === false) {
            return null;
        }
        return $dt->format('Y-m-d H:i:s');
    }

    private function num(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $raw = str_replace([',', ' ', '$'], '', $raw);
        if (!is_numeric($raw)) {
            return null;
        }
        return (float)$raw;
    }
}
