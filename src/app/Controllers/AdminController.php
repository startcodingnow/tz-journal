<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Account;
use App\Models\DbStats;
use App\Models\Journal;
use App\Models\Trade;
use App\Models\User;

class AdminController
{
    /** Database usage statistics: table sizes, row counts, per-user data, disk. */
    public function database(): void
    {
        require_admin();

        view('admin/database', [
            'tables' => DbStats::tables(),
            'totalBytes' => DbStats::totalSizeBytes(),
            'version' => DbStats::serverVersion(),
            'marketBars' => DbStats::marketBarsByInstrument(),
            'perUser' => DbStats::perUser(),
            'imports' => DbStats::importsByFormat(),
            'uploads' => DbStats::uploadsDisk(),
        ]);
    }

    public function index(): void
    {
        require_admin();
        view('admin/index', ['users' => User::overview()]);
    }

    public function createUserForm(): void
    {
        require_admin();
        view('admin/users_new', ['old' => ['name' => '', 'email' => ''], 'errors' => []]);
    }

    public function createUser(): void
    {
        $admin = require_admin();
        verify_csrf();

        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        $old = ['name' => $name, 'email' => $email];

        $errors = [];
        if ($name === '') {
            $errors[] = 'A name is required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email address is required.';
        }
        $policyErrors = validate_password($password);
        if ($policyErrors) {
            $errors = array_merge($errors, $policyErrors);
        }
        if ($password !== $confirm) {
            $errors[] = 'The passwords do not match.';
        }
        if ($email !== '' && User::findByEmail($email)) {
            $errors[] = 'That email is already registered.';
        }

        if ($errors) {
            view('admin/users_new', ['old' => $old, 'errors' => $errors]);
        }

        User::create($name, $email, password_hash($password, PASSWORD_DEFAULT), 'member');
        db()->prepare('UPDATE users SET must_change_password = 1 WHERE email = ?')->execute([$email]);
        flash('success', 'Member "' . $name . '" created with a temporary password — they will be asked to set their own on first login.');
        redirect('/admin');
    }

    public function userDetail(string $id): void
    {
        require_admin();
        $member = User::find((int)$id);
        if (!$member) {
            view('errors/404', [], 404);
        }

        view('admin/user', [
            'member' => $member,
            'stats' => Trade::statsFor((int)$member['id']),
            'accounts' => Account::forUser((int)$member['id']),
            'recent' => Trade::recent((int)$member['id'], 10),
        ]);
    }

    public function resetPassword(string $id): void
    {
        require_admin();
        verify_csrf();

        $member = User::find((int)$id);
        if (!$member) {
            view('errors/404', [], 404);
        }

        $password = (string)($_POST['password'] ?? '');
        $policyErrors = validate_password($password);
        if ($policyErrors) {
            foreach ($policyErrors as $pe) {
                flash('error', $pe);
            }
            redirect('/admin/user/' . (int)$member['id']);
        }

        User::updatePassword((int)$member['id'], password_hash($password, PASSWORD_DEFAULT));
        db()->prepare('UPDATE users SET must_change_password = 1, failed_logins = 0, locked_until = NULL WHERE id = ?')
            ->execute([(int)$member['id']]);
        flash('success', 'Password reset for ' . $member['name'] . ' — they will set their own on next login.');
        redirect('/admin/user/' . (int)$member['id']);
    }

    public function toggleActive(string $id): void
    {
        $admin = require_admin();
        verify_csrf();

        $member = User::find((int)$id);
        if (!$member) {
            view('errors/404', [], 404);
        }
        if ((int)$member['id'] === (int)$admin['id']) {
            flash('error', 'You cannot deactivate your own account.');
            redirect('/admin/user/' . (int)$member['id']);
        }

        User::setActive((int)$member['id'], !(bool)$member['is_active']);
        flash('success', (bool)$member['is_active']
            ? $member['name'] . ' deactivated — they can no longer log in (their data is kept).'
            : $member['name'] . ' reactivated.');
        redirect('/admin/user/' . (int)$member['id']);
    }

    public function wipeData(string $id): void
    {
        require_admin();
        verify_csrf();

        $member = User::find((int)$id);
        if (!$member) {
            view('errors/404', [], 404);
        }

        // Typed confirmation: the member's exact name.
        $confirmation = trim((string)($_POST['confirm'] ?? ''));
        if ($confirmation !== (string)$member['name']) {
            flash('error', 'Confirmation failed — type the member\'s exact name to delete their trading data.');
            redirect('/admin/user/' . (int)$member['id']);
        }

        $stats = Journal::wipeForUser((int)$member['id']);

        flash('success',
            'Trading data deleted for ' . $member['name'] . ': '
            . $stats['trades'] . ' trades, ' . $stats['executions'] . ' fills, '
            . $stats['accounts'] . ' accounts, ' . $stats['imports'] . ' imports, '
            . $stats['tags'] . ' tags'
            . ($stats['files_removed'] > 0 ? ', ' . $stats['files_removed'] . ' screenshot files' : '')
            . '. Their login is untouched — the journal starts empty and can be refilled by re-importing.');
        redirect('/admin/user/' . (int)$member['id']);
    }
}
