<?php
declare(strict_types=1);

namespace App\Controllers;

class InstallController
{
    public function index(): void
    {
        view('install/index', [
            'installed' => is_installed(),
            'checks' => $this->checks(),
        ]);
    }

    public function run(): void
    {
        if (is_installed()) {
            flash('error', 'TZ Journal is already installed. Log in instead.');
            redirect('/login');
        }

        verify_csrf();

        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        $old = ['name' => $name, 'email' => $email];

        $errors = [];
        if ($name === '') {
            $errors[] = 'Your name is required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email address is required.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            view('install/index', ['installed' => false, 'checks' => $this->checks(), 'old' => $old]);
        }

        $pdo = db();

        // DDL phase — outside a transaction: MySQL/MariaDB auto-commits CREATE
        // TABLE statements, which would invalidate a wrapping transaction.
        // The schema uses IF NOT EXISTS, so a partial failure can simply be re-run.
        try {
            $this->runSchema($pdo);
        } catch (\Throwable $e) {
            flash('error', 'Installation failed: ' . $e->getMessage());
            redirect('/install');
        }

        // Data phase — transactional.
        $pdo->beginTransaction();
        try {
            $this->seedInstruments($pdo);

            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'admin']);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', 'Installation failed: ' . $e->getMessage());
            redirect('/install');
        }

        flash('success', 'Installation complete. Log in with your new admin account.');
        redirect('/login');
    }

    /** @return array<string, bool> */
    private function checks(): array
    {
        $dbOk = false;
        try {
            db()->query('SELECT 1');
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        return [
            'PHP 8.1 or newer (running ' . PHP_VERSION . ')' => PHP_VERSION_ID >= 80100,
            'pdo_mysql extension' => extension_loaded('pdo_mysql'),
            'Storage directory writable' => is_dir(STORAGE_PATH) && is_writable(STORAGE_PATH),
            'Database connection' => $dbOk,
        ];
    }

    private function runSchema(\PDO $pdo): void
    {
        $sql = (string)file_get_contents(APP_PATH . '/schema.sql');
        $sql = (string)preg_replace('/^--.*$/m', '', $sql);
        $statements = array_map('trim', explode(';', $sql));
        foreach ($statements as $statement) {
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }

    private function seedInstruments(\PDO $pdo): void
    {
        $instruments = require APP_PATH . '/data/instruments.php';
        $stmt = $pdo->prepare(
            'INSERT INTO instruments (symbol, name, exchange, point_value, tick_size, currency)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               name = VALUES(name), exchange = VALUES(exchange),
               point_value = VALUES(point_value), tick_size = VALUES(tick_size)'
        );
        foreach ($instruments as $row) {
            $stmt->execute($row);
        }
    }
}
