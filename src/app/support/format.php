<?php
declare(strict_types=1);

/** Render a UTC datetime string in New York time. */
function ny_time(?string $utc, string $format = 'M j, Y g:ia'): string
{
    if ($utc === null || $utc === '') {
        return '—';
    }
    $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $dt->setTimezone(new DateTimeZone('America/New_York'))->format($format);
}

/** Like ny_time(), for 'Y-m-d H:i:s.v' timestamps — keeps milliseconds. */

/** Like ny_time(), for 'Y-m-d H:i:s.v' timestamps — keeps milliseconds. */
function ny_time_ms(string $utc, string $format = 'M j, H:i:s.v'): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s.v', $utc);
    if ($dt === false) {
        return ny_time($utc);
    }
    return $dt->setTimezone(new DateTimeZone('America/New_York'))->format($format);
}

function fmt_money(float|int|string|null $value, int $decimals = 2): string
{
    $value = (float)$value;
    return ($value < 0 ? '-' : '') . '$' . number_format(abs($value), $decimals);
}

function fmt_price(float|int|string|null $price): string
{
    if ($price === null) {
        return '—';
    }
    return rtrim(rtrim(number_format((float)$price, 2, '.', ''), '0'), '.');
}

function fmt_points(float|int|string|null $points): string
{
    $points = (float)$points;
    $sign = $points > 0 ? '+' : ($points < 0 ? '-' : '');
    return $sign . rtrim(rtrim(number_format(abs($points), 2, '.', ''), '0'), '.');
}

function pnl_class(float $value): string
{
    if ($value > 0) {
        return 'pos';
    }
    if ($value < 0) {
        return 'neg';
    }
    return 'flat';
}

/** Small "i" icon with a hover tooltip (pure CSS, title-free).
 *  $position: 'above' (default), 'below' (downward, for top-of-card labels),
 *  or 'below-left' (downward and right-aligned, for rightmost table columns). */
function info_tip(string $text, string $position = 'above'): string
{
    $class = 'info-tip';
    if ($position === 'below' || $position === 'below-left') {
        $class .= ' tip-below';
    }
    if ($position === 'below-left') {
        $class .= ' tip-left';
    }
    return '<span class="' . $class . '" data-tip="' . e($text) . '">i</span>';
}

/** Human-readable status chip for a prop/journal account. */
function acct_status_chip(string $status): string
{
    $labels = ['active', 'passed', 'breached', 'closed'];
    $status = in_array($status, $labels, true) ? $status : 'active';
    return '<span class="status-chip st-' . $status . '">' . e($status) . '</span>';
}

/** Validate a password against the policy. Returns an array of error messages (empty = valid). */

/** Human-readable duration from seconds: 45s, 12m 30s, 3h 05m, 2d 4h. */
function fmt_duration(?int $seconds): string
{
    if ($seconds === null) {
        return '&mdash;';
    }
    if ($seconds < 60) {
        return $seconds . 's';
    }
    if ($seconds < 3600) {
        return intdiv($seconds, 60) . 'm ' . ($seconds % 60) . 's';
    }
    if ($seconds < 86400) {
        return intdiv($seconds, 3600) . 'h ' . (intdiv($seconds, 60) % 60) . 'm';
    }
    return intdiv($seconds, 86400) . 'd ' . (intdiv($seconds, 3600) % 24) . 'h';
}
