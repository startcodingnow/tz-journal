<?php
declare(strict_types=1);

/**
 * Strict ET date validation and DST-safe day-boundary contract tests.
 */

require_once APP_PATH . '/support/dates.php';

test('valid_ymd accepts real dates including leap day', function () {
    expect_true(valid_ymd('2026-12-24'), 'ordinary date');
    expect_true(valid_ymd('2024-02-29'), 'leap day');
});

test('valid_ymd rejects impossible, short and padded forms', function () {
    expect_false(valid_ymd('2026-02-29'), 'non-leap Feb 29');
    expect_false(valid_ymd('2026-13-01'), 'month 13');
    expect_false(valid_ymd('2026-7-4'), 'non-padded month');
    expect_false(valid_ymd('2026-07-04x'), 'trailing junk');
    expect_false(valid_ymd(''), 'empty');
});

test('et_day_bounds_utc converts ET day to UTC in winter', function () {
    $b = et_day_bounds_utc('2026-01-15');
    expect_true($b !== null, 'valid date gives bounds');
    expect_eq($b[0], '2026-01-15 05:00:00', 'EST midnight = 05:00 UTC');
    expect_eq($b[1], '2026-01-16 04:59:59', 'EST 23:59:59 = 04:59:59 next day');
});

test('et_day_bounds_utc is DST-safe on the spring-forward day', function () {
    $b = et_day_bounds_utc('2026-03-08');
    expect_true($b !== null, 'valid date gives bounds');
    expect_eq($b[0], '2026-03-08 05:00:00', 'day starts EST (UTC-5)');
    expect_eq($b[1], '2026-03-09 03:59:59', 'day ends EDT (UTC-4)');
});

test('et_day_bounds_utc rejects impossible dates', function () {
    expect_null(et_day_bounds_utc('2026-02-30'), 'impossible date returns null');
});

test('valid_utc_datetime rejects impossible calendar and clock values', function () {
    expect_true(valid_utc_datetime('2026-12-24 13:30:00'), 'valid timestamp');
    expect_false(valid_utc_datetime('2026-12-24 24:00:00'), 'hour 24');
    expect_false(valid_utc_datetime('2026-99-99 12:00:00'), 'impossible day');
    expect_false(valid_utc_datetime('2026-12-24T13:30:00'), 'wrong separator');
});

test('et_day_bounds_for_ts picks the ET calendar day of a UTC timestamp', function () {
    // 2026-01-16 02:00 UTC = 2026-01-15 21:00 ET => the Jan 15 ET day.
    $ts = strtotime('2026-01-16 02:00:00');
    $b = et_day_bounds_for_ts($ts);
    expect_eq($b[0], '2026-01-15 05:00:00', 'session starts Jan 15 ET midnight');
    expect_eq($b[1], '2026-01-16 04:59:59', 'session ends Jan 15 ET day');
});
