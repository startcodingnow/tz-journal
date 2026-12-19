<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Account;
use App\Models\Trade;

class CalendarController
{
    public function index(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];

        $et = new \DateTimeZone('America/New_York');
        $utc = new \DateTimeZone('UTC');

        // Month selection: ?month=YYYY-MM (arrows) or ?y=YYYY&m=MM (selector form).
        $month = (string)($_GET['month'] ?? '');
        $y = (int)($_GET['y'] ?? 0);
        $m = (int)($_GET['m'] ?? 0);
        if ($y >= 2000 && $y <= 2100 && $m >= 1 && $m <= 12) {
            $month = sprintf('%04d-%02d', $y, $m);
        }
        if (!preg_match('/^(\d{4})-(\d{2})$/', $month, $parts) || !checkdate((int)$parts[2], 1, (int)$parts[1])) {
            $month = (new \DateTimeImmutable('now', $et))->format('Y-m');
        }

        // Multi-account selection (checkboxes); none = all accounts.
        $allowedIds = array_map(static fn ($a): int => (int)$a['id'], Account::forUser($userId));
        $accountSel = account_selection($allowedIds);

        // Month boundaries in ET, converted to UTC for the DB query.
        $first = new \DateTimeImmutable($month . '-01 00:00:00', $et);
        $daysInMonth = (int)$first->format('t');
        $last = new \DateTimeImmutable($month . '-' . $daysInMonth . ' 23:59:59', $et);

        $trades = Trade::closedBetweenUTC(
            $userId,
            $first->setTimezone($utc)->format('Y-m-d H:i:s'),
            $last->setTimezone($utc)->format('Y-m-d H:i:s'),
            $accountSel
        );

        // Group by ET calendar day.
        $days = [];
        foreach ($trades as $t) {
            $key = (new \DateTimeImmutable($t['exit_at'], $utc))->setTimezone($et)->format('Y-m-d');
            if (!isset($days[$key])) {
                $days[$key] = ['net' => 0.0, 'comm' => 0.0, 'trades' => 0];
            }
            $days[$key]['net'] = round($days[$key]['net'] + (float)$t['net_pnl'], 2);
            $days[$key]['comm'] = round($days[$key]['comm'] + (float)$t['commission'], 2);
            $days[$key]['trades']++;
        }

