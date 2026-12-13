<?php $title = 'Install'; require __DIR__ . '/../layout/header.php'; ?>
<div class="auth-card">
    <div class="auth-logo"><?= e(config('app.name')) ?></div>
    <h1>Install</h1>

    <?php if (!empty($installed)): ?>
        <p class="muted">The journal is already installed.</p>
        <a class="btn btn-primary btn-block" href="<?= url('/login') ?>">Go to login</a>
    <?php else: ?>
        <ul class="checks">
            <?php foreach ($checks as $label => $ok): ?>
                <li class="<?= $ok ? 'check-ok' : 'check-fail' ?>">
                    <span class="check-mark"><?= $ok ? '&#10003;' : '&#10007;' ?></span><?= e($label) ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if (!in_array(false, $checks, true)): ?>
            <form method="post" action="<?= url('/install') ?>">
                <?= csrf_field() ?>
                <label class="field">
                    <span>Your name</span>
                    <input type="text" name="name" required maxlength="100" value="<?= e($old['name'] ?? '') ?>">
                </label>
                <label class="field">
                    <span>Email (used to log in)</span>
                    <input type="email" name="email" required maxlength="190" value="<?= e($old['email'] ?? '') ?>">
                </label>
                <label class="field">
                    <span>Password (min. 8 characters)</span>
                    <input type="password" name="password" required minlength="8" autocomplete="new-password">
                </label>
                <label class="field">
                    <span>Confirm password</span>
                    <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
                </label>
                <p class="muted small">The first account becomes the group admin. Additional members are added later from the admin area.</p>
                <button type="submit" class="btn btn-primary btn-block">Create tables &amp; admin account</button>
            </form>
        <?php else: ?>
            <p class="muted">Fix the failing checks and reload this page.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
