<?php

namespace App\Support;

/**
 * The probe's own closing sentences (`report_summary.conclusions`): what it did
 * not cover, how much its numbers prove, what a test may have left on a device.
 *
 * They are quoted word for word, never shortened or reworded: the probe's
 * authors ask for exactly that. A sentence this code does not know is quoted
 * too - only the opening counts, which the document gives in its own words, are
 * left out.
 */
class ProbeNotes
{
    private const COUNTS = ['Profil FULL, ', 'Przebieg nie potwierdza ', 'Inwentarz ma ', 'Skorelowano ', 'Obserwacje spoza CVE: '];

    /** Whether the probe stood in the right network: for its operator to settle. */
    private const OPERATOR = 'Uwaga: siec audytu ';

    /** What a person still has to clean up on the devices. */
    private const AFTER_TEST = 'Do sprawdzenia na urzadzeniach po audycie';

    /** Far above anything the probe writes; keeps a broken report readable. */
    private const MAX_NOTES = 60;

    private const MAX_LENGTH = 1500;

    /**
     * @param  array<string, mixed>  $summary  the probe's `report_summary`
     * @return array{probe_notes: list<string>, operator_notes: list<string>}
     */
    public static function read(array $summary): array
    {
        $notes = ['probe_notes' => [], 'operator_notes' => []];

        foreach (is_array($summary['conclusions'] ?? null) ? $summary['conclusions'] : [] as $sentence) {
            if (! is_string($sentence) || trim($sentence) === '' || self::startsWithAny($sentence, self::COUNTS)) {
                continue;
            }

            $notes[str_starts_with($sentence, self::OPERATOR) ? 'operator_notes' : 'probe_notes'][] = mb_substr(trim($sentence), 0, self::MAX_LENGTH);
        }

        return array_map(fn (array $list): array => array_slice(array_values(array_unique($list)), 0, self::MAX_NOTES), $notes);
    }

    public static function isAfterTest(string $note): bool
    {
        return str_starts_with($note, self::AFTER_TEST);
    }

    /** @param  list<string>  $starts */
    private static function startsWithAny(string $sentence, array $starts): bool
    {
        foreach ($starts as $start) {
            if (str_starts_with($sentence, $start)) {
                return true;
            }
        }

        return false;
    }
}
