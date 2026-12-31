<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\AccountLeadHistory;
use App\Models\Trade;
use App\Services\LeadTimeline;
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

        $analysis = TradeReview::analyze($trades, $limit);
        $segmentAccountIds = array_values(array_unique(array_map(
            static fn (array $s): int => (int)$s['account_id'],
            $segments
        )));
        $showAccountColumn = $scopeAccountId === 0 && count($segmentAccountIds) > 1;

        view('review/index', [
            'leadHistory' => $timeline,
            'currentLead' => $currentLead,
            'scopeAccounts' => $scopeAccounts,
            'scopeAccountId' => $scopeAccountId,
            'scopeKey' => $scopeKey,
            'segments' => $segments,
            'showAccountColumn' => $showAccountColumn,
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
            'best' => $analysis['best'],
            'worst' => $analysis['worst'],
        ]);
    }
}
