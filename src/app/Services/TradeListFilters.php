<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Account;
use App\Models\Tag;

/**
 * Shared parsing/validation of Trades-list query params for both the Trades page
 * and its filtered CSV export, so the export cannot drift from what is displayed.
 */
class TradeListFilters
{
    public const SORTS = ['closed', 'symbol', 'side', 'qty', 'entry', 'exit', 'points', 'gross', 'commission', 'net', 'account'];

    /**
     * @return array{
     *   filters: array<string, mixed>,
     *   sort: string,
     *   dir: string,
     *   tags: array<int, array<string, mixed>>,
     *   accountSel: array<int, int>,
     *   query: array<string, mixed>,
     *   singleDate: string
     * }
     */
    public static function fromRequest(int $userId): array
    {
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

        $sort = (string)($_GET['sort'] ?? 'closed');
        if (!in_array($sort, self::SORTS, true)) {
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

        $query = [];
        if ($accountSel) {
            $query['accounts'] = $accountSel;
        }
        if ($q !== '') {
            $query['q'] = $q;
        }
        if ($filters['instrument_id'] > 0) {
            $query['instrument_id'] = $filters['instrument_id'];
        }
        if ($filters['side'] !== '') {
            $query['side'] = $filters['side'];
        }
        if ($tagId > 0) {
            $query['tag_id'] = $tagId;
        }
        if ($from !== '') {
            $query['from'] = $from;
        }
        if ($to !== '') {
            $query['to'] = $to;
        }
        if ($sort !== 'closed') {
            $query['sort'] = $sort;
        }
        if ($dir !== 'desc' || $sort !== 'closed') {
            $query['dir'] = $dir;
        }

        return [
            'filters' => $filters,
            'sort' => $sort,
            'dir' => $dir,
            'tags' => $tags,
            'accountSel' => $accountSel,
            'query' => $query,
            'singleDate' => ($from !== '' && $from === $to) ? $from : '',
        ];
    }
}
