<?php
declare(strict_types=1);

namespace App\Controllers;

class AuthController
{
    public function showLogin(): void
    {
        if (!is_installed()) {
            redirect('/install');
        }
        if (auth()) {
            redirect('/');
        }
        view('auth/login');
    }

    public function login(): void
    {
        if (!is_installed()) {
            redirect('/install');
        }

        verify_csrf();

        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $stmt = db()->prepare('SELECT id, password_hash, is_active, failed_logins, locked_until, must_change_password FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Brute-force protection: account locked?
        if ($user && $user['locked_until'] !== null && strtotime((string)$user['locked_until']) > time()) {
            $minutes = (int)ceil((strtotime((string)$user['locked_until']) - time()) / 60);
            flash('error', "Too many failed attempts. This account is locked for $minutes more minute" . ($minutes === 1 ? '' : 's') . '.');
            view('auth/login', ['old_email' => $email]);
        }

        if ($user && $user['is_active'] && password_verify($password, $user['password_hash'])) {
            // Success: reset the lockout counter.
            db()->prepare('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?')
                ->execute([(int)$user['id']]);

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];

            // First login with a temp password: force password change.
            if ((int)$user['must_change_password'] === 1) {
                redirect('/change-password');
            }

            redirect('/');
        }

        // Failure: increment the counter, lock after 5 attempts for 15 minutes.
        if ($user) {
            $failed = (int)$user['failed_logins'] + 1;
            if ($failed >= 5) {
                db()->prepare('UPDATE users SET failed_logins = ?, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?')
                    ->execute([$failed, (int)$user['id']]);
                flash('error', 'Too many failed attempts. This account is locked for 15 minutes.');
            } else {
                db()->prepare('UPDATE users SET failed_logins = ? WHERE id = ?')
                    ->execute([$failed, (int)$user['id']]);
                $remaining = 5 - $failed;
                flash('error', 'Invalid email or password.' . ($remaining <= 2 ? " $remaining attempt" . ($remaining === 1 ? '' : 's') . ' remaining before lockout.' : ''));
            }
        } else {
            flash('error', 'Invalid email or password.');
        }

        view('auth/login', ['old_email' => $email]);
    }

    public function logout(): void
    {
        verify_csrf();
        $_SESSION = [];
        session_destroy();
        redirect('/login');
    }
}
