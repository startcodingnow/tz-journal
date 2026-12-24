<?php
declare(strict_types=1);

/**
 * Strict calendar-date helpers shared by controllers and tests.
 * Application dates are ET calendar dates displayed as Y-m-d and stored as UTC.
 */

/** True only for a real, strict YYYY-MM-DD calendar date (no overflow, no short forms). */
function valid_ymd(string $raw): bool
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) !== 1) {
        return false;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

/** True only for a real strict UTC datetime 'YYYY-MM-DD HH:MM:SS' (no overflow). */
function valid_utc_datetime(string $raw): bool
{
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw) !== 1) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, new DateTimeZone('UTC'));
    return $dt !== false && $dt->format('Y-m-d H:i:s') === $raw;
}

/**
 * Convert a validated ET calendar date to its inclusive UTC window.
 * DST-safe: midnight and 23:59:59 are interpreted in America/New_York for that date.
 *
 * @return array{0: string, 1: string}|null  [startUtc, endUtc] as 'Y-m-d H:i:s'
 */
function et_day_bounds_utc(string $ymd): ?array
{
    if (!valid_ymd($ymd)) {
        return null;
    }
    $et = new DateTimeZone('America/New_York');
    $utc = new DateTimeZone('UTC');
    $start = (new DateTimeImmutable($ymd . ' 00:00:00', $et))->setTimezone($utc);
    $end = (new DateTimeImmutable($ymd . ' 23:59:59', $et))->setTimezone($utc);
    return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
}

/**
 * Inclusive UTC window of the ET calendar day containing a Unix timestamp.
 *
 * @return array{0: string, 1: string}
 */
function et_day_bounds_for_ts(int $timestamp): array
{
    $et = new DateTimeZone('America/New_York');
    $utc = new DateTimeZone('UTC');
    $local = (new DateTimeImmutable('@' . $timestamp))->setTimezone($et);
    $start = $local->setTime(0, 0, 0)->setTimezone($utc)->format('Y-m-d H:i:s');
    $end = $local->setTime(23, 59, 59)->setTimezone($utc)->format('Y-m-d H:i:s');
    return [$start, $end];
}
