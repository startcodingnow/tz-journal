<?php
$title = 'Add member';
$u = require_admin();
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Add member</h1>
    <a class="btn btn-sm" href="<?= url('/admin') ?>">&lsaquo; Back to members</a>
</div>

<?php if ($errors): ?>
    <ul class="error-list" style="margin: 0 0 18px;">
        <?php foreach ($errors as $err): ?>
            <li><?= e($err) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="card">
    <form method="post" action="<?= url('/admin/users') ?>" class="card-body" style="max-width: 480px;">
        <?= csrf_field() ?>
        <label class="field">
            <span>Name</span>
            <input type="text" name="name" required maxlength="100" value="<?= e($old['name']) ?>">
        </label>
        <label class="field">
            <span>Email (used to log in)</span>
            <input type="email" name="email" required maxlength="190" value="<?= e($old['email']) ?>">
        </label>
        <label class="field">
            <span>Password (temporary — user sets their own on first login)</span>
            <input type="password" name="password" required autocomplete="new-password">
        </label>
        <label class="field">
            <span>Confirm password</span>
            <input type="password" name="password_confirm" required autocomplete="new-password">
        </label>
        <?= password_policy_hint() ?>
        <p class="muted small">Members see only their own trades, accounts and stats. They will be required to choose their own password the first time they log in.</p>
        <button type="submit" class="btn btn-primary">Create member</button>
    </form>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
