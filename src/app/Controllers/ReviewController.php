<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\AccountLeadHistory;
use App\Models\Trade;
use App\Models\UserTablePreference;
use App\Services\LeadTimeline;
use App\Services\TableColumnLayout;
use App\Services\TradeReview;

/**
 * Trade Review: best and worst closed trades for a period, scoped to the
 * copy-trading lead account effective at the time (or one chosen lead account).
 */
class ReviewController
{
    private const PRESET_LABELS = [
        'today' => 'Today',
        '7d' => '7D',
        '30d' => '30D',
        'mtd' => 'MTD',
        'ytd' => 'YTD',
        'all' => 'All',
    ];

    /**
     * Review table column metadata in the user-requested default order.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function columns(): array
    {
        return [
            'closed' => ['label' => 'Closed'],
            'account' => ['label' => 'Account'],
            'symbol' => ['label' => 'Symbol'],
            'side' => ['label' => 'Side'],
            'qty' => ['label' => 'QTY', 'num' => true],
            'points' => ['label' => 'Points', 'num' => true],
            'entry' => ['label' => 'Entry', 'num' => true],
            'exit' => ['label' => 'Exit', 'num' => true],
            'duration' => ['label' => 'Duration', 'num' => true],
            'net_pnl' => ['label' => 'Net P&L', 'num' => true, 'strong' => true],
            'commissions' => ['label' => 'Comm.', 'num' => true],
            'gross_pnl' => ['label' => 'Gross', 'num' => true],
            'r_multiple' => ['label' => 'R', 'num' => true],
            'tags' => ['label' => 'Tags'],
            'notes' => ['label' => 'Notes'],
            'rank' => ['label' => '#', 'num' => true],
        ];
    }

    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        $et = new \DateTimeZone('America/New_York');
        $todayEt = (new \DateTimeImmutable('now', $et))->format('Y-m-d');

        $presetParam = (string)($_GET['preset'] ?? '');
        $fromRaw = trim((string)($_GET['from'] ?? ''));
        $toRaw = trim((string)($_GET['to'] ?? ''));
        $from = '';
        $to = '';
        $activePreset = '30d';
        if ($fromRaw !== '' || $toRaw !== '') {
            $from = valid_ymd($fromRaw) ? $fromRaw : '';
            $to = valid_ymd($toRaw) ? $toRaw : '';
            if ($from !== '' && $to !== '' && strcmp($from, $to) > 0) {
                [$from, $to] = [$to, $from];
                flash('error', 'The start date was after the end date — the range was swapped.');
            }
            $activePreset = ($from === '' && $to === '') ? 'all' : 'custom';
        } elseif (array_key_exists($presetParam, self::PRESET_LABELS)) {
            $activePreset = $presetParam;
            $bounds = dashboard_preset_bounds($presetParam, $todayEt);
            if ($bounds !== null) {
                [$from, $to] = $bounds;
            }
        } else {
            $bounds = dashboard_preset_bounds('30d', $todayEt);
            if ($bounds !== null) {
                [$from, $to] = $bounds;
            }
        }

        if ($activePreset === 'all') {
            $periodLabel = 'All-time';
        } elseif ($activePreset === 'today') {
            $periodLabel = 'Today (' . $todayEt . ' ET)';
        } elseif ($activePreset === 'custom') {
            $periodLabel = 'Period ' . ($from !== '' ? $from : 'start') . ' to ' . ($to !== '' ? $to : 'today') . ' (ET)';
        } else {
            $periodLabel = self::PRESET_LABELS[$activePreset] . ' (' . $from . ' to ' . $to . ' ET)';
        }

        $limitRaw = (string)($_GET['n'] ?? '10');
        $limit = array_key_exists($limitRaw, TradeReview::LIMITS) ? (int)$limitRaw : 10;
        if (!array_key_exists($limit, TradeReview::LIMITS)) {
            $limit = 10;
        }

        $timeline = LeadTimeline::decorate(AccountLeadHistory::forUser($userId));
        $currentLead = LeadTimeline::current($timeline);

        // Historical/current lead accounts available as an explicit scope.
        $scopeAccounts = [];
        foreach ($timeline as $entry) {
            $aid = (int)$entry['account_id'];
            if (!isset($scopeAccounts[$aid])) {
                $scopeAccounts[$aid] = [
                    'id' => $aid,
                    'name' => (string)$entry['account_name'],
                    'provider' => (string)$entry['provider'],
                    'is_active' => (int)$entry['is_active'],
                    'effective_from' => (string)$entry['effective_from'],
                ];
            }
        }

        $scopeRaw = (string)($_GET['scope'] ?? 'history');
        $scopeAccountId = 0;
        if (preg_match('/^account_(\d+)$/', $scopeRaw, $m) === 1) {
            $candidate = (int)$m[1];
            if (isset($scopeAccounts[$candidate])) {
                $scopeAccountId = $candidate;
            }
        }
        $scopeKey = $scopeAccountId > 0 ? 'account_' . $scopeAccountId : 'history';

        $trades = [];
        $segments = [];
        $uncoveredBefore = '';
        if ($timeline) {
            if ($scopeAccountId > 0) {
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
                $trades = Trade::closedForReview($userId, $scopeAccountId, $startUtc, $endUtc);
            } else {
                $segments = LeadTimeline::clip($timeline, $from, $to, $todayEt);
                $earliest = (string)$timeline[0]['effective_from'];
                if ($from !== '' && strcmp($from, $earliest) < 0) {
                    $uncoveredBefore = $earliest;
                }
                foreach ($segments as $seg) {
                    $startBounds = et_day_bounds_utc((string)$seg['from']);
                    $endBounds = et_day_bounds_utc((string)$seg['to']);
                    if ($startBounds === null || $endBounds === null) {
                        continue;
                    }
                    $rows = Trade::closedForReview($userId, (int)$seg['account_id'], $startBounds[0], $endBounds[1]);
                    foreach ($rows as $row) {
                        $trades[] = $row;
                    }
                }
            }
        }

        $columnsMeta = self::columns();
        $bestSortRaw = (string)($_GET['best_sort'] ?? '');
        $bestSortValid = $bestSortRaw !== '' && isset($columnsMeta[$bestSortRaw]);
        $bestSort = $bestSortValid ? $bestSortRaw : 'net_pnl';
        $bestDirRaw = (string)($_GET['best_dir'] ?? '');
        $bestDir = in_array($bestDirRaw, ['asc', 'desc'], true)
            ? $bestDirRaw
            : ($bestSortValid ? TradeReview::defaultDir($bestSort) : 'desc');

        $worstSortRaw = (string)($_GET['worst_sort'] ?? '');
        $worstSortValid = $worstSortRaw !== '' && isset($columnsMeta[$worstSortRaw]);
        $worstSort = $worstSortValid ? $worstSortRaw : 'net_pnl';
        $worstDirRaw = (string)($_GET['worst_dir'] ?? '');
        $worstDir = in_array($worstDirRaw, ['asc', 'desc'], true)
            ? $worstDirRaw
            : ($worstSortValid ? TradeReview::defaultDir($worstSort) : 'asc');

        $analysis = TradeReview::analyze($trades, $limit);
        $bestRows = TradeReview::sortRows($analysis['best'], $bestSort, $bestDir);
        $worstRows = TradeReview::sortRows($analysis['worst'], $worstSort, $worstDir);

        $savedColumns = UserTablePreference::get($userId, 'review_trades', 'columns');
        $columnLayout = TableColumnLayout::normalize($savedColumns, array_keys($columnsMeta));

        $baseQuery = [];
        if ($activePreset === 'custom') {
            if ($from !== '') {
                $baseQuery['from'] = $from;
            }
            if ($to !== '') {
                $baseQuery['to'] = $to;
            }
        } else {
            $baseQuery['preset'] = $activePreset;
        }
        if ($scopeAccountId > 0) {
            $baseQuery['scope'] = 'account_' . $scopeAccountId;
        }
        if ($limit !== 10) {
            $baseQuery['n'] = (string)$limit;
        }
        $returnQuery = array_merge($baseQuery, [
            'best_sort' => $bestSort,
            'best_dir' => $bestDir,
            'worst_sort' => $worstSort,
            'worst_dir' => $worstDir,
        ]);
        $returnPath = '/review?' . http_build_query($returnQuery);

        view('review/index', [
            'leadHistory' => $timeline,
            'currentLead' => $currentLead,
            'scopeAccounts' => $scopeAccounts,
            'scopeAccountId' => $scopeAccountId,
            'scopeKey' => $scopeKey,
            'segments' => $segments,
            'uncoveredBefore' => $uncoveredBefore,
            'presetLabels' => self::PRESET_LABELS,
            'activePreset' => $activePreset,
            'from' => $from,
            'to' => $to,
            'todayEt' => $todayEt,
            'periodLabel' => $periodLabel,
            'limit' => $limit,
            'limits' => TradeReview::LIMITS,
            'summary' => $analysis['summary'],
            'best' => $bestRows,
            'worst' => $worstRows,
            'bestSort' => $bestSort,
            'bestDir' => $bestDir,
            'worstSort' => $worstSort,
            'worstDir' => $worstDir,
            'baseQuery' => $baseQuery,
            'columnMeta' => $columnsMeta,
            'columnLayout' => $columnLayout,
            'returnPath' => $returnPath,
        ]);
    }

    /** Save or reset the user's Review column order/visibility. */
    public function updateColumns(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $returnPath = (string)($_POST['return'] ?? '/review');
        if (preg_match('#^/review(?:\?[^\r\n]*)?$#', $returnPath) !== 1) {
            $returnPath = '/review';
        }
        $action = (string)($_POST['action'] ?? 'save');
        $wantsJson = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
            || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

        if ($action === 'reset') {
            UserTablePreference::forget($userId, 'review_trades', 'columns');
            if ($wantsJson) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => true]);
                return;
            }
            flash('success', 'Review column layout reset to default.');
            redirect($returnPath);
        }

        $columnsMeta = self::columns();
        $orderRaw = (string)($_POST['order'] ?? '');
        $visible = is_array($_POST['visible'] ?? null) ? $_POST['visible'] : [];
        $saved = [];
        $seen = [];
        $visibleCount = 0;
        foreach (explode(',', $orderRaw) as $key) {
            $key = trim($key);
            if (!isset($columnsMeta[$key]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $isVisible = !empty($visible[$key]);
            if ($isVisible) {
                $visibleCount++;
            }
            $saved[] = ['key' => $key, 'visible' => $isVisible];
        }
        if (!$saved || $visibleCount === 0) {
            $message = !$saved ? 'Could not read the column order.' : 'Keep at least one column visible.';
            if ($wantsJson) {
                http_response_code(422);
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'error' => $message]);
                return;
            }
            flash('error', $message . ' Nothing saved.');
            redirect($returnPath);
        }
        $layout = TableColumnLayout::normalize($saved, array_keys($columnsMeta));
        UserTablePreference::set($userId, 'review_trades', 'columns', $layout);
        if ($wantsJson) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'layout' => $layout]);
            return;
        }
        flash('success', 'Review column layout saved.');
        redirect($returnPath);
    }
}
