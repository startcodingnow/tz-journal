<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure normalization of saved table-column layouts.
 *
 * Saved shape: [{key: string, visible: bool}, ...]. Unknown/duplicate keys are
 * ignored, newly added columns are appended visible, and an optional locked
 * first column (e.g. Account) is always kept first and visible.
 */
class TableColumnLayout
{
    /**
     * @param mixed $saved
     * @param array<int, string> $defaultKeys default order, all visible
     * @return array<int, array{key: string, visible: bool}>
     */
    public static function normalize(mixed $saved, array $defaultKeys, ?string $lockedFirst = null): array
    {
        $valid = array_values(array_unique($defaultKeys));
        $layout = [];
        $seen = [];
        if (is_array($saved)) {
            foreach ($saved as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $key = (string)($entry['key'] ?? '');
                if ($key === '' || !in_array($key, $valid, true) || isset($seen[$key])) {
                    continue;
                }
                $visible = !empty($entry['visible']) || ($lockedFirst !== null && $key === $lockedFirst);
                $layout[] = ['key' => $key, 'visible' => $visible];
                $seen[$key] = true;
            }
        }
        foreach ($valid as $key) {
            if (!isset($seen[$key])) {
                $layout[] = ['key' => $key, 'visible' => true];
            }
        }
        if ($lockedFirst !== null && in_array($lockedFirst, $valid, true)) {
            $locked = null;
            $rest = [];
            foreach ($layout as $entry) {
                if ($entry['key'] === $lockedFirst) {
                    $entry['visible'] = true;
                    $locked = $entry;
                } else {
                    $rest[] = $entry;
                }
            }
            if ($locked !== null) {
                $layout = array_merge([$locked], $rest);
            }
        }
        return $layout;
    }
}
