<?php
declare(strict_types=1);

namespace App\Models;

/**
 * A user's journal = their trading data. This model owns the destructive
 * "wipe" operation used by the admin area.
 */
class Journal
{
    /**
     * Permanently delete all trading data of a user: trades, executions,
     * accounts, imports, tags and screenshot files. The user account itself
     * (login, role) is kept untouched.
     *
     * @return array<string, int> what was deleted, for the flash message
     */
    public static function wipeForUser(int $userId): array
    {
        $pdo = db();

        $stats = [
            'trades' => self::count('SELECT COUNT(*) FROM trades WHERE user_id = ?', $userId),
            'executions' => self::count('SELECT COUNT(*) FROM executions WHERE user_id = ?', $userId),
            'accounts' => self::count('SELECT COUNT(*) FROM accounts WHERE user_id = ?', $userId),
            'imports' => self::count('SELECT COUNT(*) FROM imports WHERE user_id = ?', $userId),
            'tags' => self::count('SELECT COUNT(*) FROM tags WHERE user_id = ?', $userId),
        ];

        // Screenshot filenames must be collected before the rows cascade away.
        $stmt = $pdo->prepare(
            'SELECT ts.filename FROM trade_screenshots ts
             JOIN trades t ON ts.trade_id = t.id
             WHERE t.user_id = ?'
        );
        $stmt->execute([$userId]);
        $files = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $pdo->beginTransaction();
        try {
            // Deleting the accounts cascades to trades, executions,
            // trade_screenshots and trade_tags via their foreign keys.
            $pdo->prepare('DELETE FROM accounts WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM imports WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM tags WHERE user_id = ?')->execute([$userId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Remove the image files only after the data deletion has committed.
        foreach ($files as $filename) {
            @unlink(UPLOAD_PATH . '/' . $filename);
        }

        $stats['files_removed'] = count($files);
        return $stats;
    }

    private static function count(string $sql, int $userId): int
    {
        $stmt = db()->prepare($sql);
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Permanently delete the trading data of ONE account (trades, raw fills,
     * screenshot files). The account itself stays — ready to be refilled by
     * re-importing. Other accounts are untouched.
     *
     * @return array<string, int>
     */
    public static function wipeForAccount(int $userId, int $accountId): array
    {
        $pdo = db();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM trades WHERE user_id = ? AND account_id = ?');
        $stmt->execute([$userId, $accountId]);
        $trades = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM executions WHERE user_id = ? AND account_id = ?');
        $stmt->execute([$userId, $accountId]);
        $executions = (int)$stmt->fetchColumn();

        // Screenshot filenames must be collected before the rows cascade away.
        $stmt = $pdo->prepare(
            'SELECT ts.filename FROM trade_screenshots ts
             JOIN trades t ON ts.trade_id = t.id
             WHERE t.user_id = ? AND t.account_id = ?'
        );
        $stmt->execute([$userId, $accountId]);
        $files = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $pdo->beginTransaction();
        try {
            // Deleting trades cascades trade_tags and trade_screenshots rows;
            // executions.trade_id is set to NULL by its FK and removed next.
            $pdo->prepare('DELETE FROM trades WHERE user_id = ? AND account_id = ?')->execute([$userId, $accountId]);
            $pdo->prepare('DELETE FROM executions WHERE user_id = ? AND account_id = ?')->execute([$userId, $accountId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        foreach ($files as $filename) {
            @unlink(UPLOAD_PATH . '/' . $filename);
        }

        return ['trades' => $trades, 'executions' => $executions, 'files_removed' => count($files)];
    }
}
