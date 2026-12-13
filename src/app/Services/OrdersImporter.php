<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Imports NinjaTrader WEB APP "Orders" CSV exports (comma-delimited).
 *
 * Expected header:
 *   orderId,Account,Order ID,B/S,Contract,Product,Product Description,
 *   avgPrice,filledQty,Fill Time,lastCommandId,Status,...,Filled Qty,
 *   Avg Fill Price,...
 *
 * Pipeline:
 *   filter Status = "Filled" → parse fills → resolve instrument (prefix match,
 *   e.g. MNQZ6 → MNQ) → find-or-create account → convert Fill Time from the
 *   user's machine clock to UTC → dedup by Order ID → position-track into
 *   round-turn trades → compute P&L from specs → auto-compute commissions
 *   from account fee settings.
 *
 * Canceled orders are counted but skipped (no P&L impact).
 *
 * The Fill Time is in the exporting user's LOCAL machine time (not UTC,
 * not ET). This is hardcoded to America/Sao_Paulo — the user's verified
 * machine timezone. If the user's setup changes, update INPUT_TZ.
 */
class OrdersImporter
{
    /** Timezone of the web app's Fill Time (user's machine clock). */
    private const INPUT_TZ = 'America/Sao_Paulo';

    private \PDO $db;
    private int $userId;

    /** @var array<string, array<string, mixed>> root symbol => spec */
    private array $instrumentsByRoot = [];

    /** @var array<int, array<string, mixed>> instrument id => spec */
    private array $instrumentsById = [];

    public function __construct(\PDO $db, int $userId)
    {
        $this->db = $db;
        $this->userId = $userId;
        foreach ($db->query('SELECT id, symbol, point_value FROM instruments WHERE is_active = 1')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $row['id'] = (int)$row['id'];
            $row['point_value'] = (float)$row['point_value'];
            $this->instrumentsByRoot[strtoupper((string)$row['symbol'])] = $row;
            $this->instrumentsById[$row['id']] = $row;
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

        // Comma-delimited header
        $header = [];
        foreach (str_getcsv((string)$lines[0], ',') as $name) {
            $header[] = strtolower(trim((string)$name));
        }
        $col = array_flip($header);

        foreach (['orderid', 'account', 'b/s', 'contract', 'avgprice', 'filledqty', 'fill time', 'status'] as $required) {
            if (!isset($col[$required])) {
                throw new \RuntimeException('Missing required column "' . $required . '" — this importer expects a NinjaTrader web app Orders export.');
            }
        }

        /** @var array<string, mixed> $summary */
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
            'canceled_orders' => 0,
        ];

        // Parse all rows, filter Filled
        $fills = [];
        $seen = [];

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
            if (trim(implode('', array_slice($row, 0, 8))) === '') {
                continue;
            }
            $summary['rows_read']++;

            $status = strtolower(trim($row['status']));
            if ($status !== 'filled') {
                if ($status === 'canceled') {
                    $summary['canceled_orders']++;
                } else {
                    $summary['rows_skipped']++;
                }
                continue;
            }

            $orderId = trim($row['orderid'] ?? $row['order id'] ?? '');
            $acctNo = trim($row['account']);
            if ($orderId === '' || $acctNo === '') {
                $summary['rows_skipped']++;
                continue;
            }

            $dedupKey = $acctNo . '|' . $orderId;
            if (isset($seen[$dedupKey])) {
                $summary['rows_duplicate']++;
                continue;
            }
            $seen[$dedupKey] = true;

            // Side: " Buy" / " Sell" (leading space in the export)
            $sideRaw = strtolower(trim($row['b/s']));
            if ($sideRaw === 'buy') {
                $dir = 1;
            } elseif ($sideRaw === 'sell') {
                $dir = -1;
            } else {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: unknown B/S \"{$row['b/s']}\" — row skipped.";
                continue;
            }

            $qty = (int)($this->num($row['filledqty'] ?? $row['filled qty'] ?? '0') ?? 0);
            $price = $this->num($row['avgprice'] ?? $row['avg fill price'] ?? '');
            if ($qty < 1 || $price === null) {
                $summary['rows_skipped']++;
                continue;
            }

            $fillTime = $this->parseFillTime($row['fill time']);
            if ($fillTime === null) {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: unparseable Fill Time \"{$row['fill time']}\" — row skipped.";
                continue;
            }

            $rawSymbol = trim($row['contract']);
            $root = $this->resolveInstrumentRoot($rawSymbol);
            if ($root === null) {
                $summary['rows_skipped']++;
                $summary['errors'][] = "Line $lineNo: unknown contract \"$rawSymbol\" — row skipped.";
                continue;
            }

            $fills[] = [
                'exec_id' => $orderId,
                'account' => $acctNo,
                'instrument_id' => $this->instrumentsByRoot[$root]['id'],
                'raw_symbol' => $rawSymbol,
                'dir' => $dir,
                'qty' => $qty,
                'price' => $price,
                'executed_at' => $fillTime, // UTC
                'line' => $lineNo,
            ];
        }

