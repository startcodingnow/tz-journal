<?php
$title = 'Projections';
$u = require_login();
require __DIR__ . '/../layout/header.php';

/** @var array<string, mixed> $form */
/** @var array<string, mixed> $results */
/** @var array<string, string> $plans */
/** @var array<int, array<string, mixed>> $instruments */
$form = (array)($form ?? []);
$plans = (array)($plans ?? []);
$instruments = (array)($instruments ?? []);
$defaultInstrumentId = (int)($defaultInstrumentId ?? 0);
$asOf = (string)($asOf ?? '');
$historyStart = (string)($historyStart ?? '2026-12-01');
$realAccounts = (array)($form['real'] ?? []);
$plannedAccounts = (array)($form['planned'] ?? []);
$plannedCounter = (int)($form['planned_counter'] ?? 0);
$end = (string)($form['end'] ?? '2027-12-31');
$riskLimit = (float)($form['risk_limit'] ?? 10.0);
$riskOptions = (array)($riskOptions ?? [5, 10, 15, 20, 25, 30]);
$sampleMode = (string)($form['sample_mode'] ?? 'lead_full');
$sampleFrom = (string)($form['sample_from'] ?? $historyStart);
$leadEarliest = (string)($leadEarliest ?? $historyStart);
$sampleModeLabels = [
    'lead_full' => 'Lead history — full (from ' . $leadEarliest . ')',
    'lead_dec' => 'Lead history — since 1 Dec 2026',
    'active_dec' => 'Active accounts — since 1 Dec 2026 (own history)',
    'lead_custom' => 'Lead history — custom start',
];

