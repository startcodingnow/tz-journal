<?php
$leadHistory = (array)($leadHistory ?? []);
$historyDesc = array_reverse($leadHistory);
$accounts = (array)($accounts ?? []);
$currentLead = $currentLead ?? null;
$todayEt = (string)($todayEt ?? '');
?>
<section class="card" id="lead-history" style="margin-bottom: 18px;">
    <div class="card-head">
        <h2>Lead account history</h2>
        <?php if ($currentLead): ?>
            <span class="muted small">Current lead: <span class="chip chip-lead"><?= e((string)$currentLead['account_name']) ?></span></span>
        <?php else: ?>
            <span class="muted small">No lead account recorded yet</span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <p class="muted small" style="margin-top: 0;">
            Used by <a href="<?= url('/review') ?>">Trade Review</a> so follower accounts do not double-count copied trades.
            Each entry takes effect on its ET date and lasts until the next entry; the latest entry is the current lead.
            Add a new entry to change the lead, or add/edit historical entries to reconstruct earlier lead accounts.
        </p>

        <?php if ($historyDesc): ?>
            <div class="lead-history-list">
                <?php foreach ($historyDesc as $h): ?>
                    <?php $isCurrent = ($h['effective_to'] ?? null) === null; ?>
                    <div class="lead-history-item<?= $isCurrent ? ' is-current' : '' ?>">
                        <div class="lead-history-main">
                            <span class="lead-history-dates mono small">
                                <?= e((string)$h['effective_from']) ?> &rarr; <?= $isCurrent ? 'current' : e((string)$h['effective_to']) ?>
                            </span>
                            <span class="lead-history-account">
                                <?= e((string)$h['account_name']) ?>
                                <span class="muted small">&middot; <?= e((string)$h['provider']) ?><?= (int)$h['is_active'] === 0 ? ' &middot; archived' : '' ?></span>
                            </span>
                            <?php if ($isCurrent): ?><span class="chip chip-lead">current</span><?php endif; ?>
                            <?php if ((string)($h['note'] ?? '') !== ''): ?>
                                <span class="muted small"><?= e((string)$h['note']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="lead-history-actions">
                            <details class="lead-history-edit">
                                <summary class="btn btn-sm">Edit</summary>
                                <form method="post" action="<?= url('/accounts/lead-history/' . (int)$h['id']) ?>" class="toolbar" style="margin-top: 8px;">
                                    <?= csrf_field() ?>
                                    <label class="field">
                                        <span>Account</span>
                                        <select name="account_id" required>
                                            <?php foreach ($accounts as $a): ?>
                                                <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === (int)$h['account_id'] ? 'selected' : '' ?>>
                                                    <?= e((string)$a['name']) ?> — <?= e((string)$a['provider']) ?><?= (int)$a['is_active'] === 0 ? ' (archived)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="field" style="max-width: 160px;">
                                        <span>Effective from (ET)</span>
                                        <input type="date" name="effective_from" value="<?= e((string)$h['effective_from']) ?>" max="<?= e($todayEt) ?>" required>
                                    </label>
                                    <label class="field" style="flex: 1; min-width: 160px; max-width: none;">
                                        <span>Note (optional)</span>
                                        <input type="text" name="note" value="<?= e((string)($h['note'] ?? '')) ?>" maxlength="255">
                                    </label>
                                    <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                </form>
                            </details>
                            <form method="post" action="<?= url('/accounts/lead-history/' . (int)$h['id'] . '/delete') ?>"
                                  onsubmit="return confirm('Remove this lead-account history entry?')">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm">Delete</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty" style="margin: 0 0 14px; border: 0;">
                <strong>No lead account history yet.</strong><br>
                Add the first period below — usually today for your current lead account.
            </div>
        <?php endif; ?>

        <form method="post" action="<?= url('/accounts/lead-history') ?>" class="toolbar" style="margin-top: 16px;">
            <?= csrf_field() ?>
            <label class="field">
                <span>Lead account</span>
                <select name="account_id" required>
                    <option value="">Choose an account…</option>
                    <?php foreach ($accounts as $a): ?>
                        <option value="<?= (int)$a['id'] ?>">
                            <?= e((string)$a['name']) ?> — <?= e((string)$a['provider']) ?><?= (int)$a['is_active'] === 0 ? ' (archived)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field" style="max-width: 170px;">
                <span>Effective from (ET)</span>
                <input type="date" name="effective_from" value="<?= e($todayEt) ?>" max="<?= e($todayEt) ?>" required>
            </label>
            <label class="field" style="flex: 1; min-width: 180px; max-width: none;">
                <span>Note (optional)</span>
                <input type="text" name="note" maxlength="255" placeholder="e.g. switched from previous lead">
            </label>
            <button type="submit" class="btn btn-primary">Add lead period</button>
        </form>
        <p class="muted small" style="margin: 8px 0 0;">
            To change the lead account today, add a new entry dated today — the previous period automatically ends yesterday.
        </p>
    </div>
</section>
