<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\JournalExport;

class ExportController
{
    public function index(): void
    {
        $user = require_login();
        view('export/index', [
            'counts' => JournalExport::summary((int)$user['id']),
        ]);
    }

    /** Download a full JSON backup of the current user's journal data. */
    public function journal(): void
    {
        $user = require_login();
        $data = JournalExport::backup((int)$user['id']);
        $name = 'tz-journal-backup-' . gmdate('Y-m-d') . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: private, no-store');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    /** Download a CSV of all trades (notes, tags, P&L; times in UTC + ET in notes? UTC columns). */
    public function tradesCsv(): void
    {
        $user = require_login();
        $rows = JournalExport::tradeRows((int)$user['id']);
        $name = 'tz-journal-trades-' . gmdate('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: private, no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'trade_id', 'account', 'provider', 'symbol', 'raw_symbol', 'side', 'quantity',
            'entry_price', 'entry_at_utc', 'exit_price', 'exit_at_utc', 'is_open',
            'stop_price', 'points', 'gross_pnl', 'commission', 'net_pnl', 'r_multiple',
            'created_from', 'notes', 'tags', 'created_at_utc',
        ], ',', '"', '');
        $text = static fn (mixed $v): string => JournalExport::csvText($v);
        foreach ($rows as $r) {
            fputcsv($out, [
                (int)$r['id'],
                $text($r['account_name']),
                $text($r['provider']),
                $text($r['symbol']),
                $text($r['raw_symbol']),
                $text($r['side']),
                (int)$r['quantity'],
                $r['entry_price'],
                $r['entry_at'],
                $r['exit_price'],
                $r['exit_at'],
                (int)$r['is_open'],
                $r['stop_price'],
                $r['points'],
                $r['gross_pnl'],
                $r['commission'],
                $r['net_pnl'],
                $r['r_multiple'],
                $text($r['created_from']),
                $text($r['notes']),
                $text($r['tags']),
                $r['created_at'],
            ], ',', '"', '');
        }
        fclose($out);
        exit;
    }
}
