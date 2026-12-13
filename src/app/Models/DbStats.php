<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Database usage statistics for the admin section. Sizes come from
 * information_schema (bytes, storage engine accounting); row counts are
 * exact COUNT(*) values — information_schema's TABLE_ROWS is an estimate
 * for InnoDB and can be off by double-digit percentages, which would be
 * misleading on this page.
 */
class DbStats
{
    /**
     * Per table: name, engine, exact row count, data/index/total bytes.
     * Sorted by total size, largest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function tables(): array
    {
        $stmt = db()->query(
            'SELECT TABLE_NAME AS name, ENGINE AS engine, DATA_LENGTH AS data_bytes,
                    INDEX_LENGTH AS index_bytes, TABLE_ROWS AS est_rows
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\'
             ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC'
        );
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $name = (string)$r['name'];
            if (preg_match('/^[a-z0-9_]+$/', $name) === 1) {
                $r['rows'] = (int)db()->query('SELECT COUNT(*) FROM `' . $name . '`')->fetchColumn();
            } else {
                $r['rows'] = (int)$r['est_rows'];
            }
            $r['data_mb'] = round((float)$r['data_bytes'] / 1048576, 2);
            $r['index_mb'] = round((float)$r['index_bytes'] / 1048576, 2);
            $r['total_mb'] = round(((float)$r['data_bytes'] + (float)$r['index_bytes']) / 1048576, 2);
        }
        unset($r);
        return $rows;
    }

    public static function totalSizeBytes(): int
    {
        return (int)db()->query(
            'SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0)
             FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        )->fetchColumn();
    }

    public static function serverVersion(): string
    {
        return (string)db()->query('SELECT VERSION()')->fetchColumn();
    }

    /**
     * market_bars per instrument and timeframe (the dominant table), with
     * the covered span.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function marketBarsByInstrument(): array
    {
        return db()->query(
            'SELECT i.symbol, mb.tf, COUNT(*) AS rows_n,
                    MIN(mb.bar_time_utc) AS first_bar, MAX(mb.bar_time_utc) AS last_bar
             FROM market_bars mb
             JOIN instruments i ON i.id = mb.instrument_id
             GROUP BY i.symbol, mb.tf
             ORDER BY i.symbol, mb.tf'
        )->fetchAll();
    }

    /**
     * Per-user data footprint — who holds how much of the journal.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function perUser(): array
    {
        return db()->query(
            'SELECT u.id, u.name, u.email, u.role, u.is_active,
                (SELECT COUNT(*) FROM trades t WHERE t.user_id = u.id) AS trades,
                (SELECT COUNT(*) FROM executions e WHERE e.user_id = u.id) AS executions,
                (SELECT COUNT(*) FROM trade_packages p WHERE p.user_id = u.id) AS packages,
                (SELECT COUNT(*) FROM provider_orders o WHERE o.user_id = u.id) AS orders,
                (SELECT COUNT(*) FROM account_transfers at WHERE at.user_id = u.id) AS transfers,
                (SELECT COUNT(*) FROM trade_screenshots s JOIN trades t2 ON t2.id = s.trade_id WHERE t2.user_id = u.id) AS screenshots
             FROM users u
             ORDER BY u.id'
        )->fetchAll();
    }

    /**
     * Imports by format: count and newest, per format key.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function importsByFormat(): array
    {
        return db()->query(
            'SELECT format_key, COUNT(*) AS n, MAX(created_at) AS latest
             FROM imports
             GROUP BY format_key
             ORDER BY n DESC'
        )->fetchAll();
    }

    /**
     * Disk usage of the uploads folder (screenshots live outside the DB).
     *
     * @return array{files: int, bytes: int}
     */
    public static function uploadsDisk(): array
    {
        if (!is_dir(UPLOAD_PATH)) {
            return ['files' => 0, 'bytes' => 0];
        }
        $files = 0;
        $bytes = 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(UPLOAD_PATH, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $files++;
                $bytes += (int)$f->getSize();
            }
        }
        return ['files' => $files, 'bytes' => $bytes];
    }
}
