<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Per-user timeline of lead accounts used for copy trading.
 * Each row means "from this ET calendar date, this account is the lead"
 * until the day before the next row's effective_from.
 */
class AccountLeadHistory
{
    /** @return array<int, array<string, mixed>> ascending by effective_from */
    public static function forUser(int $userId): array
    {
        $stmt = db()->prepare(
            'SELECT h.id, h.user_id, h.account_id, h.effective_from, h.note,
                    h.created_at, h.updated_at,
                    a.name AS account_name, a.provider, a.broker_account_number,
                    a.is_active, a.account_status
             FROM account_lead_history h
             JOIN accounts a ON a.id = h.account_id
             WHERE h.user_id = ?
             ORDER BY h.effective_from ASC, h.id ASC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findForUser(int $userId, int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT h.*, a.name AS account_name
             FROM account_lead_history h
             JOIN accounts a ON a.id = h.account_id
             WHERE h.id = ? AND h.user_id = ?'
        );
        $stmt->execute([$id, $userId]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public static function findByDate(int $userId, string $effectiveFrom, ?int $ignoreId = null): ?array
    {
        $sql = 'SELECT id, account_id, effective_from FROM account_lead_history
                WHERE user_id = ? AND effective_from = ?';
        $params = [$userId, $effectiveFrom];
        if ($ignoreId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $ignoreId;
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    public static function create(int $userId, int $accountId, string $effectiveFrom, ?string $note = null): int
    {
        $stmt = db()->prepare(
            'INSERT INTO account_lead_history (user_id, account_id, effective_from, note)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $accountId, $effectiveFrom, $note]);
        return (int)db()->lastInsertId();
    }

    public static function update(int $userId, int $id, int $accountId, string $effectiveFrom, ?string $note = null): bool
    {
        $stmt = db()->prepare(
            'UPDATE account_lead_history
             SET account_id = ?, effective_from = ?, note = ?
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$accountId, $effectiveFrom, $note, $id, $userId]);
        return $stmt->rowCount() > 0;
    }

    public static function delete(int $userId, int $id): bool
    {
        $stmt = db()->prepare('DELETE FROM account_lead_history WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        return $stmt->rowCount() > 0;
    }
}
