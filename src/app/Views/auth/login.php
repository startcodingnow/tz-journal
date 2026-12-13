<?php $title = 'Log in'; require __DIR__ . '/../layout/header.php'; ?>
<div class="auth-card">
    <div class="auth-logo"><?= e(config('app.name')) ?></div>
    <h1>Log in</h1>
    <p class="muted">Your trading journal, your numbers.</p>
    <form method="post" action="<?= url('/login') ?>">
        <?= csrf_field() ?>
        <label class="field">
            <span>Email</span>
            <input type="email" name="email" value="<?= e($old_email ?? '') ?>" required autofocus autocomplete="username">
        </label>
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button type="submit" class="btn btn-primary btn-block">Log in</button>
    </form>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
