<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Deposits and withdrawals per account — cash flow, deliberately kept
 * separate from trading P&L.
 */
class AccountTransfer
{
    /** @return array<int, array<string, mixed>> */
    public static function forAccount(int $userId, int $accountId): array
    {
        $stmt = db()->prepare(
            'SELECT id, transfer_date, direction, amount, note, kind, payout_status, request_date
             FROM account_transfers
             WHERE user_id = ? AND account_id = ?
             ORDER BY transfer_date DESC, id DESC'
        );
        $stmt->execute([$userId, $accountId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findForUser(int $userId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM account_transfers WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        return $stmt->fetch() ?: null;
    }

    public static function add(int $userId, int $accountId, string $date, string $direction, float $amount, ?string $note): void
    {
        db()->prepare(
            'INSERT INTO account_transfers (account_id, user_id, transfer_date, direction, amount, note)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$accountId, $userId, $date, $direction, $amount, $note]);
    }

    /**
     * Prop firm payout. direction is always 'withdrawal'; transfer_date is the
     * APPROVAL date (the day the money moves); payout_status decides whether it
     * counts toward account value / TWR (only 'paid' does).
     */
    public static function addPayout(int $userId, int $accountId, string $requestDate, string $approvalDate, float $amount, string $status): void
    {
        db()->prepare(
            'INSERT INTO account_transfers
                (account_id, user_id, transfer_date, direction, amount, kind, payout_status, request_date)
             VALUES (?, ?, ?, \'withdrawal\', ?, \'payout\', ?, ?)'
        )->execute([$accountId, $userId, $approvalDate, $amount, $status, $requestDate]);
    }

    public static function remove(int $userId, int $id): void
    {
        db()->prepare('DELETE FROM account_transfers WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }

    /**
     * Transfers for a set of accounts, grouped by account_id.
     *
     * @param array<int, int> $accountIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function forAccounts(int $userId, array $accountIds): array
    {
        if (!$accountIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
        $stmt = db()->prepare(
            "SELECT account_id, id, transfer_date, direction, amount, note, kind, payout_status, request_date
             FROM account_transfers
             WHERE user_id = ? AND account_id IN ($placeholders)
             ORDER BY transfer_date DESC, id DESC"
        );
        $stmt->execute(array_merge([$userId], $accountIds));
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int)$row['account_id']][] = $row;
        }
        return $out;
    }

    /**
     * Raw money-effective flow rows (date, direction, amount), optionally for
     * one account. Regular transfers always count; payouts only when paid.
     * In the ALL-accounts aggregate, flows are scoped to funded accounts —
     * the same scope as the starting balances they offset.
     *
     * @return array<int, array{transfer_date: string, direction: string, amount: float}>
     */
    public static function rowsFor(int $userId, int|array $accountId = 0): array
    {
        $sql = 'SELECT transfer_date, direction, amount FROM account_transfers
                WHERE user_id = ? AND (kind = \'transfer\' OR (kind = \'payout\' AND payout_status = \'paid\'))';
        $params = [$userId];
        $ids = is_array($accountId) ? array_values(array_filter(array_map('intval', $accountId))) : ((int)$accountId > 0 ? [(int)$accountId] : []);
        if ($ids) {
            $sql .= ' AND account_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        } else {
            $sql .= ' AND account_id IN (SELECT id FROM accounts WHERE starting_balance IS NOT NULL)';
        }
        $sql .= ' ORDER BY transfer_date, id';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Net cash flow (deposits - withdrawals), optionally for one account.
     * Payouts count as withdrawals once paid; pending/denied never do.
     * In the ALL-accounts aggregate, flows are scoped to funded accounts.
     */
    public static function netSum(int $userId, int|array $accountId = 0): float
    {
        $sql = 'SELECT COALESCE(SUM(CASE WHEN direction = "deposit" THEN amount ELSE -amount END), 0)
                FROM account_transfers
                WHERE user_id = ? AND (kind = \'transfer\' OR (kind = \'payout\' AND payout_status = \'paid\'))';
        $params = [$userId];
        $ids = is_array($accountId) ? array_values(array_filter(array_map('intval', $accountId))) : ((int)$accountId > 0 ? [(int)$accountId] : []);
        if ($ids) {
            $sql .= ' AND account_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        } else {
            $sql .= ' AND account_id IN (SELECT id FROM accounts WHERE starting_balance IS NOT NULL)';
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Total of PAID payouts across all accounts of one provider — the
     * "payouts received" side of the provider net-position summary.
     */
    public static function payoutsPaidForProvider(int $userId, string $provider): float
    {
        $stmt = db()->prepare(
            'SELECT COALESCE(SUM(at.amount), 0)
             FROM account_transfers at
             JOIN accounts a ON a.id = at.account_id
             WHERE at.user_id = ? AND a.provider = ?
               AND at.kind = \'payout\' AND at.payout_status = \'paid\''
        );
        $stmt->execute([$userId, $provider]);
        return (float)$stmt->fetchColumn();
    }

    /**
     * All payout rows across one provider's accounts (any status), inside a
     * date range on the approval date (transfer_date). Null bounds = open-ended.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function payoutsForProvider(int $userId, string $provider, ?string $from, ?string $to): array
    {
        $sql = 'SELECT at.id, at.request_date, at.transfer_date, at.amount, at.payout_status,
                       a.name AS account_name, a.broker_account_number
                FROM account_transfers at
                JOIN accounts a ON a.id = at.account_id
                WHERE at.user_id = ? AND a.provider = ? AND at.kind = \'payout\'';
        $params = [$userId, $provider];
        if ($from !== null) {
            $sql .= ' AND at.transfer_date >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $sql .= ' AND at.transfer_date <= ?';
            $params[] = $to;
        }
        $sql .= ' ORDER BY at.transfer_date, at.id';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
