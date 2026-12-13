<?php
declare(strict_types=1);

/** @return array<string,mixed>|null */
function auth(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = db()->prepare('SELECT id, name, email, role, must_change_password FROM users WHERE id = ? AND is_active = 1');
            $stmt->execute([(int)$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
            if ($user) {
                $user['id'] = (int)$user['id'];
            }
        }
    }
    return $user;
}

function require_login(): array
{
    $user = auth();
    if (!$user) {
        redirect('/login');
    }
    // First login with a temp password: force the user to set their own.
    if ((int)$user['must_change_password'] === 1) {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if ($path !== '/change-password') {
            redirect('/change-password');
        }
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        view('errors/403', [], 403);
    }
    return $user;
}

/* ---------- Formatting ---------- */

/** Render a UTC datetime string in New York time. */
