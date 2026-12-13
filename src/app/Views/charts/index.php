<?php
$title = 'Trade charts';
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <div class="month-head">
        <h1>Trade charts</h1>
        <span class="muted"><?= (int)$packageCount ?> package<?= (int)$packageCount === 1 ? '' : 's' ?> &middot;
            <?= (int)$tradeCount ?> journal trade<?= (int)$tradeCount === 1 ? '' : 's' ?> &middot; times in ET</span>
    </div>
    <form method="get" action="<?= url('/charts') ?>" class="toolbar" style="margin: 0;">
        <label class="field" style="margin-bottom: 0; min-width: 130px;">
            <span>From (ET)</span>
            <input type="date" name="from" value="<?= e($from) ?>">
        </label>
        <label class="field" style="margin-bottom: 0; min-width: 130px;">
            <span>To (ET)</span>
            <input type="date" name="to" value="<?= e($to) ?>">
        </label>
        <button type="submit" class="btn btn-primary" style="height: 37px;">Apply</button>
        <?php if ($filtered): ?>
            <a class="btn" href="<?= url('/charts') ?>" style="height: 37px;">Clear</a>
        <?php endif; ?>
    </form>
</div>
<?php if (!$filtered): ?>
<div class="notice">
    Showing the last 30 days &mdash; set a From/To range for older history.
    Journal trades without an imported package are charted from the shared
    session-bar history; matching packages take precedence (richer event data).
</div>
<?php endif; ?>

<?php if ($rows): ?>
    <?php
    $lastDay = null;
    $openCard = false;
    foreach ($rows as $r):
        $isPkg = $r['kind'] === 'package';
        $timeUtc = $isPkg ? $r['p']['first_event_utc'] : $r['t']['entry_at'];
        $endUtc = $isPkg ? $r['p']['last_event_utc'] : $r['t']['exit_at'];
        $day = ny_time($timeUtc, 'l, M j Y');
        if ($day !== $lastDay):
            if ($openCard): ?>
                </tbody>
            </table>
        </div>
    </section>
            <?php endif; ?>
    <div class="band-label"><?= e($day) ?></div>
    <section class="card" style="margin-bottom: 18px;">
        <div class="table-scroll">
            <table class="table">
                <thead>
                <tr>
                    <th>Time (ET)</th><th>Trade</th><th>Symbol</th><th>Account</th><th>Context</th><th class="num">Net P&amp;L</th>
                </tr>
                </thead>
                <tbody>
            <?php
            $lastDay = $day;
            $openCard = true;
        endif; ?>
                <tr>
                    <?php if ($isPkg): ?>
                        <td>
                            <a href="<?= url('/charts/' . (int)$r['p']['id']) ?>" style="color: inherit;">
                                <?= e(ny_time($timeUtc, 'H:i:s')) ?> &ndash; <?= e(ny_time($endUtc, 'H:i:s')) ?>
                            </a>
                        </td>
                        <td class="mono muted"><?= e($r['p']['trade_id_label']) ?></td>
                        <td class="symbol"><?= e($r['p']['symbol']) ?></td>
                        <td class="muted"><?= e($r['p']['account_name']) ?></td>
                        <td class="muted small"><span class="chip">package</span> <?= (int)$r['p']['events_count'] ?> events &middot; <?= (int)$r['p']['bars_count'] ?> bars</td>
                        <td class="num <?= pnl_class((float)$r['p']['net_pnl']) ?>"><?= fmt_money($r['p']['net_pnl']) ?></td>
                    <?php else:
                        $t = $r['t']; ?>
                        <td>
                            <a href="<?= url('/charts/trade/' . (int)$t['id']) ?>" style="color: inherit;">
                                <?= e(ny_time($timeUtc, 'H:i:s')) ?> &ndash; <?= e(ny_time($endUtc, 'H:i:s')) ?>
                            </a>
                        </td>
                        <td class="mono muted"><?= e($t['side']) ?> <?= (int)$t['quantity'] ?><?= $t['created_from'] === 'manual' ? ' <span class="chip">manual</span>' : '' ?></td>
                        <td class="symbol"><?= e($t['symbol']) ?></td>
                        <td class="muted"><?= e($t['account_name']) ?></td>
                        <td class="muted small">market data</td>
                        <td class="num <?= pnl_class((float)$t['net_pnl']) ?>"><?= fmt_money($t['net_pnl']) ?></td>
                    <?php endif; ?>
                </tr>
        <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <section class="card">
        <div class="empty" style="margin: 0; border: 0;">
            <strong>No charted trades in this range.</strong><br>
            Import NinjaTrader trade packages or session bars, or widen the date range —
            every journal trade with market data can be charted.
        </div>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
