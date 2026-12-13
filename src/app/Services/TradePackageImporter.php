<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\MarketBar;

/**
 * Imports NinjaTrader "trade package" CSV exports (one file = one or more
 * TradeIds). Expected header (comma-delimited):
 *
 *   TradeId,Instrument,Account,BarTimeLocal,BarTimeUtc,Open,High,Low,Close,
 *   Volume,Phase,NetPosition,AvgEntryPrice,OpenPnL,EventType,EventPrice,
 *   EventQty,EventTimeExact,OrderName,TradePnL,TradeCommission
 *
 * Timezone rules (verified against real exports):
 * - BarTimeUtc is authoritative for bars.
 * - EventTimeExact is in the exporting MACHINE's local time. Its offset to UTC
 *   is derived per row from (BarTimeUtc - BarTimeLocal) and applied, so event
 *   markers land on the correct bars regardless of the machine's timezone.
 * - Everything is stored in UTC; the UI renders in America/New_York.
 *
 * A package is identified by (account, TradeId). Re-importing the same export
 * is idempotent: existing bars/events are skipped (INSERT IGNORE), so a longer
 * re-export simply extends the package.
 *
 * Commission: when the export's TradeCommission is 0 (as most NT scripts
 * write), it is auto-computed from the account's fee structure:
 * (NT base commission per side + account extra_fee_per_side) × total
 * contract-fills across all events. This scales correctly with quantity.
 */
class TradePackageImporter
{
    private const EVENT_TYPES = ['ENTRY', 'ADD', 'PARTIAL_EXIT', 'EXIT'];

    private \PDO $db;
    private int $userId;

    /** @var array<string, array<string, mixed>> root symbol => spec */
    /** @var array<string, int> root symbol => instrument id */
    private array $instrumentsByRoot = [];

    public function __construct(\PDO $db, int $userId)
    {
        $this->db = $db;
        $this->userId = $userId;
        foreach ($db->query('SELECT id, symbol FROM instruments WHERE is_active = 1')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $this->instrumentsByRoot[strtoupper((string)$row['symbol'])] = (int)$row['id'];
        }
    }

