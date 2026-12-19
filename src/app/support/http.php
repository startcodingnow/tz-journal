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
 * Parse the multi-account selection from GET: `accounts[]` (checkbox list)
 * with a legacy single `account_id` fallback. Values are validated against
 * the caller's allowed ids. Empty result = all accounts.
 *
 * @param array<int, mixed> $allowedIds account ids the user may select
 * @return array<int, int> selected ids (empty = no restriction)
 */
function account_selection(array $allowedIds): array
{
    $sel = array_map('intval', (array)($_GET['accounts'] ?? []));
    if (!$sel && isset($_GET['account_id'])) {
        $legacy = (int)$_GET['account_id'];
        if ($legacy > 0) {
            $sel = [$legacy];
        }
    }
    $allowed = array_map('intval', $allowedIds);
    return array_values(array_unique(array_intersect($sel, $allowed)));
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
