<?php
declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string)($_POST['_csrf'] ?? '');
    if ($token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
        // 403 instead of 419: some Apache/PHP stacks coerce non-standard
        // status codes (419) into a 500, 403 is universally honored.
        http_response_code(403);
        exit('Invalid or expired form token. Go back and try again.');
    }
}

/* ---------- Flash messages ---------- */
