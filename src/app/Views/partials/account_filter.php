<?php
/**
 * Shared multi-account filter dropdown (Dashboard, Calendar, Trades).
 *
 * Expects from the caller:
 *   $accounts   rows from Account::forUser() (id, name, provider, is_active)
 *   $accountSel resolved selection from account_selection()
 *
 * Contract with account_selection(): the "All accounts" option submits the
 * sentinel value 0 = no restriction; individual checkboxes submit ids.
 * The resolved selection is remembered in the session, so it carries over
 * between the pages automatically.
 */
$afSel = array_map('intval', (array)($accountSel ?? []));
$afAccounts = (array)($accounts ?? []);
$afTotal = count($afAccounts);
$afIsAll = !$afSel || count($afSel) === $afTotal;
$afLabel = $afIsAll ? 'All accounts' : (count($afSel) . ' of ' . $afTotal . ' accounts');
$afBadge = $afIsAll ? (string)$afTotal : (string)count($afSel);
$afGroups = [];
foreach ($afAccounts as $a) {
    $afGroups[trim((string)($a['provider'] ?? '')) ?: 'Other'][] = $a;
}
ksort($afGroups);
?>
<div class="field acct-dd-field" style="margin-bottom: 0; min-width: 200px;">
    <span>Accounts <?= info_tip('Pick the accounts to include. The choice is remembered across Dashboard, Calendar and Trades until you change it.', 'below') ?></span>
    <div class="acct-dd">
        <button type="button" class="acct-dd-btn" aria-haspopup="true" aria-expanded="false">
            <span class="acct-dd-label"><?= e($afLabel) ?></span>
            <span class="acct-dd-badge<?= $afIsAll ? '' : ' sel' ?>"><?= (int)$afBadge ?></span>
            <span class="acct-dd-caret" aria-hidden="true">&#9662;</span>
        </button>
        <div class="acct-dd-panel" hidden>
            <input type="search" class="acct-dd-search" placeholder="Filter accounts&hellip;" autocomplete="off">
            <div class="acct-dd-list">
                <label class="acct-check acct-check-all">
                    <input type="checkbox" name="accounts[]" value="0" class="acct-all" autocomplete="off"
                           <?= $afSel ? '' : 'checked' ?>>
                    <span>All accounts</span>
                </label>
                <?php foreach ($afGroups as $afGroup => $afRows): ?>
                    <div class="acct-group"><?= e($afGroup) ?></div>
                    <?php foreach ($afRows as $a): ?>
                        <label class="acct-check<?= (int)($a['is_active'] ?? 1) === 0 ? ' is-archived' : '' ?>"
                               data-search="<?= e(mb_strtolower($a['name'] . ' ' . $afGroup)) ?>">
                            <input type="checkbox" name="accounts[]" value="<?= (int)$a['id'] ?>" class="acct-one" autocomplete="off"
                                   <?= in_array((int)$a['id'], $afSel, true) ? 'checked' : '' ?>>
                            <span><?= e($a['name']) ?><?= (int)($a['is_active'] ?? 1) === 0 ? ' <span class="muted">(archived)</span>' : '' ?></span>
                        </label>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
            <div class="acct-dd-foot muted small" aria-live="polite"></div>
        </div>
    </div>
</div>
