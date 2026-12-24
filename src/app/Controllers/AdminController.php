<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Account;
use App\Models\DbStats;
use App\Models\Instrument;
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

    /** Admin: instruments list + add form. */
    public function instruments(): void
    {
        require_admin();
        view('admin/instruments', [
            'instruments' => Instrument::allAdmin(),
            'old' => ['symbol' => '', 'name' => '', 'exchange' => 'CME', 'point_value' => '', 'tick_size' => ''],
            'errors' => [],
        ]);
    }

    public function storeInstrument(): void
    {
        require_admin();
        verify_csrf();
        $in = $this->collectInstrumentInput();
        [$fields, $errors] = $this->validateInstrumentInput($in, null);
        if ($errors) {
            view('admin/instruments', [
                'instruments' => Instrument::allAdmin(),
                'old' => $in,
                'errors' => $errors,
            ]);
        }
        Instrument::create($fields);
        flash('success', 'Instrument "' . $fields['symbol'] . '" added and available for imports/manual trades.');
        redirect('/admin/instruments');
    }

    public function editInstrument(string $id): void
    {
        require_admin();
        $inst = Instrument::find((int)$id);
        if (!$inst) {
            view('errors/404', [], 404);
        }
        view('admin/instrument_edit', [
            'instrument' => $inst,
            'old' => $this->instrumentToInput($inst),
            'errors' => [],
        ]);
    }

    public function updateInstrument(string $id): void
    {
        require_admin();
        verify_csrf();
        $inst = Instrument::find((int)$id);
        if (!$inst) {
            view('errors/404', [], 404);
        }
        $in = $this->collectInstrumentInput();
        [$fields, $errors] = $this->validateInstrumentInput($in, (int)$inst['id']);
        if ($errors) {
            view('admin/instrument_edit', [
                'instrument' => $inst,
                'old' => $in,
                'errors' => $errors,
            ]);
        }
        Instrument::update((int)$inst['id'], $fields);
        flash('success', 'Instrument "' . $fields['symbol'] . '" updated.');
        redirect('/admin/instruments');
    }

    public function toggleInstrument(string $id): void
    {
        require_admin();
        verify_csrf();
        $inst = Instrument::find((int)$id);
        if (!$inst) {
            view('errors/404', [], 404);
        }
        $wasActive = (int)$inst['is_active'] === 1;
        Instrument::setActive((int)$inst['id'], !$wasActive);
        flash('success', 'Instrument "' . $inst['symbol'] . '" ' . ($wasActive ? 'deactivated (hidden from new imports/forms; existing trades kept).' : 'reactivated.'));
        redirect('/admin/instruments');
    }

    /** @return array<string, string> */
    private function collectInstrumentInput(): array
    {
        return [
            'symbol' => strtoupper(trim((string)($_POST['symbol'] ?? ''))),
            'name' => trim((string)($_POST['name'] ?? '')),
            'exchange' => strtoupper(trim((string)($_POST['exchange'] ?? ''))),
            'point_value' => trim((string)($_POST['point_value'] ?? '')),
            'tick_size' => trim((string)($_POST['tick_size'] ?? '')),
        ];
    }

    /** @param array<string, mixed> $inst @return array<string, string> */
    private function instrumentToInput(array $inst): array
    {
        return [
            'symbol' => (string)$inst['symbol'],
            'name' => (string)$inst['name'],
            'exchange' => (string)$inst['exchange'],
            'point_value' => rtrim(rtrim(sprintf('%.4F', (float)$inst['point_value']), '0'), '.'),
            'tick_size' => rtrim(rtrim(sprintf('%.4F', (float)$inst['tick_size']), '0'), '.'),
        ];
    }

    /**
     * @param array<string, string> $in
     * @return array{0: array{symbol: string, name: string, exchange: string, point_value: float, tick_size: float}, 1: string[]}
     */
    private function validateInstrumentInput(array $in, ?int $ignoreId): array
    {
        $errors = [];
        $symbol = (string)$in['symbol'];
        $name = (string)$in['name'];
        $exchange = (string)$in['exchange'] !== '' ? (string)$in['exchange'] : 'CME';
        if ($symbol === '' || preg_match('/^[A-Z0-9._\/-]{1,20}$/', $symbol) !== 1) {
            $errors[] = 'A valid symbol (up to 20 chars: A-Z, 0-9, . _ / -) is required.';
        }
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'A name (up to 100 characters) is required.';
        }
        if (mb_strlen($exchange) > 20) {
            $errors[] = 'An exchange (up to 20 characters) is required.';
        }
        $pvRaw = str_replace(',', '.', (string)$in['point_value']);
        $tsRaw = str_replace(',', '.', (string)$in['tick_size']);
        $pv = is_numeric($pvRaw) ? (float)$pvRaw : null;
        $ts = is_numeric($tsRaw) ? (float)$tsRaw : null;
        if ($pv === null || !is_finite($pv) || $pv <= 0 || $pv > 1000000) {
            $errors[] = 'Point value must be a positive number (USD per 1.0 point per contract).';
        }
        if ($ts === null || !is_finite($ts) || $ts <= 0 || $ts > 1000000) {
            $errors[] = 'Tick size must be a positive number (price points per tick).';
        }
        if ($symbol !== '') {
            $existing = Instrument::findBySymbol($symbol);
            if ($existing && (int)$existing['id'] !== (int)$ignoreId) {
                $errors[] = 'An instrument with symbol "' . $symbol . '" already exists.';
            }
        }
        $fields = [
            'symbol' => $symbol,
            'name' => $name,
            'exchange' => $exchange,
            'point_value' => $pv ?? 0.0,
            'tick_size' => $ts ?? 0.0,
        ];
        return [$fields, $errors];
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
