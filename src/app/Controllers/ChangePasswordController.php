<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;

class ChangePasswordController
{
    public function show(): void
    {
        $user = require_login();
        view('auth/change_password', ['user' => $user]);
    }

    public function store(): void
    {
        $user = require_login();
        verify_csrf();

        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');

        $errors = validate_password($password);
        if ($password !== $confirm) {
            $errors[] = 'The passwords do not match.';
        }

        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            view('auth/change_password', ['user' => $user]);
        }

        User::updatePassword((int)$user['id'], password_hash($password, PASSWORD_DEFAULT));
        db()->prepare('UPDATE users SET must_change_password = 0 WHERE id = ?')
            ->execute([(int)$user['id']]);

        session_regenerate_id(true);
        flash('success', 'Your password has been set. Welcome to your trading journal.');
        redirect('/');
    }
}
