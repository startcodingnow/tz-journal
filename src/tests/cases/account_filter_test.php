<?php
declare(strict_types=1);

/**
 * Contract tests for the shared multi-account selection
 * (account_selection() in app/support/http.php).
 *
 * Resolution contract:
 *   - explicit GET accounts[] wins and is remembered in the session
 *   - the sentinel value 0 = "All accounts" (clears the remembered list)
 *   - plain navigation falls back to the remembered session selection
 *   - every id is re-validated against the caller's allowed ids
 */

require_once APP_PATH . '/support/http.php';

test('account selection: no GET and no session = all accounts', function () {
    $_GET = [];
    $_SESSION = [];
    expect_eq(account_selection([1, 2, 3]), [], 'empty result means no restriction');
});

test('account selection: explicit GET list is validated and remembered', function () {
    $_GET = ['accounts' => ['1', '2']];
    $_SESSION = [];
    expect_eq(account_selection([1, 2, 3]), [1, 2], 'ids kept as ints');
    expect_eq($_SESSION['account_filter'], [1, 2], 'explicit selection is remembered');
});

test('account selection: ids outside the allowed set are dropped', function () {
    $_GET = ['accounts' => ['2', '99']];
    $_SESSION = [];
    expect_eq(account_selection([1, 2, 3]), [2], 'only allowed ids survive');
});

test('account selection: sentinel 0 = all accounts, list forgotten', function () {
    $_GET = ['accounts' => ['0']];
    $_SESSION = ['account_filter' => [1, 2]];
    expect_eq(account_selection([1, 2, 3]), [], 'sentinel selects everything');
    expect_eq($_SESSION['account_filter'], [], 'remembered list is cleared');
});

test('account selection: plain navigation falls back to the remembered list', function () {
    $_GET = [];
    $_SESSION = ['account_filter' => [2, 3]];
    expect_eq(account_selection([1, 2, 3]), [2, 3], 'session selection carries over between pages');
});

test('account selection: remembered ids are re-validated (stale id dropped)', function () {
    $_GET = [];
    $_SESSION = ['account_filter' => [2, 99]];
    expect_eq(account_selection([1, 2, 3]), [2], 'deleted/archived ids never leak into a query');
});

test('account selection: explicit submission overrides the remembered list', function () {
    $_GET = ['accounts' => ['3']];
    $_SESSION = ['account_filter' => [1, 2]];
    expect_eq(account_selection([1, 2, 3]), [3], 'the last explicit choice wins');
    expect_eq($_SESSION['account_filter'], [3], 'and replaces the remembered list');
});

test('account selection: legacy single account_id still honored and remembered', function () {
    $_GET = ['account_id' => '1'];
    $_SESSION = [];
    expect_eq(account_selection([1, 2, 3]), [1], 'old links keep working');
    expect_eq($_SESSION['account_filter'], [1], 'legacy choice is remembered too');
});

test('account selection: empty explicit list (only invalid ids) = all, not remembered subset', function () {
    $_GET = ['accounts' => ['99']];
    $_SESSION = ['account_filter' => [1]];
    expect_eq(account_selection([1, 2, 3]), [], 'invalid-only submission selects everything');
    expect_eq($_SESSION['account_filter'], [], 'and is stored as all');
});
