<?php
$title = $trade ? 'Edit trade' : 'Add trade';
$u = require_login();
require __DIR__ . '/../layout/header.php';
$imported = $trade !== null && $trade['created_from'] === 'import';
?>
<div class="page-head">
    <h1><?= e($title) ?></h1>
    <span class="muted">Times entered in New York (ET) &middot; P&amp;L computed from instrument specs</span>
</div>

<?php if ($errors): ?>
    <ul class="error-list" style="margin: 0 0 18px;">
        <?php foreach ($errors as $err): ?>
            <li><?= e($err) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="card">
    <form method="post" enctype="multipart/form-data"
          action="<?= $trade ? url('/trades/' . (int)$trade['id']) : url('/trades') ?>">
        <?= csrf_field() ?>
        <div class="card-body">
            <div class="form-grid">
                <label class="field">
                    <span>Account</span>
                    <select name="account_id" <?= $imported ? 'disabled' : '' ?>>
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= (int)($old['account_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>>
                                <?= e($a['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field">
                    <span>Instrument</span>
                    <select name="instrument_id" <?= $imported ? 'disabled' : '' ?>>
                        <?php foreach ($instruments as $i): ?>
                            <option value="<?= (int)$i['id'] ?>" <?= (int)($old['instrument_id'] ?? 0) === (int)$i['id'] ? 'selected' : '' ?>>
                                <?= e($i['symbol']) ?> &mdash; <?= e($i['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field">
                    <span>Side</span>
                    <select name="side" <?= $imported ? 'disabled' : '' ?>>
                        <option value="long" <?= ($old['side'] ?? '') === 'long' ? 'selected' : '' ?>>Long</option>
                        <option value="short" <?= ($old['side'] ?? '') === 'short' ? 'selected' : '' ?>>Short</option>
                    </select>
                </label>
                <label class="field">
                    <span>Quantity (contracts)</span>
                    <input type="number" name="quantity" min="1" step="1" value="<?= e($old['quantity'] ?? '1') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
                <label class="field">
                    <span>Entry price</span>
                    <input type="number" name="entry_price" min="0" step="0.01" value="<?= e($old['entry_price'] ?? '') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
                <label class="field">
                    <span>Stop price (optional &mdash; enables R multiple)</span>
                    <input type="number" name="stop_price" min="0" step="0.01" value="<?= e($old['stop_price'] ?? '') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
                <label class="field">
                    <span>Commission (USD, round turn)</span>
                    <input type="number" name="commission" min="0" step="0.01" value="<?= e($old['commission'] ?? '0') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
            </div>

            <div class="form-grid">
                <label class="field">
                    <span>Entry date (ET)</span>
                    <input type="date" name="entry_date" value="<?= e($old['entry_date'] ?? '') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
                <label class="field">
                    <span>Entry time (ET)</span>
                    <input type="time" name="entry_time" value="<?= e($old['entry_time'] ?? '') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
                <label class="field">
                    <span>Exit date (ET) &mdash; empty = open trade</span>
                    <input type="date" name="exit_date" value="<?= e($old['exit_date'] ?? '') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
                <label class="field">
                    <span>Exit time (ET)</span>
                    <input type="time" name="exit_time" value="<?= e($old['exit_time'] ?? '') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
                <label class="field">
                    <span>Exit price &mdash; empty = open trade</span>
                    <input type="number" name="exit_price" min="0" step="0.01" value="<?= e($old['exit_price'] ?? '') ?>" <?= $imported ? 'readonly' : '' ?>>
                </label>
            </div>

            <label class="field">
                <span>Tags (comma separated)</span>
                <input type="text" name="tags" list="tag-suggestions" value="<?= e($old['tags'] ?? '') ?>">
                <datalist id="tag-suggestions">
                    <?php foreach ($tagSuggestions as $tn): ?>
                        <option value="<?= e($tn) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </label>

            <label class="field">
                <span>Notes</span>
                <textarea name="notes" rows="4"><?= e($old['notes'] ?? '') ?></textarea>
            </label>

            <label class="field">
                <span>Screenshots (optional, up to 5 images)</span>
                <input type="file" name="screenshots[]" multiple accept="image/png,image/jpeg,image/gif,image/webp">
            </label>

            <?php if ($imported): ?>
                <p class="muted small">
                    This trade came from an import &mdash; its numbers are computed from the raw executions and stay locked.
                    You can still add notes, tags and screenshots.
                </p>
            <?php endif; ?>

            <div style="display: flex; gap: 10px; margin-top: 8px;">
                <button type="submit" class="btn btn-primary"><?= $trade ? 'Save changes' : 'Add trade' ?></button>
                <a class="btn" href="<?= $trade ? url('/trades/' . (int)$trade['id']) : url('/trades') ?>">Cancel</a>
            </div>
        </div>
    </form>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
