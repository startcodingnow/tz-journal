<?php
declare(strict_types=1);

function config(string $path, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require APP_PATH . '/config.php';
    }
    $value = $cfg;
    foreach (explode('.', $path) as $key) {
        if (!is_array($value) || !array_key_exists($key, $value)) {
            return $default;
        }
        $value = $value[$key];
    }
    return $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['name']),
            $c['user'],
            $c['pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}

function is_installed(): bool
{
    static $installed = null;
    if ($installed === null) {
        try {
            $stmt = db()->query('SELECT COUNT(*) AS c FROM users');
            $installed = $stmt !== false && (int)$stmt->fetch()['c'] > 0;
        } catch (Throwable) {
            $installed = false;
        }
    }
    return $installed;
}

function is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

/* ---------- CSRF ---------- */
