<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Imports NinjaTrader execution-grid CSV exports.
 *
 * Expected header (names case-insensitive, delimiter auto-detected):
 *   Instrument;Action;Quantity;Price;Time;ID;E/X;Position;Order ID;Name;Commission;Rate;Account;Connection
 *
 * Pipeline:
 *   parse rows -> dedup (in-file + DB by execution ID, then cross-format
 *   fingerprint vs existing executions + manual trades) ->
 *   auto-create unknown accounts -> position-pair fills into round-turn trades per
 *   (account, instrument) -> compute P&L from instrument specs.
 *
 * All timestamps are converted from the source time zone to UTC on the way in.
 */
class NinjaTraderImporter
{
    /** Time zone of the timestamps in the export (NinjaTrader grids are in platform time). */
    private const INPUT_TZ = 'America/New_York';

    private \PDO $db;
    private int $userId;

    /** @var array<string, array<string, mixed>> root symbol (e.g. MNQ) => spec */
    private array $instrumentsByRoot = [];

    /** @var array<int, array<string, mixed>> instrument id => spec */
    private array $instrumentsById = [];

    public function __construct(\PDO $db, int $userId)
    {
        $this->db = $db;
        $this->userId = $userId;

        $rows = $db->query('SELECT id, symbol, point_value FROM instruments WHERE is_active = 1')
            ->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $row['id'] = (int)$row['id'];
            $row['point_value'] = (float)$row['point_value'];
            $this->instrumentsByRoot[strtoupper((string)$row['symbol'])] = $row;
            $this->instrumentsById[$row['id']] = $row;
        }
    }

    /**
     * Run the import and return a summary for the UI.
     *
     * @return array<string, mixed>
     */
    public function import(string $path, string $originalName): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || count($lines) < 2) {
            throw new \RuntimeException('The file is empty or contains no data rows.');
        }
        $lines[0] = str_replace("\xEF\xBB\xBF", '', (string)$lines[0]); // strip UTF-8 BOM

        $delimiter = $this->detectDelimiter((string)$lines[0]);
        $header = [];
        foreach (str_getcsv((string)$lines[0], $delimiter) as $name) {
            $header[] = strtolower(trim((string)$name));
        }
        $col = array_flip($header);

        foreach (['instrument', 'action', 'quantity', 'price', 'time', 'id', 'account'] as $required) {
            if (!isset($col[$required])) {
                throw new \RuntimeException(
                    'Missing required column "' . $required . '". This importer expects a NinjaTrader '
                    . 'executions export with columns like Instrument, Action, Quantity, Price, Time, ID, Account.'
                );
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

        /** @var array<string, array<int, array<string, mixed>>> $byAccount */
        $byAccount = [];
        /** @var array<string, array{connection: string}> $accountMeta */
        $accountMeta = [];
        $seen = [];

        foreach (array_slice($lines, 1) as $i => $line) {
            $lineNo = $i + 2;
            $summary['rows_read']++;

            $cells = str_getcsv((string)$line, $delimiter);
            $row = [];
            foreach ($header as $idx => $name) {
                $row[$name] = trim((string)($cells[$idx] ?? ''));
            }

            $acctNo = $row['account'];
            $execId = $row['id'];
            if ($acctNo === '' || $execId === '') {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: missing account or execution ID — row skipped.";
                continue;
            }

            $dedupKey = $acctNo . '|' . $execId;
            if (isset($seen[$dedupKey])) {
                $summary['rows_duplicate']++;
                continue;
            }
            $seen[$dedupKey] = true;

            $action = strtolower($row['action']);
            if ($action === 'buy') {
                $dir = 1;
            } elseif ($action === 'sell') {
                $dir = -1;
            } else {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: unknown action \"{$row['action']}\" — row skipped.";
                continue;
            }

            $qty = $this->num($row['quantity']);
            if ($qty === null || $qty < 1) {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: invalid quantity \"{$row['quantity']}\" — row skipped.";
                continue;
            }

            $price = $this->num($row['price']);
            if ($price === null) {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: invalid price \"{$row['price']}\" — row skipped.";
                continue;
            }

            $executedAt = $this->parseTime($row['time']);
            if ($executedAt === null) {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: unparseable time \"{$row['time']}\" — row skipped.";
                continue;
            }

            $rawSymbol = $row['instrument'];
            $root = strtoupper((string)(preg_split('/\s+/', trim($rawSymbol))[0] ?? ''));
            if ($root === '' || !isset($this->instrumentsByRoot[$root])) {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: unknown instrument \"$rawSymbol\" — add it to the instruments table first.";
                continue;
            }

            $commission = $this->num($row['commission'] ?? '') ?? 0.0;

            $byAccount[$acctNo][] = [
                'exec_id' => $execId,
                'dir' => $dir,
                'qty' => (int)$qty,
                'price' => $price,
                'executed_at' => $executedAt,
                'commission' => round($commission, 2),
                'raw_symbol' => $rawSymbol,
                'instrument_id' => $this->instrumentsByRoot[$root]['id'],
                'line' => $lineNo,
            ];

            if (!isset($accountMeta[$acctNo])) {
                $connection = ($row['connection'] ?? '') !== '' ? $row['connection'] : 'NinjaTrader';
                $accountMeta[$acctNo] = ['connection' => $connection];
            }
        }

        if (!$byAccount) {
            return $summary; // nothing new to write
        }

        $pdo = $this->db;
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO imports (user_id, provider, source_file, format_key) VALUES (?, ?, ?, ?)')
                ->execute([$this->userId, 'NinjaTrader', mb_substr($originalName, 0, 255), 'ninjatrader_executions']);
            $importId = (int)$pdo->lastInsertId();

            $accounts = $this->resolveAccounts(array_keys($byAccount), $accountMeta);

            foreach ($byAccount as $acctNo => $execs) {
                $account = $accounts[$acctNo];

                $execIds = array_column($execs, 'exec_id');
                $existing = $this->existingExecIds((int)$account['id'], $execIds);
                $fresh = array_values(array_filter(
                    $execs,
                    static fn (array $e): bool => !isset($existing[$e['exec_id']])
                ));
                $summary['rows_duplicate'] += count($execs) - count($fresh);

                if (!$fresh) {
                    continue;
                }

                // Cross-format dedup: the same fill may already be stored from
                // a web Orders export (a different ID space) or was entered
                // manually before the grid export was imported.
                $fingerprint = FillFingerprint::filterKnown($this->db, (int)$account['id'], $fresh);
                $summary['rows_duplicate'] += $fingerprint['dups'];
                $fresh = $fingerprint['kept'];
                if (!$fresh) {
                    continue;
                }

                // Fallback base commission when the export reports zero/blank
                // commission on a fill (extra_fee_per_side is added later).
                $fallbackCommission = $account['fallback_commission_per_side'];
                if ($fallbackCommission !== null) {
                    foreach ($fresh as &$e) {
                        $e['commission'] = self::resolveFillCommission(
                            (float)$e['commission'],
                            (int)$e['qty'],
                            (float)$fallbackCommission
                        );
                    }
                    unset($e);
                }

                // chronological order for correct position pairing
                usort($fresh, static fn (array $a, array $b): int => strcmp((string)$a['executed_at'], (string)$b['executed_at']));

                $insert = $pdo->prepare(
                    'INSERT INTO executions
                        (user_id, account_id, import_id, instrument_id, raw_symbol, side, quantity, price, executed_at, commission, broker_exec_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($fresh as &$e) {
                    $insert->execute([
                        $this->userId,
                        $account['id'],
                        $importId,
                        $e['instrument_id'],
                        $e['raw_symbol'],
                        $e['dir'] === 1 ? 'buy' : 'sell',
                        $e['qty'],
                        $e['price'],
                        $e['executed_at'],
                        $e['commission'],
                        $e['exec_id'],
                    ]);
                    $e['db_id'] = (int)$pdo->lastInsertId();
                }
                unset($e);

                $summary['rows_imported'] += count($fresh);
                $summary['accounts'][] = ['name' => $account['name'], 'rows' => count($fresh)];

                $this->pairExecutions((int)$account['id'], (string)$account['commission_mode'], (float)($account['extra_fee_per_side']), $fresh, $importId, $summary);
            }

            $pdo->prepare(
                'UPDATE imports SET rows_read = ?, rows_imported = ?, rows_duplicate = ?, rows_skipped = ?,
                    trades_created = ?, trades_updated = ? WHERE id = ?'
            )->execute([
                $summary['rows_read'],
                $summary['rows_imported'],
                $summary['rows_duplicate'],
                $summary['rows_skipped'],
                $summary['trades_created'],
                $summary['trades_updated'],
                $importId,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $summary;
    }

    /* ------------------------------------------------------------------
     * Pairing
     * ------------------------------------------------------------------ */

    /**
     * Pair fresh executions into round-turn trades, continuing any open
     * trade that already exists for the same account + instrument.
     *
     * @param array<int, array<string, mixed>> $execs chronologically sorted
     * @param array<string, mixed> $summary
     */
    private function pairExecutions(int $accountId, string $commissionMode, float $extraFeePerSide, array $execs, int $importId, array &$summary): void
    {
        $byInstrument = [];
        foreach ($execs as $e) {
            $byInstrument[(int)$e['instrument_id']][] = $e;
        }

        foreach ($byInstrument as $instrumentId => $list) {
            $spec = $this->instrumentsById[$instrumentId];

            $state = $this->loadOpenState($accountId, $instrumentId, $commissionMode, $extraFeePerSide, $summary);

            foreach ($list as $e) {
                $closed = $this->applyExecution($state, $e);
                if ($closed !== null) {
                    $this->persistState($closed, $accountId, $commissionMode, $extraFeePerSide, $spec, $importId, false, $summary);
                }
            }

            if ($state !== null) {
                $this->persistState($state, $accountId, $commissionMode, $extraFeePerSide, $spec, $importId, true, $summary);
            }
        }
    }

    /**
     * Fold one execution into the current position state.
     *
     * @param array<string, mixed>|null $state current open trade state (mutated)
     * @param array<string, mixed> $e
     * @return array<string, mixed>|null the finalized (closed) state, if this fill closed the trade
     */
    private function applyExecution(?array &$state, array $e): ?array
    {
        if ($state === null) {
            $state = [
                'trade_id' => null,
                'side' => $e['dir'] === 1 ? 'long' : 'short',
                'pos' => $e['qty'],
                'entries' => [$this->fill($e)],
                'exits' => [],
            ];
            return null;
        }

        $sameDirection = ($state['side'] === 'long' && $e['dir'] === 1)
            || ($state['side'] === 'short' && $e['dir'] === -1);

        if ($sameDirection) {
            // stacking onto the position
            $state['entries'][] = $this->fill($e);
            $state['pos'] += $e['qty'];
            return null;
        }

        // Opposite direction: reduces the position.
        if ($e['qty'] <= $state['pos']) {
            $state['exits'][] = $this->fill($e);
            $state['pos'] -= $e['qty'];
            if ($state['pos'] === 0) {
                $closed = $state;
                $state = null;
                return $closed;
            }
            return null;
        }

        // Reversal: this fill closes the current trade and opens a new one.
        $closingQty = $state['pos'];
        $leftoverQty = $e['qty'] - $closingQty;

        $exitFill = $this->fill($e);
        $exitFill['qty'] = $closingQty;
        $exitFill['commission'] = round($e['commission'] * ($closingQty / $e['qty']), 2);
        $state['exits'][] = $exitFill;
        $closed = $state;

        $entryFill = $this->fill($e);
        $entryFill['qty'] = $leftoverQty;
        $entryFill['commission'] = round($e['commission'] - $exitFill['commission'], 2);

        $state = [
            'trade_id' => null,
            'side' => $closed['side'] === 'long' ? 'short' : 'long',
            'pos' => $leftoverQty,
            'entries' => [$entryFill],
            'exits' => [],
        ];

        return $closed;
    }

    /** @param array<string, mixed> $e */
    private function fill(array $e): array
    {
        return [
            'db_id' => $e['db_id'] ?? null,
            'qty' => $e['qty'],
            'price' => $e['price'],
            'commission' => $e['commission'],
            'at' => $e['executed_at'],
            'raw_symbol' => $e['raw_symbol'],
        ];
    }

    /**
     * Reconstruct the current open-trade state for an account + instrument.
     * Also closes a stale "open" trade that is actually flat (data guard).
     *
     * @param array<string, mixed> $summary
     * @return array<string, mixed>|null
     */
    private function loadOpenState(int $accountId, int $instrumentId, string $commissionMode, float $extraFeePerSide, array &$summary): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM trades WHERE account_id = ? AND instrument_id = ? AND is_open = 1 ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$accountId, $instrumentId]);
        $trade = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$trade) {
            return null;
        }

        $spec = $this->instrumentsById[$instrumentId];

        $stmt = $this->db->prepare(
            'SELECT id, side, quantity, price, commission, executed_at, raw_symbol
             FROM executions WHERE trade_id = ? ORDER BY executed_at, id'
        );
        $stmt->execute([(int)$trade['id']]);

        $state = [
            'trade_id' => (int)$trade['id'],
            'side' => (string)$trade['side'],
            'pos' => 0,
            'entries' => [],
            'exits' => [],
        ];
        $entrySide = $state['side'] === 'long' ? 'buy' : 'sell';

        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $ex) {
            $fill = [
                'db_id' => (int)$ex['id'],
                'qty' => (int)$ex['quantity'],
                'price' => (float)$ex['price'],
                'commission' => (float)$ex['commission'],
                'at' => (string)$ex['executed_at'],
                'raw_symbol' => (string)$ex['raw_symbol'],
            ];
            if ($ex['side'] === $entrySide) {
                $state['entries'][] = $fill;
                $state['pos'] += $fill['qty'];
            } else {
                $state['exits'][] = $fill;
                $state['pos'] -= $fill['qty'];
            }
        }

        if ($state['pos'] <= 0) {
            // Marked open but actually flat: close it before continuing.
            $this->persistState($state, $accountId, $commissionMode, $extraFeePerSide, $spec, 0, false, $summary);
            return null;
        }

        return $state;
    }

    /**
     * Persist a trade state as a new row (insert) or as an update to the existing row.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $spec
     * @param array<string, mixed> $summary
     */
    private function persistState(array $state, int $accountId, string $commissionMode, float $extraFeePerSide, array $spec, int $importId, bool $isOpen, array &$summary): void
    {
        $entryQty = 0;
        $entryNotional = 0.0;
        $entryCommission = 0.0;
        $allCommission = 0.0;
        $entryAt = null;
        $rawSymbol = '';

        foreach ($state['entries'] as $f) {
            $entryQty += $f['qty'];
            $entryNotional += $f['qty'] * $f['price'];
            $entryCommission += $f['commission'];
            $allCommission += $f['commission'];
            if ($entryAt === null || strcmp((string)$f['at'], (string)$entryAt) < 0) {
                $entryAt = $f['at'];
            }
            if ($rawSymbol === '') {
                $rawSymbol = (string)$f['raw_symbol'];
            }
        }

        $exitQty = 0;
        $exitNotional = 0.0;
        $exitAt = null;
        foreach ($state['exits'] as $f) {
            $exitQty += $f['qty'];
            $exitNotional += $f['qty'] * $f['price'];
            $allCommission += $f['commission'];
            if ($exitAt === null || strcmp((string)$f['at'], (string)$exitAt) > 0) {
                $exitAt = $f['at'];
            }
        }

        $entryPrice = $entryQty > 0 ? $entryNotional / $entryQty : 0.0;
        $exitPrice = $exitQty > 0 ? $exitNotional / $exitQty : null;

        $commission = $commissionMode === 'round_turn_once' ? $entryCommission : $allCommission;
        if ($extraFeePerSide > 0.0) {
            // Fees the export does not carry (exchange + NFA + clearing), charged
            // per contract per side: every entry fill and every exit fill is a side.
            $commission += round($extraFeePerSide * ($entryQty + $exitQty), 2);
        }
        $commission = round($commission, 2);
        $points = $exitPrice !== null
            ? ($state['side'] === 'long' ? $exitPrice - $entryPrice : $entryPrice - $exitPrice)
            : 0.0;
        $gross = round($points * (float)$spec['point_value'] * $entryQty, 2);
        $net = round($gross - round($commission, 2), 2);

        $common = [
            $state['side'],
            $entryQty,
            round($entryPrice, 4),
            $exitPrice !== null ? round($exitPrice, 4) : null,
            $entryAt,
            $exitAt,
            $isOpen ? 1 : 0,
            round($points, 4),
            $gross,
            round($commission, 2),
            $net,
        ];

        if ($state['trade_id'] !== null) {
            $this->db->prepare(
                'UPDATE trades
                 SET side = ?, quantity = ?, entry_price = ?, exit_price = ?, entry_at = ?, exit_at = ?,
                     is_open = ?, points = ?, gross_pnl = ?, commission = ?, net_pnl = ?
                 WHERE id = ? AND user_id = ?'
            )->execute([...$common, $state['trade_id'], $this->userId]);

            $summary['trades_updated']++;
        } else {
            $this->db->prepare(
                'INSERT INTO trades
                    (user_id, account_id, instrument_id, import_id, raw_symbol, side, quantity, entry_price, exit_price,
                     entry_at, exit_at, is_open, points, gross_pnl, commission, net_pnl, created_from)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $this->userId,
                $accountId,
                (int)$spec['id'],
                $importId,
                $rawSymbol,
                ...$common,
                'import',
            ]);

            $state['trade_id'] = (int)$this->db->lastInsertId();
            $summary['trades_created']++;
            if (!$isOpen) {
                $summary['net_pnl'] = round((float)$summary['net_pnl'] + $net, 2);
            }
        }

        if ($isOpen) {
            $summary['open_trades']++;
        }

        // Link the involved executions to this trade.
        $dbIds = [];
        foreach (array_merge($state['entries'], $state['exits']) as $f) {
            if (!empty($f['db_id'])) {
                $dbIds[(int)$f['db_id']] = true;
            }
        }
        if ($dbIds) {
            $ids = array_keys($dbIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $this->db->prepare("UPDATE executions SET trade_id = ? WHERE id IN ($placeholders)")
                ->execute([$state['trade_id'], ...$ids]);
        }
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------ */

    /** @param string[] $accountNumbers
     * @param array<string, array{connection: string}> $meta
     * @return array<string, array{id: int, name: string, commission_mode: string, extra_fee_per_side: float, fallback_commission_per_side: float|null}>
     */
    private function resolveAccounts(array $accountNumbers, array $meta): array
    {
        $out = [];
        $find = $this->db->prepare('SELECT id, name, commission_mode, extra_fee_per_side, fallback_commission_per_side FROM accounts WHERE user_id = ? AND broker_account_number = ?');
        $insert = $this->db->prepare('INSERT INTO accounts (user_id, name, provider, broker_account_number) VALUES (?, ?, ?, ?)');

        foreach ($accountNumbers as $no) {
            $find->execute([$this->userId, $no]);
            $acct = $find->fetch(\PDO::FETCH_ASSOC);
            if (!$acct) {
                $provider = $meta[$no]['connection'] ?? 'NinjaTrader';
                $name = trim($provider . ' ' . $no);
                $insert->execute([$this->userId, $name, $provider, $no]);
                $acct = [
                    'id' => (int)$this->db->lastInsertId(),
                    'name' => $name,
                    'commission_mode' => 'per_execution',
                    'extra_fee_per_side' => 0.0,
                    'fallback_commission_per_side' => null,
                ];
            } else {
                $acct['id'] = (int)$acct['id'];
                $acct['extra_fee_per_side'] = $acct['extra_fee_per_side'] !== null ? (float)$acct['extra_fee_per_side'] : 0.0;
                $acct['fallback_commission_per_side'] = $acct['fallback_commission_per_side'] !== null
                    ? (float)$acct['fallback_commission_per_side']
                    : null;
            }
            $out[$no] = $acct;
        }

        return $out;
    }

    /**
     * Raw fill commission: keep a positive file value; only replace zero/blank
     * with the account's fallback per-side rate × execution quantity.
     */
    public static function resolveFillCommission(float $rawCommission, int $qty, ?float $fallbackPerSide): float
    {
        if ($rawCommission > 0.0 || $fallbackPerSide === null) {
            return round($rawCommission, 2);
        }
        return round($fallbackPerSide * $qty, 2);
    }

    /** @return array<string, true> set of execution IDs already in the DB */
    private function existingExecIds(int $accountId, array $execIds): array
    {
        $found = [];
        foreach (array_chunk(array_values($execIds), 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->db->prepare("SELECT broker_exec_id FROM executions WHERE account_id = ? AND broker_exec_id IN ($placeholders)");
            $stmt->execute(array_merge([$accountId], $chunk));
            foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                $found[(string)$id] = true;
            }
        }
        return $found;
    }

    /** Parse "28652,00", "1,00 $", "1 234.56" etc. into a float. */
    private function num(string $raw): ?float
    {
        $s = trim($raw);
        if ($s === '') {
            return null;
        }
        // strip currency markers and spaces (incl. non-breaking ones)
        $s = str_replace(['$', 'USD', ' ', "\xC2\xA0"], '', $s);
        if (str_contains($s, ',') && str_contains($s, '.')) {
            // both present: dots are thousands separators, comma is decimal
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, ',')) {
            $s = str_replace(',', '.', $s);
        }
        if ($s === '' || !is_numeric($s)) {
            return null;
        }
        return (float)$s;
    }

    /** NinjaTrader grid time ("31072026 09:32:21") to UTC "Y-m-d H:i:s". */
    private function parseTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $tz = new \DateTimeZone(self::INPUT_TZ);
        foreach (['dmY H:i:s', 'dmY H:i', 'm/d/Y H:i:s', 'n/j/Y g:i:s A'] as $format) {
            $dt = \DateTimeImmutable::createFromFormat($format, $raw, $tz);
            if ($dt !== false && $dt->format($format === 'n/j/Y g:i:s A' ? 'n/j/Y g:i:s A' : $format) === $raw) {
                return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    private function detectDelimiter(string $headerLine): string
    {
        $counts = [
            ';' => substr_count($headerLine, ';'),
            ',' => substr_count($headerLine, ','),
            "\t" => substr_count($headerLine, "\t"),
        ];
        arsort($counts);
        return (string)array_key_first($counts);
    }
}
