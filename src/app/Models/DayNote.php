<?php
declare(strict_types=1);

namespace App\Models;

class DayNote
{
    /** @return array<string, mixed>|null */
    public static function find(int $userId, string $date): ?array
    {
        $stmt = db()->prepare('SELECT id, note_date, mood, note FROM day_notes WHERE user_id = ? AND note_date = ?');
        $stmt->execute([$userId, $date]);
        return $stmt->fetch() ?: null;
    }

    /**
     * All day notes whose ET calendar date falls in the given range.
     *
     * @return array<string, array<string, mixed>> date => note
     */
    public static function forRange(int $userId, string $firstDate, string $lastDate): array
    {
        $stmt = db()->prepare(
            'SELECT note_date, mood, note FROM day_notes
             WHERE user_id = ? AND note_date >= ? AND note_date <= ?'
        );
        $stmt->execute([$userId, $firstDate, $lastDate]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string)$row['note_date']] = $row;
        }
        return $out;
    }

    public static function upsert(int $userId, string $date, ?int $mood, ?string $note): void
    {
        db()->prepare(
            'INSERT INTO day_notes (user_id, note_date, mood, note)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE mood = VALUES(mood), note = VALUES(note)'
        )->execute([$userId, $date, $mood, $note]);
    }
}
