<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * Checks the metadata a format 3.0 report must carry. Observation only: the
 * result is shown to administrators and never decides whether a report is
 * accepted or analysed.
 *
 * A document without `schema_version` predates versioning and is simply older;
 * a version that is present but empty, null or unknown is a fault.
 */
class ReportMetadata
{
    private const VERSION = '3.0';

    private const PROJECTION = 'semantic-bounded-v1';

    private const UUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD';

    private const TIME = '/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d{1,6})?(Z|[+-]([01]\d|2[0-3]):[0-5]\d)$/D';

    /** @var array<string, string> */
    private const LABELS = [
        'schema_version_invalid' => 'Wersja formatu jest pusta albo nie jest tekstem.',
        'schema_version_unknown' => 'Wersja formatu nie jest znana temu serwerowi.',
        'run_id' => 'Brak poprawnego identyfikatora przebiegu (run_id).',
        'scan_started_at' => 'Brak poprawnej daty rozpoczęcia badania ze strefą czasową.',
        'scan_finished_at' => 'Brak poprawnej daty zakończenia badania ze strefą czasową.',
        'ai_transport_projection' => 'Brak znanego oznaczenia sposobu przygotowania danych (ai_transport_projection).',
        'overall_result' => 'Brak ogólnego wyniku badania (report_summary.overall_result).',
        'finished_before_started' => 'Koniec badania jest wcześniejszy niż początek. Raport jest poprawny, ale zegar sondy mógł się przestawić.',
    ];

    /**
     * @param  array<string, mixed>  $document  the report object
     * @return array{state: 'ok'|'legacy'|'faulty', version: string|null, problems: list<string>, notes: list<string>}
     */
    public static function check(array $document): array
    {
        if (! array_key_exists('schema_version', $document)) {
            return self::result('legacy', null);
        }

        $version = $document['schema_version'];

        if (! is_string($version) || trim($version) === '') {
            return self::result('faulty', null, ['schema_version_invalid']);
        }

        // The rules below are those of 3.0; another version may have its own.
        if ($version !== self::VERSION) {
            return self::result('faulty', mb_substr($version, 0, 20), ['schema_version_unknown']);
        }

        $started = self::time($document['scan_started_at'] ?? null);
        $finished = self::time($document['scan_finished_at'] ?? null);
        $runId = $document['run_id'] ?? null;
        $contract = $document['report_contract'] ?? null;
        $summary = $document['report_summary'] ?? null;
        $outcome = is_array($summary) ? ($summary['overall_result'] ?? null) : null;

        $problems = array_keys(array_filter([
            'run_id' => ! is_string($runId) || preg_match(self::UUID, $runId) !== 1,
            'scan_started_at' => $started === null,
            'scan_finished_at' => $finished === null,
            'ai_transport_projection' => ! is_array($contract) || ($contract['ai_transport_projection'] ?? null) !== self::PROJECTION,
            'overall_result' => ! is_string($outcome) || trim($outcome) === '',
        ]));

        $notes = $started !== null && $finished !== null && $finished < $started ? ['finished_before_started'] : [];

        return self::result($problems === [] ? 'ok' : 'faulty', $version, $problems, $notes);
    }

    public static function label(string $code): string
    {
        return self::LABELS[$code] ?? $code;
    }

    /**
     * What the panel calls the format of a report, given its stored check.
     *
     * @param  array<string, mixed>|null  $check
     */
    public static function format(?array $check): string
    {
        return match (true) {
            $check === null => 'nie sprawdzono',
            $check['state'] === 'legacy' => 'starszy format',
            $check['version'] === null => 'nieczytelna wersja',
            in_array('schema_version_unknown', $check['problems'], true) => 'nieznana wersja: '.$check['version'],
            default => $check['version'],
        };
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value)
            || preg_match(self::TIME, $value, $part) !== 1
            || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return new DateTimeImmutable($value);
    }

    /**
     * @param  list<string>  $problems
     * @param  list<string>  $notes
     * @return array{state: 'ok'|'legacy'|'faulty', version: string|null, problems: list<string>, notes: list<string>}
     */
    private static function result(string $state, ?string $version, array $problems = [], array $notes = []): array
    {
        return ['state' => $state, 'version' => $version, 'problems' => $problems, 'notes' => $notes];
    }
}