        if (!$fills) {
            return $summary;
        }

        // Clock self-alignment: the web report's Fill Time follows the browser
        // clock, so the assumed input timezone breaks whenever the machine
        // changes zone. Vote every fill's price against the shared market bars
        // (real timezone offsets are multiples of 30 minutes) and correct the
        // whole file. Falls back to the assumed timezone when uncertain.
        $clockShift = $this->deriveFileClockShift($fills);
        if ($clockShift === null) {
            $summary['errors'][] = 'Clock not verifiable (no market data covering these days) — times assumed '
                . self::INPUT_TZ . '. If you traded outside your home timezone, double-check these times.';
        } elseif ($clockShift !== 0) {
            foreach ($fills as &$e) {
                $e['executed_at'] = gmdate('Y-m-d H:i:s', strtotime((string)$e['executed_at']) + $clockShift);
            }
            unset($e);
            $summary['errors'][] = 'Clock corrected by ' . round($clockShift / 3600, 1)
                . 'h — the export clock differed from ' . self::INPUT_TZ . ', aligned against market data.';
        }

        // Group by account, resolve accounts
        $byAccount = [];
        $accountMeta = [];
        foreach ($fills as $f) {
            $byAccount[$f['account']][] = $f;
        }

        $this->db->beginTransaction();
        try {
            $findImport = $this->db->prepare(
                'INSERT INTO imports (user_id, provider, source_file, format_key) VALUES (?, ?, ?, ?)'
            );
            $findImport->execute([$this->userId, 'NinjaTrader', mb_substr($originalName, 0, 255), 'ninjatrader_orders']);
            $importId = (int)$this->db->lastInsertId();

            $accounts = [];
            foreach (array_keys($byAccount) as $no) {
                // PHP casts purely numeric array keys to int — cast back to
                // string so numeric account numbers stay valid here.
                $accounts[$no] = $this->findOrCreateAccount((string)$no);
            }

            foreach ($byAccount as $acctNo => $execs) {
                $account = $accounts[$acctNo];

                // Dedup against existing executions by Order ID
                $execIds = array_column($execs, 'exec_id');
                $existing = $this->existingExecIds((int)$account['id'], $execIds);
                $fresh = array_values(array_filter($execs, static fn ($e) => !isset($existing[$e['exec_id']])));
                $summary['rows_duplicate'] += count($execs) - count($fresh);

                if (!$fresh) {
                    continue;
                }

                // Cross-format dedup: the same fill also reaches the journal via
                // grid exports (a different ID space) or was entered manually.
                $fresh = $this->filterKnownFingerprints((int)$account['id'], $fresh, $summary);

                if (!$fresh) {
                    continue;
                }

                // Chronological order
                usort($fresh, static fn ($a, $b) => strcmp($a['executed_at'], $b['executed_at']));

                // Insert executions
                $insert = $this->db->prepare(
                    'INSERT INTO executions
                        (user_id, account_id, import_id, instrument_id, raw_symbol, side, quantity, price, executed_at, commission, broker_exec_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)'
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
                        $e['exec_id'],
                    ]);
                    $e['db_id'] = (int)$this->db->lastInsertId();
                }
                unset($e);

                $summary['rows_imported'] += count($fresh);
                $summary['accounts'][] = ['name' => $account['name'], 'rows' => count($fresh)];

