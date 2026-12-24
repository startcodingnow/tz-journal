<?php
declare(strict_types=1);

namespace App\Services;

use App\Constants;

/**
 * Cross-format fill fingerprint dedup shared by the importer pipelines.
 *
 * The same fill can reach the journal through different NinjaTrader exports
 * (execution grid vs web Orders report — different broker/order ID spaces),
 * or may already have been entered manually. Both importers must drop fills
 * whose fingerprint is already present in the account:
 *
 *   - existing executions: identical instrument / side / qty / price at the
 *     exact same UTC second;
 *   - manual trades: matches an entry or exit fill within two minutes and
 *     one tick (FILL_TICK_SLACK).
 */
class FillFingerprint
{
    /**
     * Drop fills that already exist in the journal for this account.
     *
     * @param array<int, array<string, mixed>> $fresh parsed fills with
     *   instrument_id, dir, qty, price, executed_at (plus importer-specific keys)
     * @return array{kept: array<int, array<string, mixed>>, dups: int}
     */
    public static function filterKnown(\PDO $db, int $accountId, array $fresh): array
    {
        if (!$fresh) {
            return ['kept' => [], 'dups' => 0];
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
        $stmt = $db->prepare(
            'SELECT instrument_id, side, quantity, price, executed_at FROM executions
             WHERE account_id = ? AND executed_at BETWEEN ? AND ?'
        );
        $stmt->execute([
            $accountId,
            gmdate('Y-m-d H:i:s', $minTs - 60),
            gmdate('Y-m-d H:i:s', $maxTs + 60),
        ]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $known[self::fp(
                (int)$r['instrument_id'],
                (string)$r['side'],
                (int)$r['quantity'],
                (float)$r['price'],
                (string)$r['executed_at']
            )] = true;
        }

        // Manually entered trades: entry/exit fingerprints with tolerance.
        $stmt = $db->prepare(
            "SELECT instrument_id, side, quantity, entry_price, exit_price, entry_at, exit_at
             FROM trades
             WHERE account_id = ? AND is_open = 0 AND created_from = 'manual'
               AND exit_at BETWEEN ? AND ?"
        );
        $stmt->execute([
            $accountId,
            gmdate('Y-m-d H:i:s', $minTs - Constants::MANUAL_MATCH_SECONDS),
            gmdate('Y-m-d H:i:s', $maxTs + Constants::MANUAL_MATCH_SECONDS),
        ]);
        $manual = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $m) {
            $entrySide = $m['side'] === 'long' ? 'buy' : 'sell';
            $exitSide = $m['side'] === 'long' ? 'sell' : 'buy';
            $manual[] = [
                (int)$m['instrument_id'],
                (int)$m['quantity'],
                $entrySide,
                (float)$m['entry_price'],
                strtotime((string)$m['entry_at']),
            ];
            $manual[] = [
                (int)$m['instrument_id'],
                (int)$m['quantity'],
                $exitSide,
                (float)$m['exit_price'],
                strtotime((string)$m['exit_at']),
            ];
        }

        return self::filterCore($fresh, $known, $manual);
    }

    /**
     * Pure matching core: drop fills whose exact fingerprint is already known,
     * or that match a manually entered trade's entry/exit within two minutes
     * and one tick. Returns the kept fills plus the duplicate count.
     *
     * @param array<int, array<string, mixed>> $fresh
     * @param array<string, true> $known
     * @param array<int, array{0: int, 1: int, 2: string, 3: float, 4: int}> $manual [iid, qty, side, price, ts]
     * @return array{kept: array<int, array<string, mixed>>, dups: int}
     */
    public static function filterCore(array $fresh, array $known, array $manual): array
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
                    && abs((float)$e['price'] - $mPrice) <= Constants::FILL_TICK_SLACK
                    && abs($eTs - $mTs) <= Constants::MANUAL_MATCH_SECONDS) {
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
}
