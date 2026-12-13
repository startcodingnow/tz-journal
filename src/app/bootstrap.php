<?php
declare(strict_types=1);

/**
 * Application bootstrap: paths, autoloading, config, error handling, session.
 */

define('APP_PATH', __DIR__);

$storage = getenv('STORAGE_PATH');
if ($storage === false || $storage === '') {
    $storage = realpath(__DIR__ . '/../../storage') ?: dirname(__DIR__, 2) . '/storage';
}
define('STORAGE_PATH', rtrim($storage, '/'));
define('UPLOAD_PATH', STORAGE_PATH . '/uploads');

if (!is_dir(UPLOAD_PATH)) {
    @mkdir(UPLOAD_PATH, 0775, true);
}

date_default_timezone_set('UTC');

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_PATH . '/helpers.php';

if (config('app.debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

session_name('tz_session');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => is_https(),
]);
session_start();

// Session timeout: 1 hour of inactivity ends the session.
define('SESSION_TIMEOUT', 3600);
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
    $_SESSION = [];
    session_destroy();
    session_start();
    $_SESSION['flash'][] = ['type' => 'error', 'msg' => 'Your session expired after 1 hour of inactivity. Please log in again.'];
    session_regenerate_id(true);
}
$_SESSION['last_activity'] = time();
