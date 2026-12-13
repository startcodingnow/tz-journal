<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Prop firm orders — eval purchases, resets, add-ons. Provider-level by
 * design (the billing history carries no account number) and deliberately
 * separate from account flows: these costs never touch account value or TWR.
 */
class ProviderOrder
{
    /** @return array<int, array<string, mixed>> */
    public static function forProvider(int $userId, string $provider): array
    {
        $stmt = db()->prepare(
            'SELECT id, order_ref, order_date, product, amount, payment_method, status, note
             FROM provider_orders
             WHERE user_id = ? AND provider = ?
             ORDER BY order_date DESC, id DESC'
        );
        $stmt->execute([$userId, $provider]);
        return $stmt->fetchAll();
    }

    /**
     * Net cost of one provider's orders: completed/pending orders count as
     * spend, refunds count back (negative), cancelled orders count zero.
     */
    public static function costSum(int $userId, string $provider): float
    {
        $stmt = db()->prepare(
            'SELECT COALESCE(SUM(CASE
                    WHEN status = \'refunded\' THEN -amount
                    WHEN status = \'cancelled\' THEN 0
                    ELSE amount
                END), 0)
             FROM provider_orders WHERE user_id = ? AND provider = ?'
        );
        $stmt->execute([$userId, $provider]);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Orders of one provider inside a date range (order_date), oldest first.
     * Null bounds = open-ended.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forProviderBetween(int $userId, string $provider, ?string $from, ?string $to): array
    {
        $sql = 'SELECT id, order_ref, order_date, product, amount, payment_method, status, note
                FROM provider_orders
                WHERE user_id = ? AND provider = ?';
        $params = [$userId, $provider];
        if ($from !== null) {
            $sql .= ' AND order_date >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $sql .= ' AND order_date <= ?';
            $params[] = $to;
        }
        $sql .= ' ORDER BY order_date, id';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Upsert by (user, provider, order #) — re-entering an order history never
     * double-counts. Without an order # it always inserts a new row.
     * An existing note survives a re-entry that carries none.
     */
    public static function upsert(
        int $userId,
        string $provider,
        ?string $ref,
        string $date,
        string $product,
        float $amount,
        ?string $payment,
        string $status,
        ?string $note = null
    ): void {
        db()->prepare(
            'INSERT INTO provider_orders
                (user_id, provider, order_ref, order_date, product, amount, payment_method, status, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                order_date = VALUES(order_date),
                product = VALUES(product),
                amount = VALUES(amount),
                payment_method = VALUES(payment_method),
                status = VALUES(status),
                note = COALESCE(VALUES(note), note)'
        )->execute([$userId, $provider, $ref, $date, $product, $amount, $payment, $status, $note]);
    }

    /** @return array<string, mixed>|null */
    public static function findForUser(int $userId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM provider_orders WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        return $stmt->fetch() ?: null;
    }

    public static function remove(int $userId, int $id): void
    {
        db()->prepare('DELETE FROM provider_orders WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }
}
