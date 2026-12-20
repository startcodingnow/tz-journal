<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = '/'): string
{
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $base . '/' . ltrim($path, '/');
}

/**
 * Versioned asset URL for cache-busting: appends ?v=<file mtime> so browsers
 * fetch a fresh copy immediately after every deploy. Needed because Hostinger
 * serves static assets with `cache-control: max-age=604800` — without the
 * version param, a synced CSS/JS change would stay invisible for up to 7 days
 * unless the user hard-refreshes. rsync preserves mtimes (-t), so the version
 * only changes when a file actually changes. Falls back to the plain URL when
 * the mtime is unavailable.
 */
function asset_url(string $path): string
{
    $file = dirname(__DIR__, 2) . '/public/' . ltrim($path, '/');
    $v = @filemtime($file);
    return url($path) . ($v !== false ? '?v=' . $v : '');
}

/**
 * Multi-account selection shared by Dashboard, Calendar and Trades.
 *
 * Resolution order:
 *   1. Explicit GET `accounts[]` (the filter forms and drill-down links).
 *      The sentinel value 0 is the "All accounts" option — it selects
 *      everything and forgets the remembered list. A positive-id list is
 *      validated against the caller's allowed ids.
 *   2. Legacy single `account_id` (old links), also remembered.
 *   3. The selection remembered in the PHP session — this keeps the choice
 *      in sync across the three pages without re-selecting.
 *
 * Every id is re-validated against the allowed ids on every request, so a
 * remembered id that was archived/deleted never leaks into a query.
 * Empty result = all accounts (no restriction).
 *
 * @param array<int, mixed> $allowedIds account ids the user may select
 * @return array<int, int> selected ids (empty = no restriction)
 */
function account_selection(array $allowedIds): array
{
    $allowed = array_values(array_unique(array_map('intval', $allowedIds)));

    $sel = array_map('intval', (array)($_GET['accounts'] ?? []));
    $explicit = isset($_GET['accounts']) || isset($_GET['account_id']);
    if (in_array(0, $sel, true)) {
        $sel = []; // "All accounts" sentinel — explicit all, forget the list
    }
    if (!$sel && isset($_GET['account_id'])) {
        $legacy = (int)$_GET['account_id'];
        if ($legacy > 0) {
            $sel = [$legacy];
        }
    }
    $sel = array_values(array_unique(array_intersect($sel, $allowed)));

    if ($explicit) {
        // An explicit submission on any page becomes the shared selection.
        $_SESSION['account_filter'] = $sel;
    } else {
        // Plain navigation: fall back to the remembered selection.
        $remembered = array_map('intval', (array)($_SESSION['account_filter'] ?? []));
        $sel = array_values(array_unique(array_intersect($remembered, $allowed)));
    }
    return $sel;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function view(string $template, array $data = [], int $status = 200): never
{
    http_response_code($status);
    extract($data, EXTR_SKIP);
    require APP_PATH . '/Views/' . $template . '.php';
    exit;
}
