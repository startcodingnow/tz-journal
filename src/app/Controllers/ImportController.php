<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\NinjaTraderImporter;
use App\Services\OrdersImporter;
use App\Services\PropEvaluation;
use App\Services\SessionBarsImporter;
use App\Services\TradePackageImporter;

class ImportController
{
    public function index(): void
    {
        require_login();
        view('import/index', [
            'imports' => \App\Models\Import::recentForUser((int)auth()['id'], 10),
        ]);
    }

    public function upload(): void
    {
        $user = require_login();

        header('Content-Type: application/json');

        // Large exports take a moment; give them room.
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $file = $_FILES['file'] ?? null;
        if (!is_array($file)) {
            $this->jsonFail('No file received.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->jsonFail('Upload failed (PHP error code ' . (int)$file['error'] . ').');
        }
        if ($file['size'] <= 0) {
            $this->jsonFail('The file is empty.');
        }
        if ($file['size'] > 20 * 1024 * 1024) {
            $this->jsonFail('File too large (max 20 MB).');
        }
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv' && $ext !== 'txt') {
            $this->jsonFail('Only .csv files and NinjaTrader .txt bar exports are supported.');
        }

        verify_csrf();

        // Format auto-detection by header: trade packages vs session bars vs
        // orders vs grid. Packages and session bars both carry BarTimeUtc —
        // the TradeId column separates them.
        $headerLine = '';
        $handle = @fopen((string)$file['tmp_name'], 'r');
        if ($handle) {
            $headerLine = (string)(stream_get_line($handle, 8192, "\n") ?: '');
            @fclose($handle);
        }
        $headerCols = array_map(static fn ($v) => strtolower(trim((string)$v)), str_getcsv($headerLine, ','));

        if (preg_match('/^\d{8} \d{6};/', trim($headerLine))) {
            // NinjaTrader-native headerless bar export ("20261210 151600;O;H;L;C;V")
            $importer = new SessionBarsImporter(db(), (int)$user['id']);
        } elseif (in_array('bartimeutc', $headerCols, true) && in_array('tradeid', $headerCols, true)) {
            $importer = new TradePackageImporter(db(), (int)$user['id']);
        } elseif (in_array('bartimeutc', $headerCols, true) && in_array('instrument', $headerCols, true)) {
            $importer = new SessionBarsImporter(db(), (int)$user['id']);
        } elseif (in_array('fill time', $headerCols, true) && in_array('status', $headerCols, true) && in_array('filledqty', $headerCols, true)) {
            $importer = new OrdersImporter(db(), (int)$user['id']);
        } else {
            $importer = new NinjaTraderImporter(db(), (int)$user['id']);
        }

        try {
            $summary = $importer->import((string)$file['tmp_name'], (string)$file['name']);
        } catch (\Throwable $e) {
            $this->jsonFail('Import failed: ' . $e->getMessage());
        }

        $passed = PropEvaluation::applyForUser((int)$user['id']);
        $summary['evaluation_passed'] = array_map(
            static fn (array $p): array => [
                'name' => $p['name'],
                'target' => $p['target'],
                'net_pnl' => $p['net_pnl'],
            ],
            $passed
        );

        echo json_encode(['ok' => true] + $summary);
        exit;
    }

    private function jsonFail(string $message): never
    {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $message]);
        exit;
    }
}
