<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Per-user custom ordering of broker/prop providers on the Accounts P&L list.
 * Stored as one row per provider with an ascending sort_order.
 */
class AccountProviderOrder
{
    /**
     * Saved provider order for one user (oldest sort_order first).
     *
     * @return array<int, string>
     */
    public static function forUser(int $userId): array
    {
        $stmt = db()->prepare(
            'SELECT provider FROM account_provider_order
             WHERE user_id = ?
             ORDER BY sort_order ASC, provider ASC'
        );
        $stmt->execute([$userId]);
        return array_map(
            static fn (mixed $provider): string => (string)$provider,
            $stmt->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    /**
     * Replace the user's saved provider order with the given ordered list.
     * Duplicate/blank provider names are ignored; the list is user-scoped.
     *
     * @param array<int, string> $providers ordered provider labels
     */
    public static function save(int $userId, array $providers): void
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM account_provider_order WHERE user_id = ?')
                ->execute([$userId]);

            $insert = $pdo->prepare(
                'INSERT INTO account_provider_order (user_id, provider, sort_order)
                 VALUES (?, ?, ?)'
            );
            $seen = [];
            $position = 0;
            foreach ($providers as $provider) {
                $provider = trim((string)$provider);
                if ($provider === '') {
                    continue;
                }
                $key = mb_strtolower($provider);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $insert->execute([$userId, mb_substr($provider, 0, 50), $position]);
                $position++;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Remove the user's custom order so the default ordering applies again. */
    public static function reset(int $userId): void
    {
        db()->prepare('DELETE FROM account_provider_order WHERE user_id = ?')
            ->execute([$userId]);
    }
}
