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

test('dashboard quick-range presets resolve calendar dates correctly', function () {
    expect_eq(dashboard_preset_bounds('today', '2026-03-10'), ['2026-03-10', '2026-03-10'], 'today');
    expect_eq(dashboard_preset_bounds('7d', '2026-03-10'), ['2026-03-04', '2026-03-10'], '7d inclusive');
    expect_eq(dashboard_preset_bounds('30d', '2026-03-10'), ['2026-02-09', '2026-03-10'], '30d inclusive');
    expect_eq(dashboard_preset_bounds('mtd', '2026-03-10'), ['2026-03-01', '2026-03-10'], 'month to date');
    expect_eq(dashboard_preset_bounds('ytd', '2026-03-10'), ['2026-01-01', '2026-03-10'], 'year to date');
    expect_eq(dashboard_preset_bounds('all', '2026-03-10'), ['', ''], 'all-time');
    expect_null(dashboard_preset_bounds('bogus', '2026-03-10'), 'unknown preset');
    expect_null(dashboard_preset_bounds('today', '2026-99-99'), 'invalid today');
});

test('cme_session_bounds_utc wraps the 18:00 ET open through 17:00 ET close', function () {
    // 2026-03-31 09:30 EDT = 13:30 UTC; session = Mar 30 18:00 EDT -> Mar 31 17:00 EDT.
    $b = cme_session_bounds_utc(strtotime('2026-03-31 13:30:00'));
    expect_eq($b[0], '2026-03-30 22:00:00', 'start is 18:00 EDT prior day');
    expect_eq($b[1], '2026-03-31 21:00:00', 'end is 17:00 EDT');
});

test('cme_session_bounds_utc handles evening anchors and DST switch', function () {
    // 2026-03-30 23:00 UTC = 19:00 EDT Mar 30 -> same session as next morning.
    $evening = cme_session_bounds_utc(strtotime('2026-03-30 23:00:00'));
    expect_eq($evening[0], '2026-03-30 22:00:00', 'evening belongs to new session');
    expect_eq($evening[1], '2026-03-31 21:00:00', 'ends next day 17:00 ET');
    // 2026-03-08 11:00 EDT = 15:00 UTC (DST starts 02:00 ET): session began EST.
    $dst = cme_session_bounds_utc(strtotime('2026-03-08 15:00:00'));
    expect_eq($dst[0], '2026-03-07 23:00:00', 'start in EST (18:00 = 23:00 UTC)');
    expect_eq($dst[1], '2026-03-08 21:00:00', 'end in EDT (17:00 = 21:00 UTC)');
});
