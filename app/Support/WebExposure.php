<?php

namespace App\Support;

/**
 * Reads the probe's verified web path discovery (`<ip>_web_fuzz` rows that
 * carry `findings` and `candidates`).
 *
 * One path served over HTTP and HTTPS is one problem seen twice, so rows are
 * folded by category and path - the same key the probe counts issues by - and
 * graded by the worst of their occurrences. A row the probe did not confirm is
 * a candidate: kept for a person to check, never counted as a problem.
 */
class WebExposure
{
    /** States that say the check cleared the path. */
    private const CLEARED = ['not_vulnerable', 'false_positive', 'not_applicable', 'refuted'];

    /** @var array<string, string> */
    private const TITLES = [
        'secrets_file' => 'Plik z danymi dostępowymi dostępny przez WWW',
        'vcs_metadata' => 'Metadane repozytorium kodu dostępne przez WWW',
        'backup_archive' => 'Archiwum kopii zapasowej dostępne przez WWW',
        'private_key' => 'Klucz prywatny dostępny przez WWW',
        'source_backup' => 'Kopia pliku źródłowego dostępna przez WWW',
        'config_file' => 'Plik konfiguracyjny dostępny przez WWW',
        'database_dump' => 'Zrzut bazy danych dostępny przez WWW',
        'debug_page' => 'Strona diagnostyczna dostępna przez WWW',
        'status_page' => 'Strona stanu serwera dostępna przez WWW',
        'directory_listing' => 'Listing katalogu dostępny przez WWW',
        'log_file' => 'Plik dziennika dostępny przez WWW',
    ];

    /** Whether this row is in the verified form at all; older rows are not. */
    public static function covers(mixed $row): bool
    {
        return is_array($row) && (is_array($row['findings'] ?? null) || is_array($row['candidates'] ?? null));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{confirmed: list<array<string, mixed>>, candidates: list<array<string, mixed>>}
     */
    public static function read(array $rows): array
    {
        $confirmed = [];
        $candidates = [];

        foreach ($rows as $row) {
            foreach ([...array_values((array) ($row['findings'] ?? [])), ...array_values((array) ($row['candidates'] ?? []))] as $hit) {
                if (! is_array($hit)) {
                    continue;
                }

                $state = is_string($hit['verification'] ?? null) ? mb_strtolower($hit['verification']) : null;

                if (in_array($state, self::CLEARED, true)) {
                    continue;
                }

                $category = is_string($hit['category'] ?? null) ? $hit['category'] : '';
                $path = is_string($hit['url_path'] ?? null) ? $hit['url_path'] : '';
                $url = is_string($hit['url'] ?? null) ? $hit['url'] : '';
                $key = $category.'|'.($path !== '' ? $path : $url);

                // Confirmed without a severity the probe knows: medium, as it
                // grades such a row itself.
                $level = is_string($hit['severity'] ?? null) && $hit['severity'] !== ''
                    ? Severity::ofProbeWord($hit['severity'])
                    : Severity::MEDIUM;

                $bucket = $state === 'confirmed' ? 'confirmed' : 'candidates';
                ${$bucket}[$key] ??= [
                    'level' => $level,
                    'title' => self::TITLES[$category] ?? 'Wrażliwa ścieżka dostępna przez WWW',
                    'path' => $path !== '' ? $path : $url,
                    'urls' => [],
                    'occurrences' => 0,
                ];
                ${$bucket}[$key]['occurrences']++;
                ${$bucket}[$key]['urls'][] = $url;

                if (Severity::rank($level) < Severity::rank(${$bucket}[$key]['level'])) {
                    ${$bucket}[$key]['level'] = $level;
                }
            }
        }

        // Confirmed over one protocol and only suspected over the other is
        // still one confirmed problem, not a problem and a question.
        return [
            'confirmed' => array_values($confirmed),
            'candidates' => array_values(array_diff_key($candidates, $confirmed)),
        ];
    }
}
