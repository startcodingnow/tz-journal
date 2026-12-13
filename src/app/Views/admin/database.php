<?php
$title = 'Admin · Database';
$u = require_login();
require __DIR__ . '/../layout/header.php';

$fmtBytes = static function ($bytes): string {
    $b = (float)$bytes;
    if ($b >= 1073741824) {
        return number_format($b / 1073741824, 2) . ' GB';
    }
    if ($b >= 1048576) {
        return number_format($b / 1048576, 2) . ' MB';
    }
    if ($b >= 1024) {
        return number_format($b / 1024, 1) . ' KB';
    }
    return (int)$b . ' B';
};
$totalRows = array_sum(array_map(static fn ($t) => (int)$t['rows'], $tables));
?>
<div class="page-head">
    <div class="month-head">
        <h1>Database</h1>
        <a class="btn btn-sm" href="<?= url('/admin') ?>">&lsaquo; Admin</a>
    </div>
    <span class="muted">Storage usage of the journal database &middot; server <?= e($version) ?></span>
</div>

<div class="stat-grid">
    <div class="stat-tile">
        <span class="stat-label">Database size <?= info_tip('Data + index bytes of all tables, as accounted by the storage engine — the number that counts against a hosting quota.') ?></span>
        <span class="stat-value"><?= e($fmtBytes($totalBytes)) ?></span>
        <span class="stat-sub">data + indexes</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Rows (exact)</span>
        <span class="stat-value"><?= number_format($totalRows, 0, '.', ',') ?></span>
        <span class="stat-sub">across <?= count($tables) ?> tables</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Uploads on disk <?= info_tip('Screenshots are stored outside the database — this is their real disk usage.') ?></span>
        <span class="stat-value"><?= e($fmtBytes($uploads['bytes'])) ?></span>
        <span class="stat-sub"><?= (int)$uploads['files'] ?> file<?= (int)$uploads['files'] === 1 ? '' : 's' ?></span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Largest table</span>
        <span class="stat-value" style="font-size: 18px;"><?= e((string)$tables[0]['name']) ?></span>
        <span class="stat-sub"><?= e($fmtBytes(($tables[0]['data_bytes'] ?? 0) + ($tables[0]['index_bytes'] ?? 0))) ?></span>
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>Tables</h2></div>
    <div class="table-scroll">
        <table class="table">
            <thead>
            <tr>
                <th>Table</th><th>Engine</th>
                <th class="num">Rows (exact)</th>
                <th class="num">Data</th><th class="num">Index</th><th class="num">Total</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($tables as $t): ?>
                <tr>
                    <td class="mono"><?= e((string)$t['name']) ?></td>
                    <td class="muted"><?= e((string)$t['engine']) ?></td>
                    <td class="num"><?= number_format((int)$t['rows'], 0, '.', ',') ?></td>
                    <td class="num"><?= e($fmtBytes($t['data_bytes'])) ?></td>
                    <td class="num muted"><?= e($fmtBytes($t['index_bytes'])) ?></td>
                    <td class="num"><strong><?= e($fmtBytes(($t['data_bytes'] ?? 0) + ($t['index_bytes'] ?? 0))) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body muted small" style="padding: 6px 14px 10px;">
        Row counts are exact COUNT(*) values, not engine estimates. Sizes are the
        storage engine's accounting — the figure a hosting provider counts against
        your database quota.
    </div>
</section>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>Market bars per instrument / timeframe</h2></div>
    <div class="table-scroll">
        <table class="table">
            <thead>
            <tr>
                <th>Symbol</th><th>Timeframe</th>
                <th class="num">Bars</th>
                <th>First bar (UTC)</th><th>Last bar (UTC)</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($marketBars as $mb): ?>
                <?php $tf = (int)$mb['tf']; ?>
                <tr>
                    <td class="symbol"><?= e((string)$mb['symbol']) ?></td>
                    <td class="muted"><?= $tf === 1 ? '1 minute' : ($tf === 1440 ? 'daily' : ($tf < 60 ? $tf . ' minutes' : ($tf / 60) . ($tf === 60 ? ' hour' : ' hours'))) ?></td>
                    <td class="num"><?= number_format((int)$mb['rows_n'], 0, '.', ',') ?></td>
                    <td class="mono muted"><?= e((string)$mb['first_bar']) ?></td>
                    <td class="mono muted"><?= e((string)$mb['last_bar']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card" style="margin-bottom: 18px;">
    <div class="card-head"><h2>Per-user data</h2></div>
    <div class="table-scroll">
        <table class="table">
            <thead>
            <tr>
                <th>User</th><th>Role</th>
                <th class="num">Trades</th><th class="num">Fills</th><th class="num">Packages</th>
                <th class="num">Orders</th><th class="num">Payouts/Transfers</th><th class="num">Screenshots</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($perUser as $usr): ?>
                <tr>
                    <td><?= e((string)$usr['name']) ?> <span class="muted small"><?= e((string)$usr['email']) ?></span><?= (int)$usr['is_active'] === 0 ? ' <span class="side side-short">disabled</span>' : '' ?></td>
                    <td class="muted"><?= e((string)$usr['role']) ?></td>
                    <td class="num"><?= number_format((int)$usr['trades'], 0, '.', ',') ?></td>
                    <td class="num"><?= number_format((int)$usr['executions'], 0, '.', ',') ?></td>
                    <td class="num"><?= number_format((int)$usr['packages'], 0, '.', ',') ?></td>
                    <td class="num"><?= number_format((int)$usr['orders'], 0, '.', ',') ?></td>
                    <td class="num"><?= number_format((int)$usr['transfers'], 0, '.', ',') ?></td>
                    <td class="num"><?= number_format((int)$usr['screenshots'], 0, '.', ',') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-head"><h2>Imports by format</h2></div>
    <div class="table-scroll">
        <table class="table">
            <thead>
            <tr>
                <th>Format</th><th class="num">Imports</th><th>Newest (ET)</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($imports as $imp): ?>
                <tr>
                    <td class="mono"><?= e((string)$imp['format_key']) ?></td>
                    <td class="num"><?= number_format((int)$imp['n'], 0, '.', ',') ?></td>
                    <td class="mono muted"><?= $imp['latest'] !== null ? e(ny_time((string)$imp['latest'], 'M j, H:i')) : '&mdash;' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
