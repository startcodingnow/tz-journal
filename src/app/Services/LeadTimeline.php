<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure lead-account timeline helpers: derive inclusive period ends from
 * effective-from dates and clip periods to a selected ET date range.
 */
class LeadTimeline
{
    /**
     * Add inclusive effective_to dates to ascending effective_from entries.
     * The latest entry stays open-ended (effective_to = null).
     *
     * @param array<int, array<string, mixed>> $entries ascending by effective_from
     * @return array<int, array<string, mixed>>
     */
    public static function decorate(array $entries): array
    {
        $entries = array_values($entries);
        $out = [];
        $count = count($entries);
        foreach ($entries as $i => $entry) {
            $entry['effective_to'] = null;
            if ($i + 1 < $count) {
                $next = (string)($entries[$i + 1]['effective_from'] ?? '');
                if ($next !== '') {
                    $dayBefore = (new \DateTimeImmutable($next, new \DateTimeZone('UTC')))
                        ->modify('-1 day')
                        ->format('Y-m-d');
                    $entry['effective_to'] = $dayBefore;
                }
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * Clip decorated periods to the selected ET date range (either boundary
     * may be empty for unbounded). Returns segments overlapping the range;
     * a still-open latest period is capped at $todayEt unless $to bounds it.
     *
     * @param array<int, array<string, mixed>> $timeline decorated timeline
     * @return array<int, array<string, mixed>>
     */
    public static function clip(array $timeline, string $from, string $to, string $todayEt): array
    {
        $out = [];
        foreach ($timeline as $entry) {
            $segStart = (string)$entry['effective_from'];
            $segEndRaw = $entry['effective_to'] ?? null;
            $segEnd = $segEndRaw !== null ? (string)$segEndRaw : $todayEt;

            $start = $from !== '' && strcmp($from, $segStart) > 0 ? $from : $segStart;
            $end = $to !== '' && strcmp($to, $segEnd) < 0 ? $to : $segEnd;
            if ($to !== '' && $segEndRaw === null) {
                $end = $to;
            }
            if (strcmp($start, $end) > 0) {
                continue;
            }
            $entry['from'] = $start;
            $entry['to'] = $end;
            $out[] = $entry;
        }
        return $out;
    }

    /** Latest decorated entry = current lead account, or null when empty. */
    public static function current(array $decorated): ?array
    {
        if (!$decorated) {
            return null;
        }
        return $decorated[count($decorated) - 1];
    }
}