                $this->pairExecutions($account, $fresh, $importId, $summary);
            }

            $this->db->prepare(
                'UPDATE imports SET rows_read = ?, rows_imported = ?, rows_duplicate = ?, rows_skipped = ?,
                    trades_created = ?, trades_updated = ? WHERE id = ?'
            )->execute([
                $summary['rows_read'], $summary['rows_imported'], $summary['rows_duplicate'],
                $summary['rows_skipped'], $summary['trades_created'], $summary['trades_updated'], $importId,
            ]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $summary;
    }

    /* ------------------------------------------------------------------
     * Position pairing (same algorithm as the grid importer)
     * ------------------------------------------------------------------ */

    /**
     * @param array<int, array<string, mixed>> $execs chronologically sorted
     * @param array<string, mixed> $summary
     */
    /**
     * @param array<string, mixed> $account
     * @param array<int, array<string, mixed>> $execs chronologically sorted
     * @param array<string, mixed> $summary
     */
    private function pairExecutions(array $account, array $execs, int $importId, array &$summary): void
    {
        $feePerSide = (float)config('fees.nt_commission_per_side', 0.39) + (float)($account['extra_fee_per_side'] ?? 0.0);

        $byInstrument = [];
        foreach ($execs as $e) {
            $byInstrument[(int)$e['instrument_id']][] = $e;
        }

        foreach ($byInstrument as $instrumentId => $list) {
            $spec = $this->instrumentsById[(int)$instrumentId] ?? null;
            if ($spec === null) {
                continue;
            }

            $state = $this->loadOpenState((int)$account['id'], $instrumentId, $summary);

            foreach ($list as $e) {
                $closed = $this->applyExecution($state, $e);
                if ($closed !== null) {
                    $this->persistState($closed, (int)$account['id'], $feePerSide, $spec, $importId, false, $summary);
                }
            }

            if ($state !== null) {
                $this->persistState($state, (int)$account['id'], $feePerSide, $spec, $importId, true, $summary);
            }
        }
    }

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
            $state['entries'][] = $this->fill($e);
            $state['pos'] += $e['qty'];
            return null;
        }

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

        // Reversal
        $closingQty = $state['pos'];
        $leftoverQty = $e['qty'] - $closingQty;
        $exitFill = $this->fill($e);
        $exitFill['qty'] = $closingQty;
        $state['exits'][] = $exitFill;
        $closed = $state;

        $entryFill = $this->fill($e);
        $entryFill['qty'] = $leftoverQty;
        $state = [
            'trade_id' => null,
            'side' => $closed['side'] === 'long' ? 'short' : 'long',
            'pos' => $leftoverQty,
            'entries' => [$entryFill],
            'exits' => [],
        ];

        return $closed;
    }

    private function fill(array $e): array
    {
        return [
            'db_id' => $e['db_id'] ?? null,
            'qty' => $e['qty'],
            'price' => $e['price'],
            'commission' => 0.0, // computed at persist
            'at' => $e['executed_at'],
            'raw_symbol' => $e['raw_symbol'],
        ];
    }

    /** @param array<string, mixed> $summary */
    private function loadOpenState(int $accountId, int $instrumentId, array &$summary): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM trades WHERE account_id = ? AND instrument_id = ? AND is_open = 1 ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$accountId, $instrumentId]);
        $trade = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$trade) {
            return null;
        }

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
            $this->db->prepare('UPDATE trades SET is_open = 0 WHERE id = ?')->execute([$state['trade_id']]);
            return null;
        }

        return $state;
    }

    /** @param array<string, mixed> $summary */
    private function persistState(array $state, int $accountId, float $feePerSide, array $spec, int $importId, bool $isOpen, array &$summary): void
    {
        $entryQty = 0;
        $entryNotional = 0.0;
        $entryAt = null;
        $rawSymbol = '';
        foreach ($state['entries'] as $f) {
            $entryQty += $f['qty'];
            $entryNotional += $f['qty'] * $f['price'];
            if ($entryAt === null || strcmp($f['at'], $entryAt) < 0) {
                $entryAt = $f['at'];
            }
            if ($rawSymbol === '') {
                $rawSymbol = $f['raw_symbol'];
            }
        }

        $exitQty = 0;
        $exitNotional = 0.0;
        $exitAt = null;
        foreach ($state['exits'] as $f) {
            $exitQty += $f['qty'];
            $exitNotional += $f['qty'] * $f['price'];
            if ($exitAt === null || strcmp($f['at'], $exitAt) > 0) {
                $exitAt = $f['at'];
            }
        }

        $entryPrice = $entryQty > 0 ? $entryNotional / $entryQty : 0.0;
        $exitPrice = $exitQty > 0 ? $exitNotional / $exitQty : null;

        // Commission: fee per side per contract × total contract-fills
        $commission = round($feePerSide * ($entryQty + $exitQty), 2);
        $points = $exitPrice !== null
            ? ($state['side'] === 'long' ? $exitPrice - $entryPrice : $entryPrice - $exitPrice)
            : 0.0;
        $gross = round($points * (float)$spec['point_value'] * $entryQty, 2);
        $net = round($gross - $commission, 2);

        if ($state['trade_id'] !== null) {
            $this->db->prepare(
                'UPDATE trades
                 SET side = ?, quantity = ?, entry_price = ?, exit_price = ?, entry_at = ?, exit_at = ?,
                     is_open = ?, points = ?, gross_pnl = ?, commission = ?, net_pnl = ?
                 WHERE id = ? AND user_id = ?'
            )->execute([
                $state['side'], $entryQty, round($entryPrice, 4),
                $exitPrice !== null ? round($exitPrice, 4) : null,
                $entryAt, $exitAt, $isOpen ? 1 : 0,
                round($points, 4), $gross, $commission, $net,
                $state['trade_id'], $this->userId,
            ]);
            $summary['trades_updated']++;
        } else {
            $this->db->prepare(
                'INSERT INTO trades
                    (user_id, account_id, instrument_id, import_id, raw_symbol, side, quantity, entry_price, exit_price,
                     entry_at, exit_at, is_open, points, gross_pnl, commission, net_pnl, created_from)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $this->userId, $accountId, (int)$spec['id'], $importId, $rawSymbol,
                $state['side'], $entryQty, round($entryPrice, 4),
                $exitPrice !== null ? round($exitPrice, 4) : null,
                $entryAt, $exitAt, $isOpen ? 1 : 0,
                round($points, 4), $gross, $commission, $net, 'import',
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

        // Link executions to this trade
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

    /**
     * Drop fills that already exist in the journal under a different key:
     * grid-imported executions (identical instrument/side/qty/price at the
     * same UTC second) or manually entered trades (fill matches the entry
     * or exit within two minutes and one tick).
     *
     * @param array<int, array<string, mixed>> $fresh
     * @param array<string, mixed> $summary
     * @return array<int, array<string, mixed>>
     */
    private function filterKnownFingerprints(int $accountId, array $fresh, array &$summary): array
    {
        if (!$fresh) {
            return $fresh;
        }

        $minTs = PHP_INT_MAX;
        $maxTs = 0;
        foreach ($fresh as $e) {
            $ts = strtotime((string)$e['executed_at']);
            $minTs = min($minTs, $ts);
            $maxTs = max($maxTs, $ts);
        }

        // Exact fingerprints of already-stored executions.
        $known = [];
        $stmt = $this->db->prepare(
            'SELECT instrument_id, side, quantity, price, executed_at FROM executions
             WHERE account_id = ? AND executed_at BETWEEN ? AND ?'
        );
        $stmt->execute([
            $accountId,
            gmdate('Y-m-d H:i:s', $minTs - 60),
            gmdate('Y-m-d H:i:s', $maxTs + 60),
        ]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $known[$this->fp((int)$r['instrument_id'], (string)$r['side'], (int)$r['quantity'], (float)$r['price'], (string)$r['executed_at'])] = true;
        }

        // Manually entered trades: entry/exit fingerprints with tolerance.
        $stmt = $this->db->prepare(
            "SELECT instrument_id, side, quantity, entry_price, exit_price, entry_at, exit_at
             FROM trades
             WHERE account_id = ? AND is_open = 0 AND created_from = 'manual'
               AND exit_at BETWEEN ? AND ?"
        );
        $stmt->execute([
            $accountId,
            gmdate('Y-m-d H:i:s', $minTs - 180),
            gmdate('Y-m-d H:i:s', $maxTs + 180),
        ]);
        $manual = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $m) {
            $entrySide = $m['side'] === 'long' ? 'buy' : 'sell';
            $exitSide = $m['side'] === 'long' ? 'sell' : 'buy';
            $manual[] = [(int)$m['instrument_id'], (int)$m['quantity'], $entrySide, (float)$m['entry_price'], strtotime((string)$m['entry_at'])];
            $manual[] = [(int)$m['instrument_id'], (int)$m['quantity'], $exitSide, (float)$m['exit_price'], strtotime((string)$m['exit_at'])];
        }

        $out = self::filterFingerprintCore($fresh, $known, $manual);
        $summary['rows_duplicate'] += $out['dups'];
        return $out['kept'];
    }

    /**
     * Pure matching core: drop fills whose exact fingerprint (instrument,
     * side, qty, price at the same UTC second) is already known, or that
     * match a manually entered trade's entry/exit within two minutes and
     * one tick. Returns the kept fills plus the duplicate count.
     *
     * @param array<int, array<string, mixed>> $fresh
     * @param array<string, true> $known
     * @param array<int, array{0: int, 1: int, 2: string, 3: float, 4: int}> $manual [iid, qty, side, price, ts]
     * @return array{kept: array<int, array<string, mixed>>, dups: int}
     */
    public static function filterFingerprintCore(array $fresh, array $known, array $manual): array
    {
        $kept = [];
        $dups = 0;
        foreach ($fresh as $e) {
            $fillSide = $e['dir'] === 1 ? 'buy' : 'sell';
            $fp = self::fp((int)$e['instrument_id'], $fillSide, (int)$e['qty'], (float)$e['price'], (string)$e['executed_at']);
            if (isset($known[$fp])) {
                $dups++;
                continue;
            }
            $eTs = strtotime((string)$e['executed_at']);
            $dup = false;
            foreach ($manual as [$mIid, $mQty, $mSide, $mPrice, $mTs]) {
                if ($mIid === (int)$e['instrument_id']
                    && $mQty === (int)$e['qty']
                    && $mSide === $fillSide
                    && abs((float)$e['price'] - $mPrice) <= \App\Constants::FILL_TICK_SLACK
                    && abs($eTs - $mTs) <= \App\Constants::MANUAL_MATCH_SECONDS) {
                    $dup = true;
                    break;
                }
            }
            if ($dup) {
                $dups++;
                continue;
            }
            $kept[] = $e;
        }
        return ['kept' => $kept, 'dups' => $dups];
    }

    public static function fp(int $instrumentId, string $side, int $qty, float $price, string $utc): string
    {
        return $instrumentId . '|' . $side . '|' . $qty . '|' . sprintf('%.2f', $price) . '|' . $utc;
    }

    /**
     * Clock self-alignment for web Orders exports. A single fill price occurs
     * in many bars, so pairs of consecutive fills (same instrument) vote
     * instead: their time delta is clock-invariant, and a candidate shift
     * must place BOTH prices at the right distance. Votes accumulate at
     * 30-minute shift granularity (real timezone differences are multiples of
     * 30 minutes). Returns the correction in seconds, 0 when the assumed
     * timezone already fits, or null when alignment is not possible or not
     * confident.
     *
     * @param array<int, array<string, mixed>> $fills
     */
    private function deriveFileClockShift(array $fills): ?int
    {
        if (count($fills) < 3) {
            return null;
        }

        $byInstrument = [];
        $minTs = PHP_INT_MAX;
        $maxTs = 0;
        foreach ($fills as $e) {
            $ts = strtotime((string)$e['executed_at']);
            $minTs = min($minTs, $ts);
            $maxTs = max($maxTs, $ts);
            $byInstrument[(int)$e['instrument_id']][] = ['ts' => $ts, 'price' => (float)$e['price']];
        }

        $market = [];
        foreach (array_keys($byInstrument) as $iid) {
            $stmt = $this->db->prepare(
                'SELECT UNIX_TIMESTAMP(bar_time_utc) AS t, high, low FROM market_bars
                 WHERE instrument_id = ? AND tf = 1 AND bar_time_utc >= ? AND bar_time_utc <= ?'
            );
            $stmt->execute([
                $iid,
                gmdate('Y-m-d H:i:s', $minTs - \App\Constants::ORDERS_ALIGN_WINDOW_HOURS * 3600),
                gmdate('Y-m-d H:i:s', $maxTs + \App\Constants::ORDERS_ALIGN_WINDOW_HOURS * 3600 + 60),
            ]);
            $market[$iid] = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        return self::clockShiftFromVotes($byInstrument, $market);
    }

    /**
     * Pure clock-alignment vote. A single fill price occurs in many bars, so
     * pairs of consecutive fills (same instrument) vote instead: their time
     * delta is clock-invariant, and a candidate shift must place BOTH prices
     * at the right distance. Each informative pair splits one vote across its
     * candidate shifts (30-minute granularity — real timezone differences are
     * multiples of 30 minutes); wide-range revisits dilute themselves out.
     * Returns the correction in seconds, 0 when aligned, null when not
     * confident or without market data.
     *
     * @param array<int, array<int, array{ts: int, price: float}>> $fillsByInstrument
     * @param array<int, array<int, array{t: mixed, high: mixed, low: mixed}>> $marketByInstrument
     */
    public static function clockShiftFromVotes(array $fillsByInstrument, array $marketByInstrument): ?int
    {
        $votes = [];
        $informativePairs = 0;
        foreach ($fillsByInstrument as $iid => $list) {
            usort($list, static fn ($a, $b) => $a['ts'] <=> $b['ts']);

            $rows = $marketByInstrument[$iid] ?? [];
            if (!$rows) {
                continue;
            }

            // Candidate bars per fill (price within the bar's range, one tick slack).
            $cand = [];
            foreach ($list as $i => $f) {
                $cand[$i] = [];
                foreach ($rows as $b) {
                    if ($f['price'] >= (float)$b['low'] - \App\Constants::FILL_TICK_SLACK && $f['price'] <= (float)$b['high'] + \App\Constants::FILL_TICK_SLACK) {
                        $cand[$i][] = (int)$b['t'];
                    }
                }
            }

            for ($i = 0; $i + 1 < count($list); $i++) {
                $delta = $list[$i + 1]['ts'] - $list[$i]['ts'];
                $shifts = [];
                foreach ($cand[$i] as $ti) {
                    foreach ($cand[$i + 1] as $tj) {
                        if (abs(($tj - $ti) - $delta) <= \App\Constants::ORDERS_PAIR_TOLERANCE) {
                            $shifts[(int)round(($ti - $list[$i]['ts']) / \App\Constants::ORDERS_ALIGN_GRANULARITY) * \App\Constants::ORDERS_ALIGN_GRANULARITY] = true;
                        }
                    }
                }
                $n = count($shifts);
                if ($n === 0 || $n > \App\Constants::ORDERS_PAIR_MAX_SHIFTS) {
                    continue; // no signal, or too noisy to mean anything
                }
                $informativePairs++;
                foreach (array_keys($shifts) as $s) {
                    $votes[$s] = ($votes[$s] ?? 0) + 1 / $n;
                }
            }
        }

        if ($informativePairs < 5 || !$votes) {
            return null;
        }

        arsort($votes);
        $bestShift = (int)array_key_first($votes);
        $bestMass = (float)reset($votes);
        $second = 0.0;
        foreach ($votes as $shift => $n) {
            if ((int)$shift !== $bestShift) {
                $second = (float)$n;
                break;
            }
        }

        if ($bestMass < 3.0 || $bestMass < 3 * max(0.001, $second)) {
            return null;
        }

        return abs($bestShift) < 1800 ? 0 : $bestShift;
    }

    /** @return array<string, true> set of order IDs already in the DB */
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

    /** Resolve "MNQZ6" → "MNQ" by trying progressively shorter prefixes. */
    private function resolveInstrumentRoot(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));
        for ($len = strlen($symbol); $len >= 1; $len--) {
            $prefix = substr($symbol, 0, $len);
            if (isset($this->instrumentsByRoot[$prefix])) {
                return $prefix;
            }
        }
        return null;
    }

    /** Parse MM/DD/YYYY HH:MM:SS in the user's machine time, return UTC. */
    private function parseFillTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('m/d/Y H:i:s', $raw, new \DateTimeZone(self::INPUT_TZ));
        $err = \DateTimeImmutable::getLastErrors();
        if ($dt === false || ($err && ($err['warning_count'] > 0 || $err['error_count'] > 0))) {
            return null;
        }
        return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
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
