<?php
declare(strict_types=1);

/**
 * PHPStan bootstrap: runtime constants (defined in app/bootstrap.php) and
 * the global helper functions, so static analysis sees the same symbols the
 * app has at runtime. Usage inside the web container:
 *
 *   php -d memory_limit=-1 phpstan.phar analyse \
 *       app/Controllers app/Models app/Services app/Constants.php app/Router.php \
 *       --level=5 --autoload-file=tests/stan_bootstrap.php --no-progress
 */

if (!defined('APP_PATH')) {
    define('APP_PATH', dirname(__DIR__) . '/app');
}
if (!defined('STORAGE_PATH')) {
    define('STORAGE_PATH', dirname(__DIR__, 2) . '/storage');
}
if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', STORAGE_PATH . '/uploads');
}

require APP_PATH . '/support/core.php';
require APP_PATH . '/support/http.php';
require APP_PATH . '/support/auth.php';
require APP_PATH . '/support/csrf.php';
require APP_PATH . '/support/flash.php';
require APP_PATH . '/support/format.php';
require APP_PATH . '/support/dates.php';
require APP_PATH . '/support/validation.php';
