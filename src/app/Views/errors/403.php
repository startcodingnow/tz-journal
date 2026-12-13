<?php $title = 'Access denied'; require __DIR__ . '/../layout/header.php'; ?>
<div class="auth-card">
    <div class="auth-logo"><?= e(config('app.name')) ?></div>
    <h1>403</h1>
    <p class="muted">You do not have permission to view this page.</p>
    <a class="btn btn-primary btn-block" href="<?= url('/') ?>">Back to the dashboard</a>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
