<?php $title = 'Page not found'; require __DIR__ . '/../layout/header.php'; ?>
<div class="auth-card">
    <div class="auth-logo"><?= e(config('app.name')) ?></div>
    <h1>404</h1>
    <p class="muted">The page you are looking for does not exist.</p>
    <a class="btn btn-primary btn-block" href="<?= url('/') ?>">Back to the dashboard</a>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
