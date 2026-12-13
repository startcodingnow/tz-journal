<?php
declare(strict_types=1);

/** Validate a password against the policy. Returns an array of error messages (empty = valid). */
function validate_password(string $password): array
{
    $errors = [];
    if (strlen($password) < 12) {
        $errors[] = 'At least 12 characters.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'At least one uppercase letter (A-Z).';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'At least one lowercase letter (a-z).';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'At least one number (0-9).';
    }
    return $errors;
}

/** Render the password policy as a compact hint line. */

/** Render the password policy as a compact hint line. */
function password_policy_hint(): string
{
    return '<span class="muted small">Min. 12 characters with at least one uppercase letter, one lowercase letter, and one number.</span>';
}

/** Human-readable duration from seconds: 45s, 12m 30s, 3h 05m, 2d 4h. */
