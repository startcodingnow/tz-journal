<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Instrument;
use App\Models\Projection;
use App\Models\UserTablePreference;
use App\Services\ProjectionAdvisor;
use App\Services\ProjectionEngine;

/**
 * Projections: scenario forecast for the live account and active prop accounts.
 *
 * Scenarios are saved per user in user_table_preferences (table_key
 * "projections", pref_key "scenario"). Real active accounts are discovered
 * automatically; hypothetical future accounts live only in the scenario.
 */
class ProjectionController
{
    private const PREF_TABLE = 'projections';
    private const PREF_KEY = 'scenario';

    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        $base = $this->loadBase($userId);
        $saved = UserTablePreference::get($userId, self::PREF_TABLE, self::PREF_KEY);
        $scenario = is_array($saved) ? $saved : [];
        $ctx = $this->applyScenario($base, $scenario);
        $results = $this->runEngine($ctx);
        $this->renderIndex($ctx, $results);
    }

    public function save(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        if ((string)($_POST['action'] ?? '') === 'reset') {
            UserTablePreference::forget($userId, self::PREF_TABLE, self::PREF_KEY);
            flash('success', 'Projection scenario reset to defaults.');
            redirect('/projections');
        }

        $base = $this->loadBase($userId);
        $scenario = $this->parsePost($_POST, $base);
        UserTablePreference::set($userId, self::PREF_TABLE, self::PREF_KEY, $scenario);
        redirect('/projections');
    }

    public function preview(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();
        header('Content-Type: text/html; charset=utf-8');

        $base = $this->loadBase($userId);
        $scenario = $this->parsePost($_POST, $base);
        UserTablePreference::set($userId, self::PREF_TABLE, self::PREF_KEY, $scenario);
        $ctx = $this->applyScenario($base, $scenario);
        $results = $this->runEngine($ctx);
        view('projections/_results', ['results' => $results]);
    }

    /**
     * @param array<string, mixed> $ctx
     * @param array<string, mixed> $results
     */
    private function renderIndex(array $ctx, array $results): void
    {
        view('projections/index', [
            'form' => $ctx['form'],
            'results' => $results,
            'plans' => ProjectionEngine::planOptions(),
            'instruments' => $ctx['instruments'],
            'defaultInstrumentId' => $ctx['default_instrument_id'],
            'asOf' => $ctx['as_of'],
            'historyStart' => ProjectionEngine::TIMELINE_START,
            'leadEarliest' => $ctx['lead_earliest'] ?? ProjectionEngine::TIMELINE_START,
            'riskOptions' => ProjectionAdvisor::riskOptions(),
        ]);
    }

    /**
     * Discover active non-sim accounts and default scenario data.
     *
     * @return array<string, mixed>
     */
    private function loadBase(int $userId): array
    {
        $et = new \DateTimeZone('America/New_York');
        $asOf = (new \DateTimeImmutable('now', $et))->format('Y-m-d');
        $historyStart = ProjectionEngine::TIMELINE_START;
        $defaultEnd = ProjectionEngine::DEFAULT_END;
        if (strcmp($defaultEnd, $asOf) < 0) {
            $defaultEnd = $asOf;
        }
        $leadTimeline = Projection::leadTimeline($userId);
        $leadEarliest = $historyStart;
        if ($leadTimeline) {
            $candidate = (string)($leadTimeline[0]['effective_from'] ?? '');
            if (ProjectionEngine::validDate($candidate)) {
                $leadEarliest = $candidate;
            }
        }

        $instruments = [];
        $instrumentRows = Instrument::all();
        $defaultInstrumentId = 0;
        foreach ($instrumentRows as $inst) {
            $id = (int)$inst['id'];
            $instruments[$id] = [
                'id' => $id,
                'symbol' => (string)$inst['symbol'],
                'point_value' => (float)$inst['point_value'],
            ];
            if ($defaultInstrumentId === 0 || strcasecmp((string)$inst['symbol'], 'MNQ') === 0) {
                $defaultInstrumentId = $id;
            }
        }
        if ($defaultInstrumentId === 0 && $instruments) {
            $defaultInstrumentId = (int)array_key_first($instruments);
        }

        $accountRows = Projection::activeAccounts($userId);
        $ids = array_map(static fn (array $a): int => (int)$a['id'], $accountRows);
        $tradeData = Projection::tradeData($userId, $ids, $historyStart, $asOf);
        $transferData = Projection::transfersData($userId, $ids, $historyStart, $asOf);

        $realAccounts = [];
        $activeSampleDays = 0;
        $activeSampleTrades = 0;
        foreach ($accountRows as $account) {
            $id = (int)$account['id'];
            $info = $tradeData[$id] ?? [
                'first_date' => null,
                'latest' => null,
                'daily' => [],
                'history' => [],
            ];
            $detectedPlan = ProjectionEngine::detectPlan($account);
            $planDefaultStart = ProjectionEngine::planDefaultBalance($detectedPlan);
            $startingBalance = $account['starting_balance'] !== null
                ? (float)$account['starting_balance']
                : $planDefaultStart;
            $anchorDefault = round($startingBalance + (float)$account['net_pnl'] + (float)$account['transfers_net'], 2);

            $createdEt = (new \DateTimeImmutable((string)$account['created_at'], new \DateTimeZone('UTC')))
                ->setTimezone($et)->format('Y-m-d');
            $startCandidate = $info['first_date'] !== null ? (string)$info['first_date'] : $createdEt;
            $startDate = strcmp($startCandidate, $historyStart) < 0 ? $historyStart : $startCandidate;
            if (strcmp($startDate, $asOf) > 0) {
                $startDate = $asOf;
            }

            $latest = is_array($info['latest']) ? $info['latest'] : null;
            $defaultInst = $latest !== null && isset($instruments[(int)$latest['instrument_id']])
                ? (int)$latest['instrument_id']
                : $defaultInstrumentId;
            $defaultContracts = $latest !== null && (int)$latest['quantity'] > 0
                ? (int)$latest['quantity']
                : 1;
            $defaultSteps = ProjectionEngine::normalizeSteps(
                [[
                    'from' => $startDate,
                    'contracts' => $defaultContracts,
                    'instrument_id' => $defaultInst,
                ]],
                $startDate,
                $defaultInst,
                $instruments
            );

            $actualDaily = [];
            foreach ($info['daily'] as $date => $day) {
                $actualDaily[(string)$date] = [
                    'net' => (float)($day['net'] ?? 0.0),
                    'points' => (float)($day['points'] ?? 0.0),
                    'fee1' => (float)($day['fee1'] ?? 0.0),
                    'trades' => (int)($day['trades'] ?? 0),
                ];
            }

            $tradeCount = 0;
            foreach ($info['daily'] as $day) {
                $tradeCount += (int)($day['trades'] ?? 0);
            }
            $activeSampleDays += count($info['history']);
            $activeSampleTrades += $tradeCount;
            $realAccounts[] = [
                'key' => 'real_' . $id,
                'id' => $id,
                'name' => (string)$account['name'],
                'provider' => (string)$account['provider'],
                'account_type' => (string)($account['account_type'] ?? ''),
                'detected_plan' => $detectedPlan,
                'plan' => $detectedPlan,
                'anchor_default' => $anchorDefault,
                'anchor_balance' => $anchorDefault,
                'start_date' => $startDate,
                'default_contracts' => $defaultContracts,
                'default_instrument_id' => $defaultInst,
                'steps' => $defaultSteps,
                'actual_daily' => $actualDaily,
                'actual_transfers' => $transferData[$id] ?? [],
                'history' => $info['history'],
                'history_days' => count($info['history']),
                'trade_count' => $tradeCount,
            ];
        }

        return [
            'user_id' => $userId,
            'as_of' => $asOf,
            'history_start' => $historyStart,
            'lead_earliest' => $leadEarliest,
            'active_sample_days' => $activeSampleDays,
            'active_sample_trades' => $activeSampleTrades,
            'default_end' => $defaultEnd,
            'instruments' => $instruments,
            'default_instrument_id' => $defaultInstrumentId,
            'real_accounts' => $realAccounts,
            'plans' => ProjectionEngine::plans(),
        ];
    }

    /**
     * Merge a saved/posted scenario over the discovered base accounts.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function applyScenario(array $base, array $scenario): array
    {
        $instruments = (array)$base['instruments'];
        $defaultInstrumentId = (int)$base['default_instrument_id'];
        $asOf = (string)$base['as_of'];
        $savedEnd = trim((string)($scenario['end'] ?? ''));
        $end = ProjectionEngine::validDate($savedEnd) && strcmp($savedEnd, $asOf) >= 0
            ? $savedEnd
            : (string)$base['default_end'];

        $savedAccounts = is_array($scenario['accounts'] ?? null) ? $scenario['accounts'] : [];
        $plans = ProjectionEngine::plans();
        $riskLimitRaw = $scenario['risk_limit'] ?? ProjectionAdvisor::DEFAULT_RISK_LIMIT;
        $riskLimit = is_numeric($riskLimitRaw) ? (float)$riskLimitRaw : ProjectionAdvisor::DEFAULT_RISK_LIMIT;
        if (!in_array($riskLimit, ProjectionAdvisor::riskOptions(), true)) {
            $riskLimit = ProjectionAdvisor::DEFAULT_RISK_LIMIT;
        }
        $sampleModes = ['lead_full', 'lead_dec', 'active_dec', 'lead_custom'];
        $sampleModeRaw = (string)($scenario['sample_mode'] ?? 'lead_full');
        $sampleMode = in_array($sampleModeRaw, $sampleModes, true) ? $sampleModeRaw : 'lead_full';
        $leadEarliest = (string)($base['lead_earliest'] ?? ProjectionEngine::TIMELINE_START);
        if (!ProjectionEngine::validDate($leadEarliest)) {
            $leadEarliest = ProjectionEngine::TIMELINE_START;
        }
        $sampleFromRaw = trim((string)($scenario['sample_from'] ?? ''));
        $customFrom = ProjectionEngine::validDate($sampleFromRaw) ? $sampleFromRaw : $leadEarliest;
        if (strcmp($customFrom, $leadEarliest) < 0) {
            $customFrom = $leadEarliest;
        }
        if (strcmp($customFrom, $asOf) > 0) {
            $customFrom = $asOf;
        }
        $sampleFrom = match ($sampleMode) {
            'lead_full' => $leadEarliest,
            'lead_dec', 'active_dec' => ProjectionEngine::TIMELINE_START,
            'lead_custom' => $customFrom,
        };
        if (strcmp($sampleFrom, $asOf) > 0) {
            $sampleFrom = $asOf;
        }

        $engineAccounts = [];
        $realForm = [];
        foreach ((array)$base['real_accounts'] as $acc) {
            $key = (string)$acc['key'];
            $saved = is_array($savedAccounts[$key] ?? null) ? $savedAccounts[$key] : [];
            $plan = (string)($saved['plan'] ?? $acc['detected_plan']);
            if (!isset($plans[$plan])) {
                $plan = (string)$acc['detected_plan'];
            }
            $anchor = isset($saved['anchor_balance']) && is_numeric($saved['anchor_balance'])
                ? round((float)$saved['anchor_balance'], 2)
                : (float)$acc['anchor_default'];
            $steps = ProjectionEngine::normalizeSteps(
                is_array($saved['steps'] ?? null) ? $saved['steps'] : [],
                (string)$acc['start_date'],
                (int)$acc['default_instrument_id'],
                $instruments
            );
            if (!is_array($saved['steps'] ?? null) || !$saved['steps']) {
                $steps = $acc['steps'];
            }
            $engineAccounts[] = [
                'key' => $key,
                'name' => $acc['name'],
                'provider' => $acc['provider'],
                'plan' => $plan,
                'is_planned' => false,
                'start_date' => $acc['start_date'],
                'anchor_balance' => $anchor,
                'default_contracts' => $acc['default_contracts'],
                'default_instrument_id' => $acc['default_instrument_id'],
                'steps' => $steps,
                'actual_daily' => $acc['actual_daily'],
                'actual_transfers' => $acc['actual_transfers'],
                'history' => $acc['history'],
            ];
            $realForm[] = [
                'key' => $key,
                'id' => $acc['id'],
                'name' => $acc['name'],
                'provider' => $acc['provider'],
                'account_type' => $acc['account_type'],
                'plan' => $plan,
                'detected_plan' => $acc['detected_plan'],
                'anchor_balance' => $anchor,
                'anchor_default' => $acc['anchor_default'],
                'start_date' => $acc['start_date'],
                'steps' => $steps,
                'history_days' => $acc['history_days'],
                'is_planned' => false,
            ];
        }

        $plannedForm = [];
        $plannedKeys = [];
        foreach ($savedAccounts as $key => $saved) {
            if (!is_string($key) || preg_match('/^planned_(\d+)$/', $key) !== 1 || !is_array($saved)) {
                continue;
            }
            $plannedKeys[] = (int)substr($key, strlen('planned_'));
            $plan = (string)($saved['plan'] ?? 'lucidflex_50k_eval');
            if (!isset($plans[$plan])) {
                $plan = 'lucidflex_50k_eval';
            }
            $name = trim((string)($saved['name'] ?? ''));
            if ($name === '') {
                $name = 'Planned account';
            }
            $provider = trim((string)($saved['provider'] ?? ''));
            if ($provider === '') {
                $provider = 'Lucid';
            }
            $startDate = trim((string)($saved['start_date'] ?? ''));
            if (!ProjectionEngine::validDate($startDate) || strcmp($startDate, ProjectionEngine::TIMELINE_START) < 0) {
                $startDate = $asOf;
            }
            $startBalance = isset($saved['start_balance']) && is_numeric($saved['start_balance'])
                ? round((float)$saved['start_balance'], 2)
                : ProjectionEngine::planDefaultBalance($plan);
            if ($startBalance <= 0 && $plan === 'live') {
                $startBalance = 10000.0;
            }
            $steps = ProjectionEngine::normalizeSteps(
                is_array($saved['steps'] ?? null) ? $saved['steps'] : [],
                $startDate,
                $defaultInstrumentId,
                $instruments
            );
            $engineAccounts[] = [
                'key' => $key,
                'name' => $name,
                'provider' => $provider,
                'plan' => $plan,
                'is_planned' => true,
                'start_date' => $startDate,
                'anchor_balance' => null,
                'start_balance' => $startBalance,
                'default_contracts' => 1,
                'default_instrument_id' => $defaultInstrumentId,
                'steps' => $steps,
                'actual_daily' => [],
                'actual_transfers' => [],
                'history' => [],
            ];
            $plannedForm[] = [
                'key' => $key,
                'name' => $name,
                'provider' => $provider,
                'plan' => $plan,
                'start_date' => $startDate,
                'start_balance' => $startBalance,
                'steps' => $steps,
                'is_planned' => true,
            ];
        }
        usort($plannedForm, static fn (array $a, array $b): int => strcmp((string)$a['start_date'], (string)$b['start_date']));
        usort($engineAccounts, static function (array $a, array $b): int {
            // Keep real accounts first in their discovered order, then planned by start date.
            if ($a['is_planned'] !== $b['is_planned']) {
                return $a['is_planned'] ? 1 : -1;
            }
            return $a['is_planned']
                ? strcmp((string)$a['start_date'], (string)$b['start_date'])
                : 0;
        });

        $savedCounter = (int)($scenario['planned_counter'] ?? 0);
        $maxKey = $plannedKeys ? max($plannedKeys) : 0;
        $plannedCounter = max($savedCounter, $maxKey);

        return [
            'user_id' => (int)($base['user_id'] ?? 0),
            'as_of' => $asOf,
            'history_start' => ProjectionEngine::TIMELINE_START,
            'lead_earliest' => $leadEarliest,
            'active_sample_days' => (int)($base['active_sample_days'] ?? 0),
            'active_sample_trades' => (int)($base['active_sample_trades'] ?? 0),
            'sample_mode' => $sampleMode,
            'sample_from' => $sampleFrom,
            'end' => $end,
            'instruments' => $instruments,
            'default_instrument_id' => $defaultInstrumentId,
            'plans' => $plans,
            'engine_accounts' => $engineAccounts,
            'risk_limit' => $riskLimit,
            'form' => [
                'end' => $end,
                'risk_limit' => $riskLimit,
                'sample_mode' => $sampleMode,
                'sample_from' => $sampleFrom,
                'real' => $realForm,
                'planned' => $plannedForm,
                'planned_counter' => $plannedCounter,
            ],
        ];
    }

    /**
     * Convert POSTed form fields into the saved scenario shape.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $base
     * @return array<string, mixed>
     */
    private function parsePost(array $post, array $base): array
    {
        $instruments = (array)$base['instruments'];
        $defaultInstrumentId = (int)$base['default_instrument_id'];
        $plans = ProjectionEngine::plans();
        $asOf = (string)$base['as_of'];

        $endRaw = trim((string)($post['end'] ?? ''));
        $end = ProjectionEngine::validDate($endRaw) && strcmp($endRaw, $asOf) >= 0
            ? $endRaw
            : (string)$base['default_end'];

        $riskRaw = $post['risk_limit'] ?? ProjectionAdvisor::DEFAULT_RISK_LIMIT;
        $riskLimit = is_numeric($riskRaw) ? (float)$riskRaw : ProjectionAdvisor::DEFAULT_RISK_LIMIT;
        if (!in_array($riskLimit, ProjectionAdvisor::riskOptions(), true)) {
            $riskLimit = ProjectionAdvisor::DEFAULT_RISK_LIMIT;
        }
        $sampleModes = ['lead_full', 'lead_dec', 'active_dec', 'lead_custom'];
        $sampleModeRaw = (string)($post['sample_mode'] ?? 'lead_full');
        $sampleMode = in_array($sampleModeRaw, $sampleModes, true) ? $sampleModeRaw : 'lead_full';
        $leadEarliest = (string)($base['lead_earliest'] ?? ProjectionEngine::TIMELINE_START);
        if (!ProjectionEngine::validDate($leadEarliest)) {
            $leadEarliest = ProjectionEngine::TIMELINE_START;
        }
        $sampleFromRaw = trim((string)($post['sample_from'] ?? ''));
        $sampleFrom = ProjectionEngine::validDate($sampleFromRaw) ? $sampleFromRaw : $leadEarliest;
        if (strcmp($sampleFrom, $leadEarliest) < 0) {
            $sampleFrom = $leadEarliest;
        }
        if (strcmp($sampleFrom, $asOf) > 0) {
            $sampleFrom = $asOf;
        }

        $accounts = [];
        $postedReal = is_array($post['real'] ?? null) ? $post['real'] : [];
        foreach ((array)$base['real_accounts'] as $acc) {
            $id = (int)$acc['id'];
            $key = (string)$acc['key'];
            $row = is_array($postedReal[$id] ?? null) ? $postedReal[$id] : [];
            $plan = (string)($row['plan'] ?? $acc['detected_plan']);
            if (!isset($plans[$plan])) {
                $plan = (string)$acc['detected_plan'];
            }
            $anchorRaw = $row['anchor_balance'] ?? null;
            $anchor = is_numeric($anchorRaw) ? round((float)$anchorRaw, 2) : (float)$acc['anchor_default'];
            $rawSteps = is_array($row['steps'] ?? null) ? $row['steps'] : [];
            $steps = $rawSteps
                ? ProjectionEngine::normalizeSteps($rawSteps, (string)$acc['start_date'], (int)$acc['default_instrument_id'], $instruments)
                : $acc['steps'];
            $accounts[$key] = [
                'plan' => $plan,
                'anchor_balance' => $anchor,
                'steps' => $steps,
            ];
        }

        $maxSuffix = 0;
        $postedPlanned = is_array($post['planned'] ?? null) ? $post['planned'] : [];
        foreach ($postedPlanned as $pkey => $row) {
            if (!is_string($pkey) || preg_match('/^planned_(\d+)$/', $pkey, $m) !== 1 || !is_array($row)) {
                continue;
            }
            $suffix = (int)$m[1];
            if ($suffix > $maxSuffix) {
                $maxSuffix = $suffix;
            }
            $plan = (string)($row['plan'] ?? 'lucidflex_50k_eval');
            if (!isset($plans[$plan])) {
                $plan = 'lucidflex_50k_eval';
            }
            $name = trim((string)($row['name'] ?? ''));
            if ($name === '') {
                $name = 'Planned account';
            }
            $provider = trim((string)($row['provider'] ?? ''));
            if ($provider === '') {
                $provider = 'Lucid';
            }
            $startDate = trim((string)($row['start_date'] ?? ''));
            if (!ProjectionEngine::validDate($startDate) || strcmp($startDate, ProjectionEngine::TIMELINE_START) < 0) {
                $startDate = $asOf;
            }
            $startBalanceRaw = $row['start_balance'] ?? null;
            $startBalance = is_numeric($startBalanceRaw) ? round((float)$startBalanceRaw, 2) : ProjectionEngine::planDefaultBalance($plan);
            if ($startBalance <= 0 && $plan === 'live') {
                $startBalance = 10000.0;
            }
            $rawSteps = is_array($row['steps'] ?? null) ? $row['steps'] : [];
            $steps = ProjectionEngine::normalizeSteps($rawSteps, $startDate, $defaultInstrumentId, $instruments);
            $accounts[$pkey] = [
                'name' => mb_substr($name, 0, 100),
                'provider' => mb_substr($provider, 0, 50),
                'plan' => $plan,
                'start_date' => $startDate,
                'start_balance' => $startBalance,
                'steps' => $steps,
            ];
        }

        $counter = max(0, min(999, (int)($post['planned_counter'] ?? 0)), $maxSuffix);
        return [
            'end' => $end,
            'risk_limit' => $riskLimit,
            'sample_mode' => $sampleMode,
            'sample_from' => $sampleFrom,
            'accounts' => $accounts,
            'planned_counter' => $counter,
        ];
    }

    /**
     * @param array<string, mixed> $ctx
     * @return array<string, mixed>
     */
    private function runEngine(array $ctx): array
    {
        $asOf = (string)$ctx['as_of'];
        $sampleMode = (string)($ctx['sample_mode'] ?? 'lead_full');
        $sampleFrom = (string)($ctx['sample_from'] ?? ProjectionEngine::TIMELINE_START);
        $sampleHistory = null;
        $sampleMeta = [
            'mode' => $sampleMode,
            'label' => 'Lead history — full',
            'from' => $sampleFrom,
            'to' => $asOf,
            'active_days' => 0,
            'trades' => 0,
            'periods' => 0,
            'warnings' => [],
        ];
        if ($sampleMode === 'active_dec') {
            $sampleMeta['label'] = 'Active accounts — since 1 Dec 2026 (own history)';
            $sampleMeta['from'] = ProjectionEngine::TIMELINE_START;
            $sampleMeta['active_days'] = (int)($ctx['active_sample_days'] ?? 0);
            $sampleMeta['trades'] = (int)($ctx['active_sample_trades'] ?? 0);
            if ($sampleMeta['active_days'] < 20) {
                $sampleMeta['warnings'][] = 'Small active-account sample — percentages are noisy.';
            }
        } else {
            $lead = Projection::leadHistory((int)($ctx['user_id'] ?? 0), $sampleFrom, $asOf);
            $sampleHistory = (array)$lead['history'];
            $sampleMeta['from'] = $sampleFrom;
            $sampleMeta['active_days'] = (int)$lead['active_days'];
            $sampleMeta['trades'] = (int)$lead['trade_count'];
            $sampleMeta['periods'] = count((array)$lead['periods']);
            $sampleMeta['first_trade_date'] = $lead['first_trade_date'];
            $sampleMeta['last_trade_date'] = $lead['last_trade_date'];
            if ($sampleMode === 'lead_dec') {
                $sampleMeta['label'] = 'Lead history — since 1 Dec 2026';
            } elseif ($sampleMode === 'lead_custom') {
                $sampleMeta['label'] = 'Lead history — custom start (' . $sampleFrom . ')';
            } else {
                $sampleMeta['label'] = 'Lead history — full';
            }
            if ((int)$lead['active_days'] === 0) {
                $sampleMeta['warnings'][] = 'No lead-account trades in this sample window.';
            } elseif ((int)$lead['active_days'] < 20) {
                $sampleMeta['warnings'][] = 'Small lead-history sample — estimates are noisy.';
            }
        }

        $engineInput = [
            'start' => ProjectionEngine::TIMELINE_START,
            'as_of' => $asOf,
            'end' => $ctx['end'],
            'instruments' => $ctx['instruments'],
            'accounts' => $ctx['engine_accounts'],
        ];
        if ($sampleHistory !== null) {
            $engineInput['sample_history'] = $sampleHistory;
        }
        $results = ProjectionEngine::run($engineInput);
        $results['sample_meta'] = $sampleMeta;
        $riskLimit = (float)($ctx['risk_limit'] ?? ProjectionAdvisor::DEFAULT_RISK_LIMIT);
        $payload = [
            'risk_limit' => $riskLimit,
            'as_of' => $ctx['as_of'],
            'pool' => $results['win_day_stats']['obs_pooled'] ?? [],
            'accounts' => array_map(static function (array $a): array {
                return [
                    'key' => $a['key'] ?? '',
                    'name' => $a['name'] ?? '',
                    'is_planned' => !empty($a['is_planned']),
                    'initial_plan' => $a['initial_plan'] ?? '',
                    'initial_plan_label' => $a['initial_plan_label'] ?? '',
                    'start_date' => $a['start_date'] ?? '',
                    'risk_state' => $a['risk_state'] ?? null,
                ];
            }, (array)$results['accounts']),
        ];
        $cacheKey = md5((string)json_encode($payload));
        if (!is_array($_SESSION['projection_advisor_cache'] ?? null)) {
            $_SESSION['projection_advisor_cache'] = [];
        }
        $cache = &$_SESSION['projection_advisor_cache'];
        if (isset($cache[$cacheKey]) && is_array($cache[$cacheKey])) {
            $advisor = $cache[$cacheKey];
        } else {
            $advisor = ProjectionAdvisor::advise(
                (array)$results['accounts'],
                (array)$results['win_day_stats'],
                $riskLimit,
                (string)$ctx['as_of']
            );
            $cache = array_slice($cache + [$cacheKey => $advisor], -6, null, true);
        }
        unset($cache);
        $results['advisor'] = $advisor;
        return $results;
    }
}