$planOptions = static function (string $selected) use ($plans): string {
    $html = '';
    foreach ($plans as $key => $label) {
        $defaultBal = \App\Services\ProjectionEngine::planDefaultBalance($key);
        $html .= '<option value="' . e($key) . '" data-default-balance="' . e(number_format($defaultBal, 2, '.', '')) . '"'
            . ($key === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
};
$instrumentOptions = static function (int $selected) use ($instruments): string {
    $html = '';
    foreach ($instruments as $id => $inst) {
        $html .= '<option value="' . (int)$id . '"' . ((int)$id === $selected ? ' selected' : '') . '>' . e((string)$inst['symbol']) . '</option>';
    }
    return $html;
};
$stepRow = static function (string $prefix, string $stepKey, array $step, int $defaultInstrument, callable $instrumentOptions): void {
    ?>
    <div class="proj-step" data-step-row>
        <label class="field">
            <span>From (ET)</span>
            <input type="date" name="<?= e($prefix) ?>[steps][<?= e($stepKey) ?>][from]"
                   value="<?= e((string)($step['from'] ?? '')) ?>" required>
        </label>
        <label class="field">
            <span>Contracts</span>
            <input type="number" name="<?= e($prefix) ?>[steps][<?= e($stepKey) ?>][contracts]"
                   min="0" max="10000" step="1" value="<?= (int)($step['contracts'] ?? 1) ?>" required>
        </label>
        <label class="field">
            <span>Instrument</span>
            <select name="<?= e($prefix) ?>[steps][<?= e($stepKey) ?>][instrument_id]">
                <?= $instrumentOptions((int)($step['instrument_id'] ?? $defaultInstrument)) ?>
            </select>
        </label>
        <button type="button" class="btn btn-sm proj-remove-step" data-remove-step title="Remove contract step" aria-label="Remove contract step">&times;</button>
    </div>
    <?php
};
?>
<div class="page-head">
    <div class="month-head">
        <h1>Projections</h1>
    </div>
    <span class="muted">Scenario forecast &middot; live + active prop accounts &middot; timeline starts 1 Dec 2026 &middot; USD</span>
</div>

<div class="notice">
    <strong>How this works:</strong> actual results from <strong><?= e($historyStart) ?></strong> through
    <strong><?= e($asOf) ?></strong> are included for real accounts, then the forecast continues forward.
    <strong>Historical sample:</strong> defaults to the full lead-account history (including breached lead
    periods, excluding follower copies and Sim leads), and can be switched below to lead history since
    1 Dec 2026, active accounts with own history, or a custom lead-history start date.
    The projection timeline stays anchored at 1 Dec 2026. Real accounts appear automatically; future
    planned accounts can be added below.
</div>

<form method="post" action="<?= url('/projections') ?>" id="projectionForm"
      data-preview-url="<?= e(url('/projections/preview')) ?>"
      data-default-instrument="<?= (int)$defaultInstrumentId ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="planned_counter" value="<?= (int)$plannedCounter ?>">

    <section class="card" style="margin-bottom: 18px;">
        <div class="card-head">
            <h2>Scenario controls</h2>
            <span class="muted small" id="projectionStatus" aria-live="polite">Changes recalculate automatically</span>
        </div>
        <div class="card-body">
            <div class="toolbar" style="margin-bottom: 4px;">
                <label class="field" style="max-width: 180px;">
                    <span>Projection end</span>
                    <input type="date" name="end" value="<?= e($end) ?>" min="<?= e($asOf) ?>">
                </label>
                <label class="field" style="max-width: 320px;">
                    <span>Historical sample <?= info_tip('Lead-history modes use only the lead account effective on each date from the Accounts lead timeline (includes breached lead accounts, excludes followers and Sim leads). Active accounts mode uses each active account\'s own Dec 2026+ trades, matching the earlier model.', 'below') ?></span>
                    <select name="sample_mode">
                        <?php foreach ($sampleModeLabels as $smKey => $smLabel): ?>
                            <option value="<?= e((string)$smKey) ?>" <?= $sampleMode === (string)$smKey ? 'selected' : '' ?>><?= e((string)$smLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field" style="max-width: 180px;">
                    <span>Custom sample start <?= info_tip('Used only when Historical sample = Lead history — custom start. Cannot be earlier than the first lead-history entry.', 'below') ?></span>
                    <input type="date" name="sample_from" value="<?= e($sampleFrom) ?>" min="<?= e($leadEarliest) ?>" max="<?= e($asOf) ?>">
                </label>
                <label class="field" style="max-width: 210px;">
                    <span>Max breach risk <?= info_tip('Contract size advisor risk cap: maximum modelled probability of hitting the MLL before reaching the payout goal. The advisor recommends the fastest contract size within this limit.', 'below') ?></span>
                    <select name="risk_limit">
                        <?php foreach ($riskOptions as $ro): ?>
                            <?php $rv = (float)$ro; ?>
                            <option value="<?= e(rtrim(rtrim(number_format($rv, 2, '.', ''), '0'), '.')) ?>" <?= abs($rv - $riskLimit) < 0.001 ? 'selected' : '' ?>><?= e(rtrim(rtrim(number_format($rv, 1, '.', ''), '0'), '.')) ?>%</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <span class="muted small" style="max-width: 540px; align-self: center;">
                    Contract/instrument changes are effective-dated: add a step when you change size or instrument for an account.
                    Contracts are per trade/position for that account. Set contracts to 0 to pause an account.
                </span>
            </div>
        </div>
    </section>

    <div class="band-label">Active accounts</div>
    <?php if (!$realAccounts): ?>
        <section class="card" style="margin-bottom: 18px;">
            <div class="empty" style="margin: 0; border: 0;">No active non-sim accounts found.</div>
        </section>
    <?php endif; ?>
    <div class="projection-config-grid">
        <?php foreach ($realAccounts as $a): ?>
            <?php $prefix = 'real[' . (int)$a['id'] . ']'; ?>
            <section class="card projection-config-card" data-proj-account>
                <div class="card-head projection-config-head">
                    <div>
                        <h2><?= e((string)$a['name']) ?></h2>
                        <div class="muted small">
                            <?= e((string)$a['provider']) ?>
                            <?php if ((string)$a['account_type'] !== ''): ?> &middot; <?= e((string)$a['account_type']) ?><?php endif; ?>
                            &middot; active since <?= e((string)$a['start_date']) ?>
                            &middot; <?= (int)$a['history_days'] ?> trade day<?= (int)$a['history_days'] === 1 ? '' : 's' ?> in sample
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="toolbar projection-config-fields">
                        <label class="field">
                            <span>Plan / rules</span>
                            <select name="<?= e($prefix) ?>[plan]">
                                <?= $planOptions((string)$a['plan']) ?>
                            </select>
                        </label>
                        <label class="field">
                            <span>Current balance (as of <?= e($asOf) ?>)</span>
                            <input type="number" name="<?= e($prefix) ?>[anchor_balance]" step="0.01"
                                   value="<?= e(number_format((float)$a['anchor_balance'], 2, '.', '')) ?>">
                        </label>
                    </div>
                    <div class="proj-steps-head">
                        <span class="muted small">Contract &amp; instrument schedule</span>
                        <button type="button" class="btn btn-sm" data-add-step="<?= e($prefix) ?>"
                                data-default-date="<?= e($asOf) ?>">+ Add step</button>
                    </div>
                    <div class="proj-steps" data-steps>
                        <?php foreach ((array)$a['steps'] as $idx => $step): ?>
                            <?php $stepRow($prefix, (string)$idx, (array)$step, $defaultInstrumentId, $instrumentOptions); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

    <div class="band-label" style="margin-top: 22px;">Planned accounts</div>
    <div class="projection-config-grid" id="plannedAccountsList">
        <?php foreach ($plannedAccounts as $p): ?>
            <?php $pkey = (string)$p['key']; $prefix = 'planned[' . $pkey . ']'; ?>
            <section class="card projection-config-card" data-proj-account data-planned-card data-planned-key="<?= e($pkey) ?>">
                <div class="card-head projection-config-head">
                    <h2><?= e((string)$p['name']) ?> <span class="chip chip-planned">planned</span></h2>
                    <button type="button" class="btn btn-sm btn-danger" data-remove-planned>Remove</button>
                </div>
                <div class="card-body">
                    <div class="toolbar projection-config-fields">
                        <label class="field">
                            <span>Name</span>
                            <input type="text" name="<?= e($prefix) ?>[name]" value="<?= e((string)$p['name']) ?>" maxlength="100" required>
                        </label>
                        <label class="field">
                            <span>Provider</span>
                            <input type="text" name="<?= e($prefix) ?>[provider]" value="<?= e((string)$p['provider']) ?>" maxlength="50">
                        </label>
                    </div>
                    <div class="toolbar projection-config-fields">
                        <label class="field">
                            <span>Plan / rules</span>
                            <select name="<?= e($prefix) ?>[plan]">
                                <?= $planOptions((string)$p['plan']) ?>
                            </select>
                        </label>
                        <label class="field">
                            <span>Start date</span>
                            <input type="date" name="<?= e($prefix) ?>[start_date]" value="<?= e((string)$p['start_date']) ?>"
                                   min="<?= e($historyStart) ?>" data-planned-start>
                        </label>
                        <label class="field">
                            <span>Starting balance</span>
                            <input type="number" name="<?= e($prefix) ?>[start_balance]" step="0.01" min="0"
                                   value="<?= e(number_format((float)$p['start_balance'], 2, '.', '')) ?>">
                        </label>
                    </div>
                    <div class="proj-steps-head">
                        <span class="muted small">Contract &amp; instrument schedule</span>
                        <button type="button" class="btn btn-sm" data-add-step="<?= e($prefix) ?>"
                                data-default-date="<?= e((string)$p['start_date']) ?>">+ Add step</button>
                    </div>
                    <div class="proj-steps" data-steps>
                        <?php foreach ((array)$p['steps'] as $idx => $step): ?>
                            <?php $stepRow($prefix, (string)$idx, (array)$step, $defaultInstrumentId, $instrumentOptions); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
    <div style="margin: 14px 0 20px;">
        <button type="button" class="btn" id="addPlannedAccount">+ Add planned account</button>
        <span class="muted small" style="margin-left: 8px;">Planned accounts are scenario-only and do not affect Accounts or Trades.</span>
    </div>

    <div class="card-actions" style="margin-bottom: 20px;">
        <button type="submit" name="action" value="save" class="btn btn-primary">Run projection</button>
        <button type="submit" name="action" value="reset" class="btn" data-no-preview>Reset scenario</button>
        <span class="muted small">Projection recalculation also runs automatically when fields change.</span>
    </div>
</form>

<div id="projectionResults">
    <?php require __DIR__ . '/_results.php'; ?>
</div>

<template id="projStepTemplate">
    <div class="proj-step" data-step-row>
        <label class="field">
            <span>From (ET)</span>
            <input type="date" name="__PREFIX__[steps][__STEP__][from]" required>
        </label>
        <label class="field">
            <span>Contracts</span>
            <input type="number" name="__PREFIX__[steps][__STEP__][contracts]" min="0" max="10000" step="1" value="1" required>
        </label>
        <label class="field">
            <span>Instrument</span>
            <select name="__PREFIX__[steps][__STEP__][instrument_id]">
                <?= $instrumentOptions($defaultInstrumentId) ?>
            </select>
        </label>
        <button type="button" class="btn btn-sm proj-remove-step" data-remove-step title="Remove contract step" aria-label="Remove contract step">&times;</button>
    </div>
</template>

<template id="projPlannedTemplate">
    <section class="card projection-config-card" data-proj-account data-planned-card>
        <div class="card-head projection-config-head">
            <h2>New planned account <span class="chip chip-planned">planned</span></h2>
            <button type="button" class="btn btn-sm btn-danger" data-remove-planned>Remove</button>
        </div>
        <div class="card-body">
            <div class="toolbar projection-config-fields">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="planned[__PKEY__][name]" value="Planned account" maxlength="100" required>
                </label>
                <label class="field">
                    <span>Provider</span>
                    <input type="text" name="planned[__PKEY__][provider]" value="Lucid" maxlength="50">
                </label>
            </div>
            <div class="toolbar projection-config-fields">
                <label class="field">
                    <span>Plan / rules</span>
                    <select name="planned[__PKEY__][plan]">
                        <?= $planOptions('lucidflex_50k_eval') ?>
                    </select>
                </label>
                <label class="field">
                    <span>Start date</span>
                    <input type="date" name="planned[__PKEY__][start_date]" value="<?= e($asOf) ?>"
                           min="<?= e($historyStart) ?>" data-planned-start>
                </label>
                <label class="field">
                    <span>Starting balance</span>
                    <input type="number" name="planned[__PKEY__][start_balance]" step="0.01" min="0"
                           value="<?= e(number_format(\App\Services\ProjectionEngine::planDefaultBalance('lucidflex_50k_eval'), 2, '.', '')) ?>">
                </label>
            </div>
            <div class="proj-steps-head">
                <span class="muted small">Contract &amp; instrument schedule</span>
                <button type="button" class="btn btn-sm" data-add-step="planned[__PKEY__]"
                        data-default-date="<?= e($asOf) ?>">+ Add step</button>
            </div>
            <div class="proj-steps" data-steps></div>
        </div>
    </section>
</template>

<?php require __DIR__ . '/../layout/footer.php'; ?>