    /**
     * @return array<string, mixed> summary compatible with the import queue UI
     */
    public function import(string $path, string $originalName): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || count($lines) < 2) {
            throw new \RuntimeException('The file is empty or contains no data rows.');
        }
        $lines[0] = str_replace("\xEF\xBB\xBF", '', (string)$lines[0]);

        $header = [];
        foreach (str_getcsv((string)$lines[0], ',') as $name) {
            $header[] = strtolower(trim((string)$name));
        }
        $col = array_flip($header);
        foreach (['tradeid', 'instrument', 'account', 'bartimelocal', 'bartimeutc', 'open', 'high', 'low', 'close', 'volume', 'netposition'] as $required) {
            if (!isset($col[$required])) {
                throw new \RuntimeException('Missing required column "' . $required . '" — this importer expects a NinjaTrader trade package export with BarTimeUtc.');
            }
        }

        $summary = [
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
        ];

        // Group rows by TradeId so a single file can carry multiple packages.
        $groups = [];
        $groupOrder = [];
        foreach (array_slice($lines, 1) as $i => $line) {
            $lineNo = $i + 2;
            $cells = str_getcsv((string)$line, ',');
            if (count($cells) < count($header)) {
                $cells = array_pad($cells, count($header), '');
            }
            $row = [];
            foreach ($header as $idx => $name) {
                $row[$name] = trim((string)($cells[$idx] ?? ''));
            }
            if (trim(implode('', array_slice($row, 0, 10))) === '') {
                continue;
            }
            $summary['rows_read']++;

            $tid = $row['tradeid'];
            if ($tid === '') {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: missing TradeId — row skipped.";
                continue;
            }
            if (!isset($groups[$tid])) {
                $groups[$tid] = [];
                $groupOrder[] = $tid;
            }
            $groups[$tid][] = ['row' => $row, 'line' => $lineNo];
        }

        if (!$groups) {
            return $summary;
        }

        $this->db->beginTransaction();
        try {
            $findImport = $this->db->prepare(
                'INSERT INTO imports (user_id, provider, source_file, format_key) VALUES (?, ?, ?, ?)'
            );
            $findImport->execute([$this->userId, 'NinjaTrader', mb_substr($originalName, 0, 255), 'ninjatrader_trade_package']);
            $importId = (int)$this->db->lastInsertId();

            $createdOrUpdatedAccounts = [];

            foreach ($groupOrder as $tid) {
                $result = $this->importPackage($groups[$tid], $importId, $summary);
                if ($result !== null) {
                    $createdOrUpdatedAccounts[$result] = true;
                }
            }

            $this->db->prepare(
                'UPDATE imports SET rows_read = ?, rows_imported = ?, rows_duplicate = ?, rows_skipped = ?,
                    trades_created = ?, trades_updated = ? WHERE id = ?'
            )->execute([
                $summary['rows_read'], $summary['rows_imported'], $summary['rows_duplicate'],
                $summary['rows_skipped'], $summary['trades_created'], $summary['trades_updated'], $importId,
            ]);

            foreach (array_keys($createdOrUpdatedAccounts) as $accountName) {
                $summary['accounts'][] = ['name' => $accountName, 'rows' => count($groups)];
            }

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
     * Import one TradeId group. Returns the account name on success, null when skipped.
     *
     * @param array<int, array{row: array<string, string>, line: int}> $rows
     * @param array<string, mixed> $summary
     */
    private function importPackage(array $rows, int $importId, array &$summary): ?string
    {
        $first = $rows[0]['row'];

        $root = strtoupper((string)(preg_split('/\s+/', trim($first['instrument']))[0] ?? ''));
        if ($root === '' || !isset($this->instrumentsByRoot[$root])) {
            $summary['rows_skipped'] += count($rows);
            $summary['errors'][] = 'TradeId ' . $first['tradeid'] . ': unknown instrument "' . $first['instrument'] . '" — skipped.';
            return null;
        }
        $instrumentId = $this->instrumentsByRoot[$root];

        $account = $this->findOrCreateAccount($first['account']);
        $tradeIdLabel = mb_substr($first['tradeid'], 0, 64);

        // Clock self-alignment: some exporter scripts write BarTimeUtc with a
        // wrong machine offset (chart clock in ET, script assuming the OS
        // offset — every stored time ends up hours early). Match this
        // package's bars against the shared market layer and correct the
        // offset. Null = no market data around the package; trust the file.
        $alignShift = $this->deriveAlignShift($instrumentId, $rows);
        if ($alignShift !== null && $alignShift !== 0) {
            $summary['errors'][] = 'TradeId ' . $tradeIdLabel . ': clock corrected by '
                . round($alignShift / 3600, 1) . 'h — export times were off, aligned against market data.';
        }

        // Package totals from the last row of the group.
        $last = $rows[count($rows) - 1]['row'];
        $netPnl = self::num($last['tradepnl'] ?? '') ?? 0.0;
        $commission = self::num($last['tradecommission'] ?? '') ?? 0.0;
        // Find or create the package.
        $find = $this->db->prepare('SELECT id FROM trade_packages WHERE account_id = ? AND trade_id_label = ?');
        $find->execute([$account['id'], $tradeIdLabel]);
        $existing = $find->fetch();
        $isNew = !$existing;
        if ($isNew) {
            $this->db->prepare(
                'INSERT INTO trade_packages
                    (user_id, account_id, instrument_id, import_id, raw_symbol, trade_id_label, net_pnl, commission)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $this->userId, $account['id'], $instrumentId, $importId,
                mb_substr(trim($first['instrument']), 0, 40), $tradeIdLabel,
                round($netPnl, 2), round($commission, 2),
            ]);
            $packageId = (int)$this->db->lastInsertId();
            $summary['trades_created']++;
            $summary['net_pnl'] = round((float)$summary['net_pnl'] + round($netPnl, 2), 2);
        } else {
            $packageId = (int)$existing['id'];
            $this->db->prepare('UPDATE trade_packages SET net_pnl = ?, commission = ?, import_id = ? WHERE id = ?')
                ->execute([round($netPnl, 2), round($commission, 2), $importId, $packageId]);
            $summary['trades_updated']++;
        }

        // Bars + events.
        $insertBar = $this->db->prepare(
            'INSERT IGNORE INTO package_bars
                (package_id, bar_ts_utc, open, high, low, close, volume, phase)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insertEvent = $this->db->prepare(
            'INSERT IGNORE INTO package_events
                (package_id, seq, event_type, side, price, qty, event_utc, order_name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $barSeen = [];
        $runningPos = 0;      // net position before the current row's event
        $seq = 0;
        $totalFillQty = 0;    // total contracts across all fills (for auto-commission)
        $marketRows = [];      // bars also fed into the shared market layer
        $marketMin = null;
        $marketMax = null;

        foreach ($rows as $entry) {
            $row = $entry['row'];

            $barUtc = self::parsePlainTime($row['bartimeutc']);
            $localTs = self::parsePlainTime($row['bartimelocal']);
            if ($barUtc === null || $localTs === null) {
                $summary['rows_skipped']++;
                $summary['errors'][] = 'TradeId ' . $tradeIdLabel . ', line ' . $entry['line'] . ': unparseable bar time — row skipped.';
                continue;
            }
            // Machine-local offset derived per row (event times share this clock).
            $offsetSec = strtotime($row['bartimeutc']) - strtotime($row['bartimelocal']);
            if ($alignShift !== null && $alignShift !== 0) {
                $barUtc = gmdate('Y-m-d H:i:s', strtotime($barUtc) + $alignShift);
                $offsetSec += $alignShift;
            }

            $o = self::num($row['open']);
            $h = self::num($row['high']);
            $l = self::num($row['low']);
            $c = self::num($row['close']);
            $v = (int)(self::num($row['volume']) ?? 0);
            if ($o === null || $h === null || $l === null || $c === null) {
                $summary['rows_skipped']++;
                continue;
            }

            $posBefore = $runningPos;
            $rowPos = (int)($row['netposition'] !== '' ? $row['netposition'] : 0);

            // Feed the shared market layer (package bars are end-stamped,
            // market bars start-stamped — shift by one minute). Even
            // already-seen package bars are fine here: upserts are free.
            $marketRows[] = [
                'time' => gmdate('Y-m-d H:i:s', strtotime($barUtc) - 60),
                'open' => $o, 'high' => $h, 'low' => $l, 'close' => $c,
                'volume' => max(0, $v),
            ];
            if ($marketMin === null || strcmp($barUtc, $marketMin) < 0) {
                $marketMin = $barUtc;
            }
            if ($marketMax === null || strcmp($barUtc, $marketMax) > 0) {
                $marketMax = $barUtc;
            }

            if (!isset($barSeen[$row['bartimeutc']])) {
                $insertBar->execute([
                    $packageId, $barUtc, $o, $h, $l, $c, max(0, $v),
                    mb_substr(trim($row['phase'] ?? 'PRE'), 0, 10),
                ]);
                if ($insertBar->rowCount() === 1) {
                    $summary['rows_imported']++;
                } else {
                    $summary['rows_duplicate']++;
                }
                $barSeen[$row['bartimeutc']] = true;
            }

            $eventType = strtoupper(trim($row['eventtype'] ?? ''));
            if ($eventType !== '' && in_array($eventType, self::EVENT_TYPES, true)) {
                $seq++;
                $price = self::num($row['eventprice']);
                $qty = (int)(self::num($row['eventqty']) ?? 0);
                $eventUtc = $this->parseEventTime($row['eventtimeexact'] ?? '', $offsetSec);

                // Direction: entries/adds take the sign of the row's resulting
                // position; exits close what was held before the row.
                if ($eventType === 'ENTRY' || $eventType === 'ADD') {
                    $side = $rowPos > 0 ? 'long' : 'short';
                } else {
                    $side = $posBefore > 0 ? 'long' : 'short';
                }

                if ($price !== null && $qty > 0 && $eventUtc !== null) {
                    $totalFillQty += $qty;
                    $insertEvent->execute([
                        $packageId, $seq, $eventType, $side, $price, $qty,
                        $eventUtc,
                        ($row['ordername'] ?? '') !== '' ? mb_substr($row['ordername'], 0, 64) : null,
                    ]);
                    if ($insertEvent->rowCount() === 1) {
                        $summary['rows_imported']++;
                    } else {
                        $summary['rows_duplicate']++;
                    }
                } else {
                    $summary['rows_skipped']++;
                    $summary['errors'][] = 'TradeId ' . $tradeIdLabel . ', line ' . $entry['line'] . ': incomplete event — skipped.';
                }
            }

            $runningPos = $rowPos;
        }

        // Enrich the shared market layer with this package's bars — only when
        // the clock was verified against market data (or the market layer is
        // empty for this window): never let an unverified, possibly shifted
        // export pollute the shared bars.
        if ($marketRows && $alignShift !== null) {
            MarketBar::upsertBatch($instrumentId, 1, $marketRows);
            MarketBar::rebuildAggregates($instrumentId, (string)$marketMin, (string)$marketMax);
        }

        // Auto-compute commission when the export writes 0 (most NT scripts do).
        // Scales with contracts: $0.94 per side per contract × total fills.
        if ($commission == 0.0 && $totalFillQty > 0) {
            $feePerSide = (float)config('fees.nt_commission_per_side', 0.39) + $account['extra_fee_per_side'];
            $commission = round($feePerSide * $totalFillQty, 2);
        }

        // Refresh package aggregates.
        $this->db->prepare(
            'UPDATE trade_packages SET
                net_pnl = ?,
                commission = ?,
                bars_count = (SELECT COUNT(*) FROM package_bars WHERE package_id = ?),
                events_count = (SELECT COUNT(*) FROM package_events WHERE package_id = ?),
                first_event_utc = (SELECT MIN(event_utc) FROM package_events WHERE package_id = ?),
                last_event_utc = (SELECT MAX(event_utc) FROM package_events WHERE package_id = ?)
             WHERE id = ?'
        )->execute([$netPnl, $commission, $packageId, $packageId, $packageId, $packageId, $packageId]);

        return (string)$account['name'];
    }

    /**
     * Clock self-alignment: some exporter scripts write BarTimeUtc with a
     * wrong machine offset (chart clock in ET, script assuming the OS
     * offset — every stored time ends up hours early). Match this package's
     * bars against the shared market layer and correct the offset.
     * Null = no market data around the package; trust the file.
     *
     * @param array<int, array{row: array<string, string>, line: int}> $rows
     */
    private function deriveAlignShift(int $instrumentId, array $rows): ?int
    {
        $samples = self::fingerprintSamples($rows);
        if (count($samples) < 3) {
            return null;
        }

        $times = array_map(static fn ($s): int => (int)strtotime($s['u']), $samples);

        $stmt = db()->prepare(
            'SELECT UNIX_TIMESTAMP(bar_time_utc) AS t, high, low FROM market_bars
             WHERE instrument_id = ? AND tf = 1
               AND bar_time_utc >= ? AND bar_time_utc <= ?'
        );
        $stmt->execute([
            $instrumentId,
            gmdate('Y-m-d H:i:s', min($times) - \App\Constants::PACKAGE_ALIGN_WINDOW_HOURS * 3600),
            gmdate('Y-m-d H:i:s', max($times) + \App\Constants::PACKAGE_ALIGN_WINDOW_HOURS * 3600 + 60),
        ]);
        $market = [];
        foreach ($stmt->fetchAll() as $m) {
            $market[(int)$m['t']] = [(float)$m['high'], (float)$m['low']];
        }

        return self::alignShiftFromBars($samples, $market);
    }

    /**
     * Pure: pick fingerprint samples from package rows — valid OHLC, a real
     * range (flat bars fingerprint nothing), at most 8 evenly spread.
     *
     * @param array<int, array{row: array<string, string>, line: int}> $rows
     * @return array<int, array{u: string, h: float, l: float}>
     */
    public static function fingerprintSamples(array $rows): array
    {
        $candidates = [];
        foreach ($rows as $entry) {
            $r = $entry['row'];
            $h = self::num($r['high'] ?? '');
            $l = self::num($r['low'] ?? '');
            $u = self::parsePlainTime($r['bartimeutc'] ?? '');
            if ($h === null || $l === null || $u === null || ($h - $l) < 1.0) {
                continue;
            }
            $candidates[] = ['u' => $u, 'h' => $h, 'l' => $l];
        }

        $step = max(1, (int)ceil(count($candidates) / 8));
        $samples = [];
        for ($i = 0; $i < count($candidates); $i += $step) {
            $samples[] = $candidates[$i];
        }
        return $samples;
    }

    /**
     * Pure: vote fingerprint samples against market bars in a +/-4h window.
     * Market bars are start-stamped, package bars end-stamped — a perfectly
     * clocked file votes at -60s, hence the +60 normalization. Returns the
     * correction in seconds, 0 when aligned, null when not confident.
     *
     * @param array<int, array{u: string, h: float, l: float}> $samples
     * @param array<int, array{0: float, 1: float}> $market bar unix start => [high, low]
     */
    public static function alignShiftFromBars(array $samples, array $market): ?int
    {
        if (count($samples) < 3 || !$market) {
            return null;
        }

        $votes = [];
        foreach ($samples as $s) {
            $su = (int)strtotime($s['u']);
            foreach ($market as $t => [$mh, $ml]) {
                if (abs($s['h'] - $mh) <= \App\Constants::PACKAGE_HL_TOLERANCE && abs($s['l'] - $ml) <= \App\Constants::PACKAGE_HL_TOLERANCE) {
                    $shift = (int)round(($t - $su) / 60) * 60;
                    $votes[$shift] = ($votes[$shift] ?? 0) + 1;
                }
            }
        }
        if (!$votes) {
            return null;
        }
        arsort($votes);
        $bestShift = (int)array_key_first($votes);
        $bestVotes = (int)reset($votes);
        if ($bestVotes < 3 || $bestVotes < (int)ceil(count($samples) * 0.6)) {
            return null; // no confident fingerprint
        }

        $correction = $bestShift + 60; // undo the stamping difference
        return abs($correction) <= 60 ? 0 : $correction;
    }

    /** @return array{id: int, name: string, extra_fee_per_side: float} */
    private function findOrCreateAccount(string $name): array
    {
        $name = trim($name);
        $find = $this->db->prepare('SELECT id, extra_fee_per_side FROM accounts WHERE user_id = ? AND broker_account_number = ?');
        $find->execute([$this->userId, $name]);
        $row = $find->fetch();
        if ($row) {
            return [
                'id' => (int)$row['id'],
                'name' => $name,
                'extra_fee_per_side' => $row['extra_fee_per_side'] !== null ? (float)$row['extra_fee_per_side'] : 0.0,
            ];
        }
        $insert = $this->db->prepare('INSERT INTO accounts (user_id, name, provider, broker_account_number) VALUES (?, ?, ?, ?)');
        $insert->execute([$this->userId, 'NinjaTrader ' . $name, 'NinjaTrader', $name]);
        return ['id' => (int)$this->db->lastInsertId(), 'name' => 'NinjaTrader ' . $name, 'extra_fee_per_side' => 0.0];
    }

    public static function parsePlainTime(string $raw): ?string
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', trim($raw));
        $err = \DateTimeImmutable::getLastErrors();
        if ($dt === false || ($err && ($err['warning_count'] > 0 || $err['error_count'] > 0))) {
            return null;
        }
        return $dt->format('Y-m-d H:i:s');
    }

    /**
     * EventTimeExact is in the exporting machine's local time; shift by the
     * per-row derived offset to get UTC (kept to millisecond precision).
     */
    private function parseEventTime(string $raw, int $offsetSec): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s.v', $raw);
        $err = \DateTimeImmutable::getLastErrors();
        if ($dt === false || ($err && ($err['warning_count'] > 0 || $err['error_count'] > 0))) {
            return null;
        }
        return $dt->modify(($offsetSec >= 0 ? '+' : '') . $offsetSec . ' seconds')->format('Y-m-d H:i:s.v');
    }

    public static function num(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            return null;
        }
        return (float)$raw;
    }
}
