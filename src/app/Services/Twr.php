<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Time-Weighted Return over a realized-only account ledger.
 *
 * The account's life is split into segments at every external cash flow
 * (deposit / withdrawal). Each segment is measured against the money actually
 * at work, and the segment returns are chained:
 *
 *     TWR = (1 + r1) * (1 + r2) * ... * (1 + rn) - 1
 *
 * Conventions of this implementation (documented in the UI tooltip):
 * - Value at date t = starting balance + realized net P&L up to t + net
 *   transfers up to t. Flows apply at END of day (trades realized on the
 *   flow date belong to the segment BEFORE the flow).
 * - Realized P&L predating the funding date is rolled into the initial value.
 * - Same-day flows are netted.
 * - If a withdrawal takes the value to zero (or below), the chain ends; a
 *   later re-funding starts a fresh chain (a new performance run).
 * - Commissions are part of trading performance (inside net P&L), never flows.
 * - Open positions are not marked to market: a trade closing after a flow
 *   counts in the post-flow segment.
 */
class Twr
{
    /** Cent tolerance for treating a value as zero. */
    private const EPSILON = 0.005;

    /**
     * @param float $startingBalance sum in scope, must be > 0
     * @param string|null $fundedAt Y-m-d of the initial funding (earliest in scope)
     * @param array<string, float> $dailyPnl ET date (Y-m-d) => realized net that day
     * @param array<int, array{transfer_date: string, direction: string, amount: float}> $transfers
     * @return array{twr_pct: float, segments: int, naive_pct: float|null, chain_open: bool}|null
     */
    public static function compute(float $startingBalance, ?string $fundedAt, array $dailyPnl, array $transfers): ?array
    {
        if ($startingBalance <= 0) {
            return null;
        }

        // Sorted daily P&L with a consumption cursor.
        ksort($dailyPnl);
        $days = array_keys($dailyPnl);
        $dayIdx = 0;

        // Same-day flows netted, dates ascending.
        $flowList = [];
        foreach ($transfers as $tr) {
            $date = (string)$tr['transfer_date'];
            $delta = $tr['direction'] === 'deposit' ? (float)$tr['amount'] : -(float)$tr['amount'];
            $flowList[$date] = round(($flowList[$date] ?? 0.0) + $delta, 2);
        }
        ksort($flowList);

        // Pre-funding P&L is rolled into the initial value.
        $initialValue = $startingBalance;
        if ($fundedAt !== null) {
            while ($dayIdx < count($days) && strcmp((string)$days[$dayIdx], $fundedAt) < 0) {
                $initialValue = round($initialValue + (float)$dailyPnl[$days[$dayIdx]], 2);
                $dayIdx++;
            }
        }

        // Advance the cursor through end of $date and return the P&L consumed.
        $consumeThrough = function (string $date) use (&$dayIdx, $days, $dailyPnl): float {
            $added = 0.0;
            while ($dayIdx < count($days) && strcmp((string)$days[$dayIdx], $date) <= 0) {
                $added = round($added + (float)$dailyPnl[$days[$dayIdx]], 2);
                $dayIdx++;
            }
            return $added;
        };

        $totalPnl = array_sum($dailyPnl);
        $segStart = $initialValue;   // value after the previous flow
        $product = 1.0;
        $segments = 0;
        $chainEnded = false;

        foreach ($flowList as $flowDate => $netFlow) {
            // Value at END of the flow date, before applying the flow.
            $valueAtFlow = round($segStart + $consumeThrough($flowDate), 2);

            if ($chainEnded) {
                // A deposit revives the account: fresh performance run.
                if (round($valueAtFlow + $netFlow, 2) > self::EPSILON) {
                    $chainEnded = false;
                    $product = 1.0;
                    $segments = 0;
                }
            } elseif ($segStart > self::EPSILON) {
                $r = $valueAtFlow / $segStart - 1.0;
                $product *= (1.0 + $r);
                $segments++;
            }
            // $segStart <= 0 without a new deposit: undefined base, segment skipped.

            $segStart = round($valueAtFlow + $netFlow, 2);
            if ($segStart <= self::EPSILON) {
                $chainEnded = true;
            }
        }

        // Final segment: from the last flow to now (and any remaining trades).
        if (!$chainEnded && $segStart > self::EPSILON) {
            $valueNow = round($segStart + $consumeThrough('9999-12-31'), 2);
            $r = $valueNow / $segStart - 1.0;
            $product *= (1.0 + $r);
            $segments++;
        }

        $twr = $product - 1.0;

        return [
            'twr_pct' => round($twr * 100, 2),
            'segments' => $segments,
            'naive_pct' => $startingBalance > 0 ? round($totalPnl / $startingBalance * 100, 1) : null,
            'chain_open' => !$chainEnded,
        ];
    }
}
