<?php
declare(strict_types=1);

/**
 * Assertion helpers for the vanilla test harness. Every failure throws with
 * a readable message; the runner catches and reports.
 */

function fail(string $message): void
{
    throw new RuntimeException($message);
}

/** @param mixed $actual */
function expect_true($actual, string $label): void
{
    if ($actual !== true) {
        fail($label . ' — expected true, got ' . var_export($actual, true));
    }
}

/** @param mixed $actual */
function expect_false($actual, string $label): void
{
    if ($actual !== false) {
        fail($label . ' — expected false, got ' . var_export($actual, true));
    }
}

/** @param mixed $actual */
function expect_null($actual, string $label): void
{
    if ($actual !== null) {
        fail($label . ' — expected null, got ' . var_export($actual, true));
    }
}

/** @param mixed $actual @param mixed $expected */
function expect_eq($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        fail($label . ' — expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function expect_close(float $actual, float $expected, string $label, float $epsilon = 0.01): void
{
    if (abs($actual - $expected) > $epsilon) {
        fail($label . ' — expected ~' . $expected . ', got ' . $actual);
    }
}
