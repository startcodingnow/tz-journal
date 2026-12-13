<?php
declare(strict_types=1);

namespace App\Models;

class Import
{
    /** @return array<int, array<string, mixed>> */
    public static function recentForUser(int $userId, int $limit = 10): array
    {
        $stmt = db()->prepare(
            'SELECT id, source_file, rows_read, rows_imported, rows_duplicate, rows_skipped,
                    trades_created, trades_updated, created_at
             FROM imports WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int)$limit
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
