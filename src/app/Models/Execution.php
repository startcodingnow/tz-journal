<?php
declare(strict_types=1);

namespace App\Models;

class Execution
{
    /** @return array<int, array<string, mixed>> */
    public static function forTrade(int $tradeId): array
    {
        $stmt = db()->prepare(
            'SELECT side, quantity, price, executed_at, commission, broker_exec_id
             FROM executions WHERE trade_id = ? ORDER BY executed_at, id'
        );
        $stmt->execute([$tradeId]);
        return $stmt->fetchAll();
    }
}
