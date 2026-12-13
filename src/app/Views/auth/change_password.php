<?php
$title = 'Set your password';
$u = require_login();
require __DIR__ . '/../layout/header.php';
?>
<div class="auth-card">
    <div class="auth-logo">Set your password</div>
    <h1>Welcome, <?= e($u['name']) ?></h1>
    <p class="muted">Your account was created with a temporary password. Choose your own before continuing.</p>

    <form method="post" action="<?= url('/change-password') ?>">
        <?= csrf_field() ?>
        <label class="field">
            <span>New password</span>
            <input type="password" name="password" required minlength="12" autofocus autocomplete="new-password">
        </label>
        <label class="field">
            <span>Confirm new password</span>
            <input type="password" name="password_confirm" required minlength="12" autocomplete="new-password">
        </label>
        <?= password_policy_hint() ?>
        <button type="submit" class="btn btn-primary btn-block">Set password and continue</button>
    </form>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