        // Week rows (Sunday-first), with muted filler days from adjacent months.
        $cells = [];
        $offset = (int)$first->format('w'); // 0 = Sunday
        for ($i = $offset; $i >= 1; $i--) {
            $cells[] = ['date' => $first->modify('-' . $i . ' day')->format('Y-m-d'), 'out' => true];
        }
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $cells[] = ['date' => sprintf('%s-%02d', $month, $d), 'out' => false];
        }
        $nextDay = 1;
        while (count($cells) % 7 !== 0) {
            $cells[] = ['date' => $last->modify('+' . ($nextDay++) . ' day')->format('Y-m-d'), 'out' => true];
        }

        $rows = [];
        foreach (array_chunk($cells, 7) as $week) {
            $weekNet = 0.0;
            $weekTrades = 0;
            foreach ($week as $cell) {
                if (!$cell['out'] && isset($days[$cell['date']])) {
                    $weekNet = round($weekNet + $days[$cell['date']]['net'], 2);
                    $weekTrades += $days[$cell['date']]['trades'];
                }
            }
            $rows[] = ['days' => $week, 'net' => $weekNet, 'trades' => $weekTrades];
        }

        // Month totals.
        $monthNet = 0.0;
        $monthComm = 0.0;
        $monthTrades = 0;
        $greenDays = 0;
        $redDays = 0;
        foreach ($days as $day) {
            $monthNet = round($monthNet + $day['net'], 2);
            $monthComm = round($monthComm + $day['comm'], 2);
            $monthTrades += $day['trades'];
            if ($day['net'] > 0) {
                $greenDays++;
            }
            if ($day['net'] < 0) {
                $redDays++;
            }
        }

        // Month TWR: realized daily P&L chained against the capital base
        // (starting balances + transfers before the month began).
        $priorNet = 0.0;
        $priorTransfers = 0.0;
        if ($accountSel) {
            $in = implode(',', array_fill(0, count($accountSel), '?'));
            $stmt = db()->prepare("SELECT COALESCE(SUM(net_pnl), 0) FROM trades WHERE user_id = ? AND account_id IN ($in) AND is_open = 0 AND exit_at < ?");
            $stmt->execute(array_merge([$userId], $accountSel, [$first->setTimezone($utc)->format('Y-m-d H:i:s')]));
            $priorNet = (float)$stmt->fetchColumn();
            $stmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN direction = 'deposit' THEN amount ELSE -amount END), 0) FROM account_transfers WHERE user_id = ? AND account_id IN ($in) AND transfer_date < ?");
            $stmt->execute(array_merge([$userId], $accountSel, [$first->format('Y-m-d')]));
            $priorTransfers = (float)$stmt->fetchColumn();
        } else {
            $stmt = db()->prepare('SELECT COALESCE(SUM(net_pnl), 0) FROM trades WHERE user_id = ? AND is_open = 0 AND exit_at < ?');
            $stmt->execute([$userId, $first->setTimezone($utc)->format('Y-m-d H:i:s')]);
            $priorNet = (float)$stmt->fetchColumn();
            $stmt = db()->prepare('SELECT COALESCE(SUM(CASE WHEN direction = "deposit" THEN amount ELSE -amount END), 0) FROM account_transfers WHERE user_id = ? AND transfer_date < ?');
            $stmt->execute([$userId, $first->format('Y-m-d')]);
            $priorTransfers = (float)$stmt->fetchColumn();
        }
        $startingSum = Account::startingBalanceSum($userId, $accountSel);
        $monthBase = round($startingSum + $priorNet + $priorTransfers, 2);
        $monthTwrPct = $monthBase > 0
            ? round($monthNet / $monthBase * 100, 2)
            : null;

        // Year selector range: earliest trading year .. current year + 5 (self-advancing).
        $stmt = db()->prepare('SELECT MIN(entry_at) AS first_entry FROM trades WHERE user_id = ?');
        $stmt->execute([$userId]);
        $firstYear = (int)substr((string)($stmt->fetch()['first_entry'] ?? ''), 0, 4);
        $yearFrom = ($firstYear > 0) ? min(2020, $firstYear) : 2020;
        $yearTo = (int)(new \DateTimeImmutable('now', $et))->format('Y') + 5;

        view('calendar/index', [
            'month' => $month,
            'monthLabel' => $first->format('F Y'),
            'rows' => $rows,
            'days' => $days,
            'dayNotes' => \App\Models\DayNote::forRange($userId, $first->format('Y-m-d'), $last->format('Y-m-d')),
            'monthNet' => $monthNet,
            'monthComm' => $monthComm,
            'monthTrades' => $monthTrades,
            'greenDays' => $greenDays,
            'daysTraded' => count($days),
            'redDays' => $redDays,
            'monthTwrPct' => $monthTwrPct,
            'prevMonth' => $first->modify('-1 month')->format('Y-m'),
            'nextMonth' => $first->modify('+1 month')->format('Y-m'),
            'accounts' => Account::forUser($userId),
            'accountSel' => $accountSel,
            'curYear' => (int)$first->format('Y'),
            'curMonth' => (int)$first->format('n'),
            'yearFrom' => $yearFrom,
            'yearTo' => $yearTo,
        ]);
    }

    /**
     * Save (or update) the daily journal for one ET calendar day.
     */
    public function storeNote(): void
    {
        $user = require_login();
        $userId = (int)$user['id'];
        verify_csrf();

        $date = (string)($_POST['date'] ?? '');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            flash('error', 'Invalid date for the day journal.');
            redirect('/calendar');
        }

        $moodRaw = trim((string)($_POST['mood'] ?? ''));
        $mood = ($moodRaw !== '' && (int)$moodRaw >= 1 && (int)$moodRaw <= 5) ? (int)$moodRaw : null;

        $note = trim((string)($_POST['note'] ?? ''));
        if ($mood === null && $note === '') {
            flash('error', 'Nothing to save — add a mood or a note.');
            redirect('/trades?date=' . $date);
        }

        \App\Models\DayNote::upsert($userId, $date, $mood, $note !== '' ? $note : null);

        flash('success', 'Day journal saved.');
        redirect('/trades?date=' . $date);
    }
}
