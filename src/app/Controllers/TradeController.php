<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Account;
use App\Models\DayNote;
use App\Models\Execution;
use App\Models\Instrument;
use App\Models\Tag;
use App\Models\Trade;
use App\Models\TradeScreenshot;

class TradeController
{
    /* ------------------------------------------------------------------
     * Trade list
     * ------------------------------------------------------------------ */

    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        // Multi-account selection (dropdown in the filter bar; none = all).
        // A calendar day drill-down arrives as accounts[] alongside the date.
        $allowedIds = array_map(static fn ($a): int => (int)$a['id'], Account::forUser($userId));
        $accountSel = account_selection($allowedIds);

        $fromRaw = valid_ymd((string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : '';
        $toRaw = valid_ymd((string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : '';
        $legacyDate = valid_ymd((string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : '';
        $from = $fromRaw !== '' ? $fromRaw : $legacyDate;
        $to = $toRaw !== '' ? $toRaw : $legacyDate;
        if ($from !== '' && $to !== '' && strcmp($from, $to) > 0) {
            [$from, $to] = [$to, $from];
            flash('error', 'The start date was after the end date — the range was swapped.');
        }

        $tags = Tag::allForUser($userId);
        $tagIds = array_map(static fn ($t): int => (int)$t['id'], $tags);
        $tagId = (int)($_GET['tag_id'] ?? 0);
        if (!in_array($tagId, $tagIds, true)) {
            $tagId = 0;
        }

        $allowedSorts = ['closed', 'symbol', 'side', 'qty', 'entry', 'exit', 'points', 'gross', 'commission', 'net', 'account'];
        $sort = (string)($_GET['sort'] ?? 'closed');
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'closed';
        }
        $dir = strtolower((string)($_GET['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);

        $filters = [
            'account_id' => 0,
            'account_ids' => $accountSel,
            'instrument_id' => (int)($_GET['instrument_id'] ?? 0),
            'side' => in_array($_GET['side'] ?? '', ['long', 'short'], true) ? (string)$_GET['side'] : '',
            'tag_id' => $tagId,
            'q' => $q,
            'from' => $from,
            'to' => $to,
        ];

        $perPage = 100;
        $totalCount = Trade::filteredCount($userId, $filters);
        $totalPages = max(1, (int)ceil($totalCount / $perPage));
        $page = (int)($_GET['page'] ?? 1);
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        // Query string for pagination/sort/bulk-return links: only validated
        // filters, so links are stable and never reflect arbitrary parameters.
        $pageQuery = [];
        if ($accountSel) {
            $pageQuery['accounts'] = $accountSel;
        }
        if ($q !== '') {
            $pageQuery['q'] = $q;
        }
        if ($filters['instrument_id'] > 0) {
            $pageQuery['instrument_id'] = $filters['instrument_id'];
        }
        if ($filters['side'] !== '') {
            $pageQuery['side'] = $filters['side'];
        }
        if ($tagId > 0) {
            $pageQuery['tag_id'] = $tagId;
        }
        if ($from !== '') {
            $pageQuery['from'] = $from;
        }
        if ($to !== '') {
            $pageQuery['to'] = $to;
        }
        if ($sort !== 'closed') {
            $pageQuery['sort'] = $sort;
        }
        if ($dir !== 'desc' || $sort !== 'closed') {
            $pageQuery['dir'] = $dir;
        }

        $singleDate = ($from !== '' && $from === $to) ? $from : '';
        $returnQuery = $pageQuery;
        if ($page > 1) {
            $returnQuery['page'] = $page;
        }
        $returnTo = '/trades' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');

        view('trades/index', [
            'trades' => Trade::filtered($userId, $filters, $perPage, $offset, $sort, $dir),
            'totals' => Trade::filteredTotals($userId, $filters),
            'filters' => $filters,
            'accountSel' => $accountSel,
            'accounts' => Account::forUser($userId),
            'instruments' => Instrument::all(),
            'tags' => $tags,
            'singleDate' => $singleDate,
            'dayNote' => $singleDate !== '' ? DayNote::find($userId, $singleDate) : null,
            'page' => $page,
            'perPage' => $perPage,
            'totalCount' => $totalCount,
            'totalPages' => $totalPages,
            'pageQuery' => $pageQuery,
            'sort' => $sort,
            'dir' => $dir,
            'returnTo' => $returnTo,
        ]);
    }

    /** Bulk add/remove one existing tag on selected trades. */
    public function bulkTag(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $return = (string)($_POST['return'] ?? '/trades');
        if (!preg_match('#^/trades(?:\?[^\r\n]*)?$#', $return)) {
            $return = '/trades';
        }

        $ids = array_map('intval', (array)($_POST['trade_ids'] ?? []));
        $ids = array_values(array_unique(array_filter($ids, static fn (int $v): bool => $v > 0)));
        $tagId = (int)($_POST['tag_id'] ?? 0);
        $action = (string)($_POST['action'] ?? 'add');
        $tag = $tagId > 0 ? Tag::findForUser($userId, $tagId) : null;

        if (!$tag || !in_array($action, ['add', 'remove'], true)) {
            flash('error', 'Choose one of your existing tags and a valid action.');
            redirect($return);
        }
        if (!$ids) {
            flash('error', 'Select at least one trade first.');
            redirect($return);
        }

        $changed = Tag::bulkApply($userId, $ids, $tagId, $action === 'add');
        $dirWord = $action === 'add' ? 'added to' : 'removed from';
        $msg = $changed === 0
            ? 'No links changed — the selected trades already matched that tag action.'
            : $tag['name'] . ' ' . $dirWord . ' ' . $changed . ' trade' . ($changed === 1 ? '' : 's') . '.';
        flash('success', $msg);
        redirect($return);
    }

    /* ------------------------------------------------------------------
     * Manual entry
     * ------------------------------------------------------------------ */

    public function create(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        view('trades/form', [
            'trade' => null,
            'accounts' => Account::forUser($userId),
            'instruments' => Instrument::forForm(),
            'old' => $this->defaultOld(),
            'errors' => [],
            'tagSuggestions' => Tag::namesForUser($userId),
        ]);
    }

    public function store(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $in = $this->collectInput();
        [$fields, $errors] = $this->validateInput($in, $userId);

        if ($errors) {
            view('trades/form', [
                'trade' => null,
                'accounts' => Account::forUser($userId),
                'instruments' => Instrument::forForm((int)$in['instrument_id']),
                'old' => $in,
                'errors' => $errors,
                'tagSuggestions' => Tag::namesForUser($userId),
            ]);
        }

        $tradeId = Trade::createManual($userId, $fields);
        Tag::syncForTrade($userId, $tradeId, $this->parseTags($in['tags']));
        $this->storeScreenshots($tradeId);

        flash('success', 'Trade added.');
        redirect('/trades/' . $tradeId);
    }

    public function edit(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        $trade = Trade::findForUser($userId, (int)$id);
        if (!$trade) {
            view('errors/404', [], 404);
        }

        $tagNames = [];
        foreach (Tag::forTrade((int)$trade['id']) as $tag) {
            $tagNames[] = $tag['name'];
        }

        view('trades/form', [
            'trade' => $trade,
            'accounts' => Account::forUser($userId),
            'instruments' => Instrument::forForm((int)$trade['instrument_id']),
            'old' => $this->oldFromTrade($trade, $tagNames),
            'errors' => [],
            'tagSuggestions' => Tag::namesForUser($userId),
        ]);
    }

    public function update(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $trade = Trade::findForUser($userId, (int)$id);
        if (!$trade) {
            view('errors/404', [], 404);
        }

        $imported = $trade['created_from'] === 'import';
        $in = $this->collectInput();

        if ($imported) {
            // Numbers come from the raw executions — only journal fields are editable.
            $fields = ['notes' => $in['notes']];
            $errors = [];
        } else {
            [$fields, $errors] = $this->validateInput($in, $userId);
        }

        if ($errors) {
            view('trades/form', [
                'trade' => $trade,
                'accounts' => Account::forUser($userId),
                'instruments' => Instrument::forForm((int)$trade['instrument_id']),
                'old' => $in,
                'errors' => $errors,
                'tagSuggestions' => Tag::namesForUser($userId),
            ]);
        }

        Trade::updateManual($trade, $fields);
        Tag::syncForTrade($userId, (int)$trade['id'], $this->parseTags($in['tags']));
        $this->storeScreenshots((int)$trade['id']);

        flash('success', 'Trade updated.');
        redirect('/trades/' . (int)$trade['id']);
    }

    /* ------------------------------------------------------------------
     * Detail / delete
     * ------------------------------------------------------------------ */

    public function show(string $id): void
    {
        $user = require_login();
        $trade = Trade::findForUser((int)$user['id'], (int)$id);
        if (!$trade) {
            view('errors/404', [], 404);
        }

        view('trades/show', [
            'trade' => $trade,
            'fills' => $trade['created_from'] === 'import' ? Execution::forTrade((int)$trade['id']) : [],
            'tags' => Tag::forTrade((int)$trade['id']),
            'screenshots' => TradeScreenshot::forTrade((int)$trade['id']),
        ]);
    }

    public function destroy(string $id): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $trade = Trade::findForUser($userId, (int)$id);
        if (!$trade) {
            view('errors/404', [], 404);
        }

        foreach (TradeScreenshot::forTrade((int)$trade['id']) as $shot) {
            @unlink(UPLOAD_PATH . '/' . $shot['filename']);
        }
        Trade::deleteForUser($userId, (int)$trade['id']);

        $imported = $trade['created_from'] === 'import';
        flash('success', 'Trade deleted.' . ($imported ? ' Its raw fills remain in the journal and will not be re-imported.' : ''));
        redirect('/trades');
    }

    public function deleteScreenshot(string $id, string $sid): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $trade = Trade::findForUser($userId, (int)$id);
        $shot = $trade ? TradeScreenshot::find((int)$sid) : null;
        if (!$trade || !$shot || (int)$shot['trade_id'] !== (int)$trade['id']) {
            view('errors/404', [], 404);
        }

        @unlink(UPLOAD_PATH . '/' . $shot['filename']);
        TradeScreenshot::remove((int)$shot['id']);

        flash('success', 'Screenshot removed.');
        redirect('/trades/' . (int)$trade['id']);
    }

    /**
     * Serve a screenshot from outside the web root, access-checked.
     */
    public function serveScreenshot(string $filename): void
    {
        $user = require_login();

        if (!preg_match('/^[a-f0-9]{32}\.(png|jpe?g|gif|webp)$/i', $filename)) {
            view('errors/404', [], 404);
        }

        $shot = TradeScreenshot::findByFilename($filename);
        if (!$shot) {
            view('errors/404', [], 404);
        }

        $trade = Trade::findForUser((int)$user['id'], (int)$shot['trade_id']);
        if (!$trade && $user['role'] !== 'admin') {
            view('errors/404', [], 404);
        }

        $path = UPLOAD_PATH . '/' . $filename;
        if (!is_file($path)) {
            view('errors/404', [], 404);
        }

        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
        header('Content-Length: ' . (string)filesize($path));
        header('Cache-Control: private, max-age=86400');
        readfile($path);
        exit;
    }

    /* ------------------------------------------------------------------
     * Validation / helpers
     * ------------------------------------------------------------------ */

    /** @return array<string, string> */
    private function defaultOld(): array
    {
        return [
            'account_id' => '0', 'instrument_id' => '0', 'side' => 'long', 'quantity' => '1',
            'entry_price' => '', 'stop_price' => '', 'commission' => '0',
            'entry_date' => '', 'entry_time' => '', 'exit_date' => '', 'exit_time' => '', 'exit_price' => '',
            'tags' => '', 'notes' => '',
        ];
    }

    /** @param array<string, mixed> $trade @param string[] $tagNames */
    private function oldFromTrade(array $trade, array $tagNames): array
    {
        return [
            'account_id' => (string)$trade['account_id'],
            'instrument_id' => (string)$trade['instrument_id'],
            'side' => (string)$trade['side'],
            'quantity' => (string)$trade['quantity'],
            'entry_price' => self::inputPrice($trade['entry_price']),
            'stop_price' => $trade['stop_price'] !== null ? self::inputPrice($trade['stop_price']) : '',
            'commission' => self::inputPrice($trade['commission']),
            'entry_date' => ny_time($trade['entry_at'], 'Y-m-d'),
            'entry_time' => ny_time($trade['entry_at'], 'H:i'),
            'exit_date' => $trade['exit_at'] !== null ? ny_time($trade['exit_at'], 'Y-m-d') : '',
            'exit_time' => $trade['exit_at'] !== null ? ny_time($trade['exit_at'], 'H:i') : '',
            'exit_price' => $trade['exit_price'] !== null ? self::inputPrice($trade['exit_price']) : '',
            'tags' => implode(', ', $tagNames),
            'notes' => (string)($trade['notes'] ?? ''),
        ];
    }

    private static function inputPrice(mixed $value): string
    {
        return rtrim(rtrim(sprintf('%.4F', (float)$value), '0'), '.');
    }

    /** @return array<string, string> */
    private function collectInput(): array
    {
        return [
            'account_id' => (string)($_POST['account_id'] ?? '0'),
            'instrument_id' => (string)($_POST['instrument_id'] ?? '0'),
            'side' => ($_POST['side'] ?? '') === 'short' ? 'short' : 'long',
            'quantity' => trim((string)($_POST['quantity'] ?? '')),
            'entry_price' => trim((string)($_POST['entry_price'] ?? '')),
            'stop_price' => trim((string)($_POST['stop_price'] ?? '')),
            'commission' => trim((string)($_POST['commission'] ?? '')),
            'entry_date' => trim((string)($_POST['entry_date'] ?? '')),
            'entry_time' => trim((string)($_POST['entry_time'] ?? '')),
            'exit_date' => trim((string)($_POST['exit_date'] ?? '')),
            'exit_time' => trim((string)($_POST['exit_time'] ?? '')),
            'exit_price' => trim((string)($_POST['exit_price'] ?? '')),
            'tags' => trim((string)($_POST['tags'] ?? '')),
            'notes' => trim((string)($_POST['notes'] ?? '')),
        ];
    }

    /**
     * Validate raw input and compute derived trade fields.
     *
     * @param array<string, string> $in
     * @return array{0: array<string, mixed>|null, 1: string[]}
     */
    private function validateInput(array $in, int $userId): array
    {
        $errors = [];

        $accountId = (int)$in['account_id'];
        $validAccount = false;
        foreach (Account::forUser($userId) as $a) {
            if ((int)$a['id'] === $accountId) {
                $validAccount = true;
                break;
            }
        }
        if (!$validAccount) {
            $errors[] = 'Choose a valid account.';
        }

        $instrument = Instrument::find((int)$in['instrument_id']);
        if (!$instrument) {
            $errors[] = 'Choose a valid instrument.';
        }

        $qty = (int)$in['quantity'];
        if ($qty < 1) {
            $errors[] = 'Quantity must be at least 1 contract.';
        }

        $entryPrice = $this->decimal($in['entry_price']);
        if ($entryPrice === null || $entryPrice <= 0) {
            $errors[] = 'A valid entry price is required.';
        }

        $entryAt = $this->toUtc($in['entry_date'], $in['entry_time']);
        if ($entryAt === null) {
            $errors[] = 'A valid entry date and time are required.';
        }

        // Exit: all three fields or none (none = open trade).
        $hasExit = $in['exit_price'] !== '' || $in['exit_date'] !== '' || $in['exit_time'] !== '';
        $exitPrice = null;
        $exitAt = null;
        if ($hasExit) {
            $exitPrice = $this->decimal($in['exit_price']);
            if ($exitPrice === null || $exitPrice <= 0) {
                $errors[] = 'A valid exit price is required to close the trade (or leave all exit fields empty for an open trade).';
            }
            $exitAt = $this->toUtc($in['exit_date'], $in['exit_time']);
            if ($exitAt === null) {
                $errors[] = 'A valid exit date and time are required to close the trade.';
            } elseif ($entryAt !== null && strcmp($exitAt, $entryAt) < 0) {
                $errors[] = 'The exit time cannot be before the entry time.';
            }
        }

        $stopPrice = null;
        if ($in['stop_price'] !== '') {
            $stopPrice = $this->decimal($in['stop_price']);
            if ($stopPrice === null || $stopPrice <= 0) {
                $errors[] = 'Invalid stop price.';
            }
        }

        $commission = 0.0;
        if ($in['commission'] !== '') {
            $commission = $this->decimal($in['commission']);
            if ($commission === null || $commission < 0) {
                $errors[] = 'Invalid commission.';
            }
        }

        if ($errors || !$instrument) {
            return [null, $errors];
        }

        $pointValue = (float)$instrument['point_value'];
        $points = 0.0;
        $gross = 0.0;
        $net = 0.0;
        $rMultiple = null;
        if ($hasExit && $exitPrice !== null) {
            $points = $in['side'] === 'long' ? $exitPrice - $entryPrice : $entryPrice - $exitPrice;
            $gross = round($points * $pointValue * $qty, 2);
            $net = round($gross - round($commission, 2), 2);
            if ($stopPrice !== null) {
                $risk = abs($entryPrice - $stopPrice) * $pointValue * $qty;
                if ($risk > 0) {
                    $rMultiple = round($net / $risk, 2);
                }
            }
        }

        $fields = [
            'account_id' => $accountId,
            'instrument_id' => (int)$instrument['id'],
            'raw_symbol' => (string)$instrument['symbol'],
            'side' => $in['side'],
            'quantity' => $qty,
            'entry_price' => $entryPrice,
            'exit_price' => $exitPrice,
            'entry_at' => $entryAt,
            'exit_at' => $exitAt,
            'is_open' => $hasExit ? 0 : 1,
            'stop_price' => $stopPrice,
            'points' => round($points, 4),
            'gross_pnl' => $gross,
            'commission' => round($commission, 2),
            'net_pnl' => $net,
            'r_multiple' => $rMultiple,
            'notes' => $in['notes'],
        ];

        return [$fields, []];
    }

    /** @return string[] */
    private function parseTags(string $raw): array
    {
        $names = [];
        foreach (explode(',', $raw) as $name) {
            $name = trim($name);
            if ($name !== '') {
                $names[] = mb_substr($name, 0, 50);
            }
        }
        return array_slice(array_values(array_unique($names)), 0, 10);
    }

    /** Interpret a New York date + time pair, return UTC "Y-m-d H:i:s". */
    private function toUtc(string $date, string $time): ?string
    {
        if (!valid_ymd($date) || !preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d G:i', $date . ' ' . $time, new \DateTimeZone('America/New_York'));
        $lastErrors = \DateTimeImmutable::getLastErrors();
        if ($dt === false || ($lastErrors && ($lastErrors['warning_count'] > 0 || $lastErrors['error_count'] > 0))) {
            return null;
        }
        return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** Accept "1234.5" or "1234,5". */
    private function decimal(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $raw = str_replace(',', '.', $raw);
        if (!is_numeric($raw)) {
            return null;
        }
        return (float)$raw;
    }

    /** Move uploaded screenshot images into storage and register them. */
    private function storeScreenshots(int $tradeId): void
    {
        $files = $_FILES['screenshots'] ?? null;
        if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
            return;
        }

        $typeMap = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $count = min(count($files['name']), 5);

        for ($i = 0; $i < $count; $i++) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            if (($files['size'][$i] ?? 0) > 5 * 1024 * 1024) {
                continue;
            }
            $info = @getimagesize($files['tmp_name'][$i]);
            if (!$info || !isset($typeMap[$info[2]])) {
                continue;
            }
            $filename = bin2hex(random_bytes(16)) . '.' . $typeMap[$info[2]];
            if (move_uploaded_file($files['tmp_name'][$i], UPLOAD_PATH . '/' . $filename)) {
                TradeScreenshot::add($tradeId, $filename);
            }
        }
    }
}
