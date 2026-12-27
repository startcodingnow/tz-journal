<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Lightweight evaluation-pass automation.
 *
 * An account with an evaluation_profit_target is treated as an active
 * evaluation: once its closed journal trades reach net P&L >= target, it is
 * marked "passed" and archived automatically. The new funded account (e.g.
 * Lucid LFF… after LFE…) is a separate account and starts at its own initial
 * balance; it is never auto-passed unless someone explicitly gives it a target.
 *
 * This is threshold-based, not a full prop-rule compliance engine (consistency
 * and minimum-days rules remain handled by the prop firm dashboard).
 */
class PropEvaluation
{
    /** Has an active evaluation closed-trade net P&L reached its target? */
    public static function isPassed(float $netPnl, ?float $target): bool
    {
        return $target !== null && $target > 0 && $netPnl >= $target - 0.00001;
    }

    /**
     * Auto-pass every active account of this user whose target is reached.
     * Returns the accounts that were marked passed (with their target/net).
     *
     * @return array<int, array{id: int, name: string, target: float, net_pnl: float}>
     */
    public static function applyForUser(int $userId): array
    {
        $stmt = db()->prepare(
            'SELECT a.id, a.name, a.evaluation_profit_target,
                    COALESCE(SUM(CASE WHEN t.is_open = 0 THEN t.net_pnl ELSE 0 END), 0) AS net_pnl
             FROM accounts a
             LEFT JOIN trades t ON t.account_id = a.id AND t.user_id = a.user_id
             WHERE a.user_id = ?
               AND a.account_status = \'active\'
               AND a.is_active = 1
               AND a.evaluation_profit_target IS NOT NULL
             GROUP BY a.id, a.name, a.evaluation_profit_target'
        );
        $stmt->execute([$userId]);

        $passed = [];
        foreach ($stmt->fetchAll() as $row) {
            $target = (float)$row['evaluation_profit_target'];
            $net = (float)$row['net_pnl'];
            if (!self::isPassed($net, $target)) {
                continue;
            }
            $passed[] = [
                'id' => (int)$row['id'],
                'name' => (string)$row['name'],
                'target' => $target,
                'net_pnl' => round($net, 2),
            ];
        }
        if (!$passed) {
            return [];
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare(
                'UPDATE accounts
                 SET account_status = \'passed\', is_active = 0
                 WHERE id = ? AND user_id = ? AND account_status = \'active\''
            );
            foreach ($passed as $row) {
                $update->execute([$row['id'], $userId]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return $passed;
    }
}
