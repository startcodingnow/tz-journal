<?php
declare(strict_types=1);

/**
 * Tiny vanilla test harness — no Composer, no PHPUnit, honoring the app's
 * deploy-anywhere philosophy. Run inside the web container:
 *
 *     docker exec tz-web php /var/www/html/tests/run.php
 *
 * Discovers case files in tests/cases/, each registering tests via
 * test('name', fn). Exit code 1 on any failure.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('APP_PATH', dirname(__DIR__) . '/app');

// App autoloader only — no session/DB bootstrap side effects in tests.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/assert.php';

/** @var array<int, array{name: string, fn: Closure}> */
$GLOBALS['tests'] = [];

function test(string $name, Closure $fn): void
{
    $GLOBALS['tests'][] = ['name' => $name, 'fn' => $fn];
}

// Discover case files.
$cases = glob(__DIR__ . '/cases/*_test.php');
sort($cases);
foreach ($cases as $case) {
    require $case;
}

$pass = 0;
$fail = 0;
foreach ($GLOBALS['tests'] as $t) {
    try {
        ($t['fn'])();
        $pass++;
        echo "  ok  {$t['name']}\n";
    } catch (Throwable $e) {
        $fail++;
        echo "FAIL  {$t['name']}\n      " . $e->getMessage() . "\n      at " . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

echo "\n" . $pass . " passed, " . $fail . " failed, " . count($GLOBALS['tests']) . " total\n";
exit($fail > 0 ? 1 : 0);
