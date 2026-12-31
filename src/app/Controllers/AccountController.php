<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Account;
use App\Models\AccountLeadHistory;
use App\Models\AccountProviderOrder;
use App\Models\AccountTransfer;
use App\Models\Journal;
use App\Models\ProviderOrder;
use App\Models\UserTablePreference;
use App\Services\AccountPnl;
use App\Services\LeadTimeline;
use App\Services\PropEvaluation;
use App\Services\TableColumnLayout;
use App\Services\Twr;

class AccountController
{
    /** Overview: one card per broker provider + lead-account history. */
    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        $et = new \DateTimeZone('America/New_York');
        $todayEt = (new \DateTimeImmutable('now', $et))->format('Y-m-d');
        $leadHistory = LeadTimeline::decorate(AccountLeadHistory::forUser($userId));
        view('accounts/index', [
            'providers' => Account::providersWithStats($userId),
            'leadHistory' => $leadHistory,
            'currentLead' => LeadTimeline::current($leadHistory),
            'accounts' => Account::forUser($userId, true),
            'todayEt' => $todayEt,
        ]);
    }

    /** Add a lead-account timeline entry (ET effective date). */
    public function storeLeadHistory(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $accountId = (int)($_POST['account_id'] ?? 0);
        $effectiveFrom = trim((string)($_POST['effective_from'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));
        $et = new \DateTimeZone('America/New_York');
        $todayEt = (new \DateTimeImmutable('now', $et))->format('Y-m-d');

        if (!$accountId || !Account::findForUser($userId, $accountId)) {
            flash('error', 'Choose one of your accounts.');
            redirect('/accounts#lead-history');
        }
        if (!valid_ymd($effectiveFrom)) {
            flash('error', 'Enter a valid effective date (YYYY-MM-DD).');
            redirect('/accounts#lead-history');
        }
        if (strcmp($effectiveFrom, $todayEt) > 0) {
            flash('error', 'Lead history dates cannot be in the future.');
            redirect('/accounts#lead-history');
        }
        if (AccountLeadHistory::findByDate($userId, $effectiveFrom)) {
            flash('error', 'A lead history entry already exists for ' . $effectiveFrom . ' — edit that entry instead.');
            redirect('/accounts#lead-history');
        }
        AccountLeadHistory::create($userId, $accountId, $effectiveFrom, $note !== '' ? mb_substr($note, 0, 255) : null);
        flash('success', 'Lead account history entry added.');
        redirect('/accounts#lead-history');
    }

    /** Edit one lead-account timeline entry. */
    public function updateLeadHistory(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $entry = AccountLeadHistory::findForUser($userId, (int)$id);
        if (!$entry) {
            flash('error', 'Lead history entry not found.');
            redirect('/accounts#lead-history');
        }
        $accountId = (int)($_POST['account_id'] ?? 0);
        $effectiveFrom = trim((string)($_POST['effective_from'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));
        $et = new \DateTimeZone('America/New_York');
        $todayEt = (new \DateTimeImmutable('now', $et))->format('Y-m-d');

        if (!$accountId || !Account::findForUser($userId, $accountId)) {
            flash('error', 'Choose one of your accounts.');
            redirect('/accounts#lead-history');
        }
        if (!valid_ymd($effectiveFrom) || strcmp($effectiveFrom, $todayEt) > 0) {
            flash('error', 'Enter a valid effective date that is not in the future.');
            redirect('/accounts#lead-history');
        }
        if (AccountLeadHistory::findByDate($userId, $effectiveFrom, (int)$entry['id'])) {
            flash('error', 'Another lead history entry already exists for ' . $effectiveFrom . '.');
            redirect('/accounts#lead-history');
        }
        AccountLeadHistory::update($userId, (int)$entry['id'], $accountId, $effectiveFrom, $note !== '' ? mb_substr($note, 0, 255) : null);
        flash('success', 'Lead account history entry updated.');
        redirect('/accounts#lead-history');
    }

    /** Delete one lead-account timeline entry. */
    public function deleteLeadHistory(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        if (!AccountLeadHistory::delete($userId, (int)$id)) {
            flash('error', 'Lead history entry not found.');
        } else {
            flash('success', 'Lead account history entry removed.');
        }
        redirect('/accounts#lead-history');
    }

    /**
     * List view: all accounts with all-time realized P&L totals.
     * "Only active accounts" defaults ON; archived accounts are included when
     * the checkbox is unchecked (?active=0).
     */
    public function pnl(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        $activeOnly = (string)($_GET['active'] ?? '1') !== '0';

        $et = new \DateTimeZone('America/New_York');
        $todayEt = (new \DateTimeImmutable('now', $et))->format('Y-m-d');
        $presetLabels = ['today' => 'Today', '7d' => '7D', '30d' => '30D', 'mtd' => 'MTD', 'ytd' => 'YTD', 'all' => 'All'];
        $presetParam = (string)($_GET['preset'] ?? '');
        $fromRaw = trim((string)($_GET['from'] ?? ''));
        $toRaw = trim((string)($_GET['to'] ?? ''));
        $from = '';
        $to = '';
        $activePreset = 'all';
        if ($fromRaw !== '' || $toRaw !== '') {
            $from = valid_ymd($fromRaw) ? $fromRaw : '';
            $to = valid_ymd($toRaw) ? $toRaw : '';
            if ($from !== '' && $to !== '' && strcmp($from, $to) > 0) {
                [$from, $to] = [$to, $from];
                flash('error', 'The start date was after the end date — the range was swapped.');
            }
            $activePreset = ($from === '' && $to === '') ? 'all' : 'custom';
        } elseif ($presetParam !== '' && isset($presetLabels[$presetParam])) {
            $activePreset = $presetParam;
            $bounds = dashboard_preset_bounds($presetParam, $todayEt);
            if ($bounds !== null) {
                [$from, $to] = $bounds;
            }
        }

        $startUtc = null;
        $endUtc = null;
        if ($from !== '') {
            $bounds = et_day_bounds_utc($from);
            $startUtc = $bounds !== null ? $bounds[0] : null;
        }
        if ($to !== '') {
            $bounds = et_day_bounds_utc($to);
            $endUtc = $bounds !== null ? $bounds[1] : null;
        }

        if ($activePreset === 'all') {
            $periodLabel = 'All-time';
        } elseif ($activePreset === 'today') {
            $periodLabel = 'Today (' . $todayEt . ' ET)';
        } elseif ($activePreset === 'custom') {
            $periodLabel = 'Period ' . ($from !== '' ? $from : 'start') . ' to ' . ($to !== '' ? $to : 'today') . ' (ET)';
        } else {
            $periodLabel = $presetLabels[$activePreset] . ' (' . $from . ' to ' . $to . ' ET)';
        }

        $allProviders = Account::providersForUser($userId);
        $savedOrder = AccountProviderOrder::forUser($userId);
        $providerOrder = AccountPnl::providerOrder($allProviders, $savedOrder);
        $accounts = AccountPnl::sortAccounts(
            Account::withStats($userId, null, !$activeOnly, $startUtc, $endUtc),
            $providerOrder
        );

        $returnQuery = [];
        if (!$activeOnly) {
            $returnQuery['active'] = '0';
        }
        if ($activePreset === 'custom') {
            if ($from !== '') {
                $returnQuery['from'] = $from;
            }
            if ($to !== '') {
                $returnQuery['to'] = $to;
            }
        } elseif ($activePreset !== 'all') {
            $returnQuery['preset'] = $activePreset;
        }
        $returnPath = '/accounts/pnl' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');

        $columnsMeta = AccountPnl::columns();
        $savedColumns = UserTablePreference::get($userId, 'accounts_pnl', 'columns');
        $columnLayout = TableColumnLayout::normalize($savedColumns, array_keys($columnsMeta), 'account');

        view('accounts/pnl', [
            'accounts' => $accounts,
            'activeOnly' => $activeOnly,
            'summary' => AccountPnl::summarize($accounts),
            'providerOrder' => $providerOrder,
            'hasCustomOrder' => $savedOrder !== [],
            'from' => $from,
            'to' => $to,
            'activePreset' => $activePreset,
            'presetLabels' => $presetLabels,
            'todayEt' => $todayEt,
            'periodLabel' => $periodLabel,
            'returnPath' => $returnPath,
            'columnMeta' => $columnsMeta,
            'columnLayout' => $columnLayout,
        ]);
    }

    /** Save or reset the user's Accounts P&L column order/visibility. */
    public function updateColumns(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $returnPath = (string)($_POST['return'] ?? '/accounts/pnl');
        if (preg_match('#^/accounts/pnl(?:\?[^\r\n]*)?$#', $returnPath) !== 1) {
            $returnPath = '/accounts/pnl';
        }
        $action = (string)($_POST['action'] ?? 'save');
        $wantsJson = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
            || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

        if ($action === 'reset') {
            UserTablePreference::forget($userId, 'accounts_pnl', 'columns');
            if ($wantsJson) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => true]);
                return;
            }
            flash('success', 'Column layout reset to default.');
            redirect($returnPath);
        }

        $columnsMeta = AccountPnl::columns();
        $orderRaw = (string)($_POST['order'] ?? '');
        $visible = is_array($_POST['visible'] ?? null) ? $_POST['visible'] : [];
        $saved = [];
        $seen = [];
        foreach (explode(',', $orderRaw) as $key) {
            $key = trim($key);
            if (!isset($columnsMeta[$key]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $saved[] = ['key' => $key, 'visible' => !empty($visible[$key])];
        }
        if (!$saved) {
            if ($wantsJson) {
                http_response_code(422);
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'error' => 'Could not read the column order.']);
                return;
            }
            flash('error', 'Could not read the column order — nothing saved.');
            redirect($returnPath);
        }
        $layout = TableColumnLayout::normalize($saved, array_keys($columnsMeta), 'account');
        UserTablePreference::set($userId, 'accounts_pnl', 'columns', $layout);
        if ($wantsJson) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'layout' => $layout]);
            return;
        }
        flash('success', 'Column layout saved.');
        redirect($returnPath);
    }

    /** Move a provider up/down or reset the Accounts P&L provider order. */
    public function updateProviderOrder(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $returnPath = (string)($_POST['return'] ?? '/accounts/pnl');
        if (preg_match('#^/accounts/pnl(?:\?[^\r\n]*)?$#', $returnPath) !== 1) {
            $returnPath = '/accounts/pnl';
        }
        $action = (string)($_POST['action'] ?? 'move');

        if ($action === 'reset') {
            AccountProviderOrder::reset($userId);
            flash('success', 'Provider order reset to the default.');
            redirect($returnPath);
        }

        $provider = trim((string)($_POST['provider'] ?? ''));
        $direction = (string)($_POST['direction'] ?? '');
        if ($action !== 'move' || $provider === '' || !in_array($direction, ['up', 'down'], true)) {
            flash('error', 'Unknown provider order action.');
            redirect($returnPath);
        }

        $current = AccountPnl::providerOrder(
            Account::providersForUser($userId),
            AccountProviderOrder::forUser($userId)
        );
        $next = AccountPnl::moveProvider($current, $provider, $direction);
        if ($next !== $current) {
            AccountProviderOrder::save($userId, $next);
            flash('success', 'Provider order updated.');
        }
        redirect($returnPath);
    }

    /** Drill-down: all accounts of one provider (archived ones behind a toggle). */
    public function provider(string $name): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        $provider = trim((string)rawurldecode($name));
        $accounts = Account::withStats($userId, $provider, true);

        if (!$accounts) {
            view('errors/404', [], 404);
        }

        $active = array_values(array_filter($accounts, static fn ($a) => (int)$a['is_active'] === 1));
        $archived = array_values(array_filter($accounts, static fn ($a) => (int)$a['is_active'] === 0));
        $showArchived = isset($_GET['archived']);

        $accountIds = array_map(static fn ($a) => (int)$a['id'], $accounts);

        // Per-account time-weighted return (only for accounts with a starting balance).
        $twrByAccount = [];
        $fundedAccounts = array_values(array_filter($accounts, static fn ($a) => $a['starting_balance'] !== null));
        if ($fundedAccounts) {
            $ids = array_map(static fn ($a) => (int)$a['id'], $fundedAccounts);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = db()->prepare(
                "SELECT account_id, exit_at, net_pnl FROM trades
                 WHERE user_id = ? AND is_open = 0 AND account_id IN ($placeholders)"
            );
            $stmt->execute(array_merge([$userId], $ids));

            $et = new \DateTimeZone('America/New_York');
            $utc = new \DateTimeZone('UTC');
            $dailyByAccount = [];
            foreach ($stmt->fetchAll() as $row) {
                $day = (new \DateTimeImmutable((string)$row['exit_at'], $utc))->setTimezone($et)->format('Y-m-d');
                $aid = (int)$row['account_id'];
                $dailyByAccount[$aid][$day] = round(($dailyByAccount[$aid][$day] ?? 0.0) + (float)$row['net_pnl'], 2);
            }

            $transfersByAccount = AccountTransfer::forAccounts($userId, $ids);
            foreach ($fundedAccounts as $a) {
                // Only money-effective flows chain into TWR: regular transfers
                // always, payouts only once paid.
                $moneyFlows = array_values(array_filter(
                    $transfersByAccount[(int)$a['id']] ?? [],
                    static fn ($t): bool => ($t['kind'] ?? 'transfer') === 'transfer'
                        || ($t['payout_status'] ?? '') === 'paid'
                ));
                $twrByAccount[(int)$a['id']] = Twr::compute(
                    (float)$a['starting_balance'],
                    $a['funded_at'] !== null ? (string)$a['funded_at'] : null,
                    $dailyByAccount[(int)$a['id']] ?? [],
                    $moneyFlows
                );
            }
        }

        $leadHistory = LeadTimeline::decorate(AccountLeadHistory::forUser($userId));
        $currentLead = LeadTimeline::current($leadHistory);

        view('accounts/provider', [
            'provider' => $provider,
            'accounts' => $active,
            'archived' => $archived,
            'showArchived' => $showArchived,
            'currentLeadId' => $currentLead !== null ? (int)$currentLead['account_id'] : 0,
            'transfers' => \App\Models\AccountTransfer::forAccounts((int)$user['id'], $accountIds),
            'twrByAccount' => $twrByAccount,
            'totalTrades' => array_sum(array_map(static fn ($n) => (int)$n, array_column($active, 'trades'))),
            'totalNet' => array_sum(array_map('floatval', array_column($active, 'net_pnl'))),
            'orders' => ProviderOrder::forProvider($userId, $provider),
            'ordersCost' => ProviderOrder::costSum($userId, $provider),
            'payoutsPaid' => AccountTransfer::payoutsPaidForProvider($userId, $provider),
        ]);
    }

    public function store(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $name = trim((string)($_POST['name'] ?? ''));
        $provider = trim((string)($_POST['provider'] ?? ''));
        $number = trim((string)($_POST['broker_account_number'] ?? ''));
        $mode = ($_POST['commission_mode'] ?? '') === 'round_turn_once' ? 'round_turn_once' : 'per_execution';

        if ($name === '' || mb_strlen($name) > 100) {
            flash('error', 'A display name (up to 100 characters) is required.');
            redirect('/accounts');
        }
        if ($provider === '') {
            $provider = 'Other';
        }
        if ($number === '') {
            // Manual account without a broker number gets a generated placeholder —
            // imports never match it, so it is purely for manual trades.
            $number = 'MANUAL-' . strtoupper(bin2hex(random_bytes(4)));
        }
        if (mb_strlen($number) > 64) {
            flash('error', 'The broker account number is too long.');
            redirect('/accounts');
        }
        if (Account::numberExists($userId, $number)) {
            flash('error', 'An account with that broker account number already exists.');
            redirect('/accounts/' . rawurlencode($provider));
        }

        Account::create($userId, $name, $provider, $number, $mode);
        flash('success', 'Account "' . $name . '" created — you can log manual trades on it now.');
        redirect('/accounts/' . rawurlencode($provider));
    }

    public function update(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $account = Account::findForUser($userId, (int)$id);
        if (!$account) {
            view('errors/404', [], 404);
        }

        $name = trim((string)($_POST['name'] ?? ''));
        $mode = ($_POST['commission_mode'] ?? '') === 'round_turn_once' ? 'round_turn_once' : 'per_execution';
        $accountType = trim((string)($_POST['account_type'] ?? ''));
        if (mb_strlen($accountType) > 80) {
            flash('error', 'Account type / plan must be 80 characters or fewer.');
            $this->backTo($account);
        }
        $accountStatus = (string)($_POST['account_status'] ?? 'active');
        if (!in_array($accountStatus, ['active', 'passed', 'breached', 'closed'], true)) {
            flash('error', 'Unknown account status.');
            $this->backTo($account);
        }

        $dailyLimit = $this->optionalLimit((string)($_POST['daily_loss_limit'] ?? ''), $account);
        $minimumBalance = $this->optionalLimit((string)($_POST['minimum_balance'] ?? ''), $account);
        $evaluationTarget = $this->optionalLimit((string)($_POST['evaluation_profit_target'] ?? ''), $account);
        $startingBalance = $this->optionalLimit((string)($_POST['starting_balance'] ?? ''), $account);
        $extraFeePerSide = $this->optionalLimit((string)($_POST['extra_fee_per_side'] ?? ''), $account);
        $fallbackCommission = $this->optionalLimit((string)($_POST['fallback_commission_per_side'] ?? ''), $account);
        if ($dailyLimit === 'error' || $minimumBalance === 'error' || $evaluationTarget === 'error' || $startingBalance === 'error' || $extraFeePerSide === 'error' || $fallbackCommission === 'error') {
            flash('error', 'Limits, minimum balance, evaluation target, starting balance, fallback commission and additional fee must be non-negative numbers (or empty).');
            $this->backTo($account);
        }

        $fundedRaw = trim((string)($_POST['funded_at'] ?? ''));
        $fundedAt = null;
        if ($fundedRaw !== '') {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fundedRaw, $fm) || !checkdate((int)$fm[2], (int)$fm[3], (int)$fm[1])) {
                flash('error', 'The funded-on date is invalid (leave it empty if unknown).');
                $this->backTo($account);
            }
            $fundedAt = $fundedRaw;
        }

        if ($name === '' || mb_strlen($name) > 100) {
            flash('error', 'A display name (up to 100 characters) is required.');
            $this->backTo($account);
        }

        Account::update(
            $userId,
            (int)$account['id'],
            $name,
            $mode,
            $dailyLimit,
            $minimumBalance,
            $startingBalance,
            $fundedAt,
            $extraFeePerSide,
            $fallbackCommission,
            $evaluationTarget,
            $accountType,
            $accountStatus
        );
        // Passed/breached/closed accounts stop trading: hide from active lists.
        if ($accountStatus !== 'active') {
            Account::setActive($userId, (int)$account['id'], false);
        }
        flash('success', 'Account updated.');
        foreach (PropEvaluation::applyForUser($userId) as $passed) {
            flash('success', 'Evaluation passed: "' . $passed['name'] . '" reached '
                . fmt_money($passed['target']) . ' profit — marked Passed evaluation and archived.');
        }
        $this->backTo($account);
    }

    public function storeTransfer(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $account = Account::findForUser($userId, (int)$id);
        if (!$account) {
            view('errors/404', [], 404);
        }

        $direction = ($_POST['direction'] ?? '') === 'withdrawal' ? 'withdrawal' : 'deposit';
        $date = trim((string)($_POST['transfer_date'] ?? ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            flash('error', 'A valid transfer date is required.');
            $this->backTo($account);
        }

        $amount = $this->optionalLimit((string)($_POST['amount'] ?? ''), $account);
        if ($amount === null || $amount === 'error' || $amount <= 0) {
            flash('error', 'A positive transfer amount is required.');
            $this->backTo($account);
        }

        $note = trim((string)($_POST['note'] ?? ''));
        AccountTransfer::add(
            $userId,
            (int)$account['id'],
            $date,
            $direction,
            (float)$amount,
            $note !== '' ? mb_substr($note, 0, 255) : null
        );

        flash('success', ucfirst($direction) . ' of ' . fmt_money((float)$amount) . ' recorded.');
        $this->backTo($account);
    }

    /** Record a prop firm payout. Paid ones affect account value / TWR on the approval date. */
    public function storePayout(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $account = Account::findForUser($userId, (int)$id);
        if (!$account) {
            view('errors/404', [], 404);
        }

        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, ['paid', 'pending', 'denied'], true)) {
            flash('error', 'The payout status is invalid.');
            $this->backTo($account);
        }

        $requestDate = trim((string)($_POST['request_date'] ?? ''));
        $approvalDate = trim((string)($_POST['approval_date'] ?? ''));
        if (!$this->validDate($requestDate)) {
            flash('error', 'A valid payout request date is required.');
            $this->backTo($account);
        }
        if ($approvalDate !== '' && !$this->validDate($approvalDate)) {
            flash('error', 'The approval date is invalid (leave it empty until approved).');
            $this->backTo($account);
        }
        if ($status === 'paid' && $approvalDate === '') {
            flash('error', 'A paid payout needs its approval date — that is the day the money moves.');
            $this->backTo($account);
        }

        $amount = $this->optionalLimit((string)($_POST['amount'] ?? ''), $account);
        if ($amount === null || $amount === 'error' || $amount <= 0) {
            flash('error', 'A positive payout amount is required.');
            $this->backTo($account);
        }

        // Pending/denied payouts keep the request date as a placeholder; they
        // never count toward account value or TWR until paid.
        AccountTransfer::addPayout(
            $userId,
            (int)$account['id'],
            $requestDate,
            $approvalDate !== '' ? $approvalDate : $requestDate,
            (float)$amount,
            $status
        );

        flash('success', 'Payout of ' . fmt_money((float)$amount) . ' recorded (' . $status . ').');
        $this->backTo($account);
    }

    /** Valid Y-m-d calendar date? */
    private function validDate(string $raw): bool
    {
        return valid_ymd($raw);
    }

    /** Record a provider-level order (eval purchase, reset, add-on). */
    public function storeOrder(string $provider): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $provider = trim((string)rawurldecode($provider));
        if ($provider === '' || mb_strlen($provider) > 50) {
            flash('error', 'Unknown provider.');
            redirect('/accounts');
        }

        $date = trim((string)($_POST['order_date'] ?? ''));
        if (!$this->validDate($date)) {
            flash('error', 'A valid order date is required.');
            $this->backToProvider($provider);
        }

        $product = trim((string)($_POST['product'] ?? ''));
        if ($product === '' || mb_strlen($product) > 255) {
            flash('error', 'A product description (up to 255 characters) is required.');
            $this->backToProvider($provider);
        }

        $amount = $this->optionalLimit((string)($_POST['amount'] ?? ''), []);
        if ($amount === null || $amount === 'error' || $amount <= 0) {
            flash('error', 'A positive order amount is required.');
            $this->backToProvider($provider);
        }

        $ref = trim(str_replace('#', '', (string)($_POST['order_ref'] ?? '')));
        if (mb_strlen($ref) > 64) {
            flash('error', 'The order number is too long.');
            $this->backToProvider($provider);
        }

        $status = trim((string)($_POST['status'] ?? '')) !== '' ? trim((string)$_POST['status']) : 'completed';
        if (mb_strlen($status) > 32) {
            flash('error', 'The order status is too long.');
            $this->backToProvider($provider);
        }

        $payment = trim((string)($_POST['payment_method'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));

        ProviderOrder::upsert(
            $userId,
            $provider,
            $ref !== '' ? $ref : null,
            $date,
            $product,
            (float)$amount,
            $payment !== '' ? mb_substr($payment, 0, 50) : null,
            $status,
            $note !== '' ? mb_substr($note, 0, 255) : null
        );

        flash('success', 'Order of ' . fmt_money((float)$amount) . ' recorded.');
        $this->backToProvider($provider);
    }

    public function deleteOrder(string $id): void
    {
        $user = require_login();
        verify_csrf();

        $order = ProviderOrder::findForUser((int)$user['id'], (int)$id);
        if (!$order) {
            view('errors/404', [], 404);
        }

        ProviderOrder::remove((int)$user['id'], (int)$order['id']);
        flash('success', 'Order removed.');
        $this->backToProvider((string)$order['provider']);
    }

    /** After provider-level actions, land back on the provider's page. */
    private function backToProvider(string $provider): never
    {
        redirect('/accounts/' . rawurlencode($provider));
    }

    /**
     * CSV download of one provider's payouts and expenses for a period —
     * the tax export. One uniform table with a signed Net effect column:
     * one SUM() in Excel yields the net position.
     */
    public function exportProvider(string $provider): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        $provider = trim((string)rawurldecode($provider));
        if ($provider === '' || mb_strlen($provider) > 50) {
            redirect('/accounts');
        }

        $from = valid_ymd((string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : null;
        $to = valid_ymd((string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : null;

        $payouts = AccountTransfer::payoutsForProvider($userId, $provider, $from, $to);
        $orders = ProviderOrder::forProviderBetween($userId, $provider, $from, $to);

        $paidPayouts = 0.0;
        $expensesNet = 0.0;
        $rows = [];

        // German amounts for the tax report: comma decimals, no thousands
        // separator ("1225,38"), always two places. All fields are
        // force-quoted on write so no spreadsheet auto-detection can mistake
        // the commas inside numbers for delimiters.
        $fmt = static fn (float $v): string => ($v >= 0 ? '+' : '') . number_format($v, 2, ',', '');

        foreach ($payouts as $p) {
            $amount = (float)$p['amount'];
            $effect = (string)$p['payout_status'] === 'paid' ? $amount : 0.0;
            $paidPayouts += $effect;
            $rows[] = [
                (string)$p['transfer_date'],
                'Payout',
                (string)$p['broker_account_number'],
                'Payout to ' . (string)$p['account_name'] . ' (requested ' . (string)$p['request_date'] . ')',
                (string)$p['payout_status'],
                number_format($amount, 2, ',', ''),
                $fmt($effect),
            ];
        }

        foreach ($orders as $o) {
            $amount = (float)$o['amount'];
            $status = (string)$o['status'];
            if ($status === 'completed') {
                $effect = -$amount;
                $expensesNet += $amount;
            } elseif ($status === 'refunded') {
                $effect = $amount;
                $expensesNet -= $amount;
            } else { // cancelled / pending: listed for completeness, no effect yet
                $effect = 0.0;
            }
            $rows[] = [
                (string)$o['order_date'],
                'Expense',
                $o['order_ref'] !== null ? '#' . (string)$o['order_ref'] : '',
                (string)$o['product'],
                $status,
                number_format($amount, 2, ',', ''),
                $fmt($effect),
            ];
        }

        usort($rows, static fn ($a, $b) => strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]));

        $netPosition = round($paidPayouts - $expensesNet, 2);

        $fname = 'payouts-expenses-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $provider);
        if ($from !== null || $to !== null) {
            $fname .= '-' . ($from ?? 'start') . '_' . ($to ?? 'today');
        }
        $fname .= '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fname . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel detects the encoding

        // Force-quote every field: commas inside German amounts can never be
        // mistaken for delimiters by an auto-detecting spreadsheet import.
        $w = static function (array $r) use ($out): void {
            $line = implode(';', array_map(
                static fn ($v) => '"' . str_replace('"', '""', (string)$v) . '"',
                $r
            ));
            fwrite($out, $line . "\r\n");
        };

        $w(['Prop firm', $provider]);
        $w(['Period', ($from ?? 'beginning') . ' to ' . ($to ?? 'today') . ' (payout approval dates / order dates)']);
        $w(['Generated', gmdate('Y-m-d H:i:s') . ' UTC']);
        $w(['Format', 'semicolon-separated; comma decimals with two places (1225,38); all fields quoted']);
        $w(['Payouts received (paid)', number_format($paidPayouts, 2, ',', '')]);
        $w(['Expenses (net of refunds)', number_format($expensesNet, 2, ',', '')]);
        $w(['Net position', $fmt($netPosition)]);
        $w([]);
        $w(['Date', 'Type', 'Reference', 'Detail', 'Status', 'Amount USD', 'Net effect USD']);
        foreach ($rows as $r) {
            $w($r);
        }
        $w([]);
        $w(['TOTAL', '', '', 'Payouts received minus expenses', '', '', $fmt($netPosition)]);
        fclose($out);
        exit;
    }

    public function deleteTransfer(string $id, string $tid): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $account = Account::findForUser($userId, (int)$id);
        $transfer = $account ? AccountTransfer::findForUser($userId, (int)$tid) : null;
        if (!$account || !$transfer || (int)$transfer['account_id'] !== (int)$account['id']) {
            view('errors/404', [], 404);
        }

        AccountTransfer::remove($userId, (int)$transfer['id']);
        flash('success', (($transfer['kind'] ?? 'transfer') === 'payout' ? 'Payout' : 'Transfer') . ' removed.');
        $this->backTo($account);
    }

    /** One-click archive/restore. Reversible and non-destructive: no typed confirmation. */
    public function toggleActive(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $account = Account::findForUser($userId, (int)$id);
        if (!$account) {
            view('errors/404', [], 404);
        }

        $isActive = (int)$account['is_active'] === 1;
        Account::setActive($userId, (int)$account['id'], !$isActive);
        flash('success', $isActive
            ? 'Account "' . $account['name'] . '" archived — hidden from lists and the dashboard until restored.'
            : 'Account "' . $account['name'] . '" restored.');
        $this->backTo($account);
    }

    /**
     * Parse an optional limit input: '' => null, numeric => float, invalid => 'error'.
     */
    private function optionalLimit(string $raw, array $account): null|float|string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $raw = str_replace(',', '.', $raw);
        if (!is_numeric($raw) || (float)$raw < 0) {
            return 'error';
        }
        return round((float)$raw, 2);
    }

    public function clear(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $account = Account::findForUser($userId, (int)$id);
        if (!$account) {
            view('errors/404', [], 404);
        }

        // Typed confirmation: the broker account number (or the display name).
        $confirm = trim((string)($_POST['confirm'] ?? ''));
        if ($confirm !== (string)$account['broker_account_number'] && $confirm !== (string)$account['name']) {
            flash('error', 'Confirmation failed — type the account\'s broker account number to clear its trades.');
            $this->backTo($account);
        }

        $stats = Journal::wipeForAccount($userId, (int)$account['id']);

        flash('success',
            'Cleared "' . $account['name'] . '": ' . $stats['trades'] . ' trades and '
            . $stats['executions'] . ' fills removed'
            . ($stats['files_removed'] > 0 ? ', ' . $stats['files_removed'] . ' screenshot files deleted' : '')
            . '. The account itself stays — re-importing its exports will refill it.');
        $this->backTo($account);
    }

    /** After account actions, land back on the provider's page. */
    private function backTo(array $account): never
    {
        redirect('/accounts/' . rawurlencode((string)$account['provider']));
    }
}
