<?php
/** @var array<string,mixed>|null $u */
$u = auth();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= asset_url('assets/css/app.css') ?>">
</head>
<body>
<?php if ($u): ?>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= url('/') ?>"><?= e(config('app.name')) ?></a>
        <nav class="nav">
            <?php
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
            if ($base !== '' && str_starts_with($path, $base)) {
                $path = substr($path, strlen($base));
            }
            $path = $path ?: '/';
            $links = ['/' => 'Dashboard', '/calendar' => 'Calendar', '/insights' => 'Insights', '/review' => 'Review', '/projections' => 'Projections', '/charts' => 'Charts', '/trades' => 'Trades', '/import' => 'Import', '/accounts' => 'Accounts', '/export' => 'Export'];
            if ($u['role'] === 'admin') {
                $links['/admin'] = 'Admin';
            }
            foreach ($links as $href => $label):
                $active = $href === '/' ? ($path === '/') : str_starts_with($path, $href);
                ?>
                <a class="nav-link<?= $active ? ' active' : '' ?>" href="<?= url($href) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="topbar-right">
            <span class="user-chip"><?= e($u['name']) ?><?php if ($u['role'] === 'admin'): ?><span class="badge">admin</span><?php endif; ?></span>
            <form method="post" action="<?= url('/logout') ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm">Log out</button>
            </form>
        </div>
    </div>
</header>
<?php endif; ?>
<?php $flashes = take_flashes(); ?>
<?php if ($flashes): ?>
    <div class="flash-stack<?= $u ? '' : ' flash-stack-standalone' ?>">
        <?php foreach ($flashes as $f): ?>
            <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<main class="<?= $u ? 'container' : 'auth-wrap' ?>">
