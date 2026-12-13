<?php
declare(strict_types=1);

namespace App;

/**
 * Engineering constants shared across services — one source of truth.
 * Business-editable values (broker fees) live in config.php instead, so they
 * can be changed on Hostinger without touching code.
 */
final class Constants
{
    /** Shared market bars: stored timeframes in minutes (tf = 1 is the source of truth). */
    public const BAR_TIMEFRAMES = [1, 5, 15, 60, 240, 1440];

    /** Soft cap on bars per chart payload (drives resolution auto-selection). */
    public const MAX_CHART_BARS = 4200;

    /** Aggregate rebuild chunk size in days (bounds memory on large imports). */
    public const REBUILD_CHUNK_DAYS = 30;

    /** Orders clock alignment: market-bar window around the file's fills. */
    public const ORDERS_ALIGN_WINDOW_HOURS = 18;

    /** Orders clock alignment: vote granularity — real timezone offsets are multiples of 30 minutes. */
    public const ORDERS_ALIGN_GRANULARITY = 1800;

    /** Orders clock alignment: fill-pair time-delta tolerance (seconds). */
    public const ORDERS_PAIR_TOLERANCE = 90;

    /** Orders clock alignment: pairs with more distinct shifts than this are uninformative. */
    public const ORDERS_PAIR_MAX_SHIFTS = 8;

    /** Package clock alignment: market-bar window around the package. */
    public const PACKAGE_ALIGN_WINDOW_HOURS = 4;

    /** Package clock alignment: high/low match tolerance (two ticks). */
    public const PACKAGE_HL_TOLERANCE = 0.5;

    /** Fingerprint price slack: one tick on MNQ-class instruments. */
    public const FILL_TICK_SLACK = 0.25;

    /** Manual-entry fingerprint match: time tolerance in seconds. */
    public const MANUAL_MATCH_SECONDS = 120;
}
