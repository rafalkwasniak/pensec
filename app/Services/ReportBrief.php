<?php

namespace App\Services;

use App\Models\Report;
use App\Support\Conclusion;
use App\Support\FindingGroups;
use App\Support\ResultText;
use App\Support\Severity;
use App\Support\TsharkEndpoints;

/**
 * Renders the facts as the plain-text brief the model reads.
 *
 * Deliberately not JSON. The document is handed over as short labelled lines so
 * the model spends its attention on the findings rather than on syntax, and so
 * that anything it writes can be traced back to a line a person can read.
 *
 * Long free-text blobs are clipped, and long lists are cut, and both are stated
 * in the text with the full count. A model that sees "(skrócono)" or "pominięto
 * 40" will not present a partial listing as exhaustive.
 */
class ReportBrief
{
    /** Beyond this a single diagnostic is a console dump, not a sentence. */
    private const MAX_TEXT = 900;

    /** Deep-scan findings are individually short, but there can be many. */
    private const MAX_FINDING = 400;

    /**
     * Lines per list. The ranked list is sorted most severe first, so what
     * falls past the limit is what matters least; every other list is cut the
     * same way and says how much was left out.
     */
    private const MAX_RANKED = 120;

    private const MAX_LIST = 40;

    /** Up to this many devices are described one by one, above it by type. */
    private const DETAILED_HOSTS = 25;

    /** Lines per list once devices and services are described by type. */
    private const MAX_TYPES = 150;

    /** Addresses quoted for one problem; the document's tables hold them all. */
    private const MAX_PLACES = 10;

    /**
     * @param  array<string, mixed>  $facts
     */
    public static function render(array $facts, Report $report): string
    {
        return implode("\n\n", array_filter([
            self::header($facts, $report),
            self::totals($facts),
            self::ranked($facts),
            self::gaps($facts),
            self::scope($facts),
            self::hosts($facts),
            self::services($facts),
            self::deepFindings($facts),
            self::exposure($facts),
            self::ics($facts),
            self::diagnostics($facts),
        ]));
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private static function header(array $facts, Report $report): string
    {
        return implode("\n", array_filter([
            'BADANIE',
            'Sonda: '.$report->device->name,
            'Identyfikator badania: '.$report->report_uid,
            'Data wykonania: '.($facts['scan']['performed_at'] ?? $report->received_at->format('Y-m-d H:i:s')),
            'Adres sondy w badanej sieci: '.($facts['scan']['orchestrator_ip'] ?? 'nieznany'),
            isset($facts['scan']['outcome_note']) ? 'Przebieg badania: '.$facts['scan']['outcome_note'] : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private static function totals(array $facts): string
    {
        $labels = [
            'hosts_discovered' => 'Wykrytych urządzeń',
            'hosts_reachable' => 'Odpowiedziało na skanowanie portów',
            'hosts_with_open_ports' => 'Urządzeń z co najmniej jednym otwartym portem',
            'open_ports' => 'Otwartych portów łącznie',
            'deep_findings' => 'Ustaleń z pogłębionych testów',
            'deep_findings_notable' => 'W tym ustaleń wymagających uwagi',
            'ics_endpoints' => 'Punktów końcowych ICS/OT',
            'exposure_findings' => 'Ustaleń w testach ekspozycji i poświadczeń',
            'modules_failed' => 'Modułów badania, które nie wykonały się poprawnie',
        ];

        $lines = ['LICZBY'];

        foreach ($labels as $key => $label) {
            $lines[] = $label.': '.($facts['totals'][$key] ?? 0);
        }

        $lines[] = 'Ustaleń wymagających działania: '.$facts['actionable'];
        $lines[] = 'Luk w pokryciu badania: '.count($facts['gaps']);

        foreach ($facts['severity_counts'] as $level => $count) {
            $lines[] = 'Ustaleń o wadze '.mb_strtolower(Severity::label($level)).': '.$count;
        }

        return implode("\n", $lines);
    }

    /**
     * The ranked list. Weights are already decided; the model is told so, and
     * told not to re-grade anything.
     *
     * @param  array<string, mixed>  $facts
     */
    private static function ranked(array $facts): string
    {
        if ($facts['findings'] === []) {
            return 'USTALENIA WEDŁUG WAGI'."\n".Conclusion::nothingFound($facts);
        }

        $lines = ['USTALENIA WEDŁUG WAGI (kolejność i wagi są już wyliczone - nie zmieniaj ich;'
            .' ten sam problem na wielu urządzeniach jest jedną pozycją)'];
        $groups = FindingGroups::of($facts['findings']);

        foreach (array_slice($groups, 0, self::MAX_RANKED) as $group) {
            $finding = $facts['findings'][$group[0]];
            $all = array_unique(array_merge(...array_map(fn (int $i): array => $facts['findings'][$i]['cves'], $group)));
            $cves = array_slice($all, 0, 10);
            $where = count($group) === 1
                ? implode(' ', array_filter([$finding['ip'], $finding['where']], fn ($part): bool => $part !== null))
                : count($group).' miejsc ('.self::listed(array_map(fn (int $i): string => FindingGroups::place($facts['findings'][$i]), $group), self::MAX_PLACES).')';

            $lines[] = sprintf(
                '[%s%s] %s%s (źródło: %s)%s%s',
                mb_strtoupper(Severity::label($finding['level'])),
                ($finding['confirmed'] ?? true) ? '' : ', NIEPOTWIERDZONE',
                $where !== '' ? $where.': ' : '',
                self::clip($finding['title'], self::MAX_FINDING),
                $finding['source'],
                $cves !== [] ? ' '.implode(', ', $cves).(count($all) > count($cves) ? ' i '.(count($all) - count($cves)).' innych CVE' : '') : '',
                $finding['note'] !== null ? ' Uwaga: '.$finding['note'] : '',
            );
        }

        $lines[] = self::omitted(count($groups), self::MAX_RANKED, 'rodzajów ustaleń o niższej wadze');

        return implode("\n", array_filter($lines));
    }

    /**
     * Where the badanie could not see. Kept apart from the findings so the
     * model cannot present a hole in the coverage as a mild problem.
     *
     * @param  array<string, mixed>  $facts
     */
    private static function gaps(array $facts): string
    {
        if ($facts['gaps'] === []) {
            return '';
        }

        $lines = [
            'LUKI W POKRYCIU BADANIA (testy, które się nie odbyły - o tych obszarach NIE WOLNO'
            .' napisać, że są bezpieczne ani że nic w nich nie znaleziono)',
        ];

        foreach ($facts['gaps'] as $gap) {
            $hosts = $gap['hosts'] ?? [];

            $lines[] = '- '.($gap['ip'] !== null ? $gap['ip'].': ' : '').$gap['title']
                .($hosts !== [] ? ' ('.self::listed($hosts, 12).')' : '');
        }

        return implode("\n", $lines);
    }

    /**
     * What was left out by decision, what is only suspected, and the CVE checks
     * that came back clean - none of it is a finding, and the model is told so.
     *
     * @param  array<string, mixed>  $facts
     */
    private static function scope(array $facts): string
    {
        $lines = [];

        foreach ($facts['exclusions'] ?? [] as $exclusion) {
            $lines[] = 'ZAKRES OGRANICZONY CELOWO: '.$exclusion['reason'].' To nie jest błąd testu ani wynik czysty:'
                .' NIE WOLNO napisać, że w tych obszarach nie ma podatności. '.self::listed($exclusion['items'], 30).'.';
        }

        if (($facts['to_verify'] ?? []) !== []) {
            $lines[] = 'DO WERYFIKACJI (niepotwierdzone; nie wliczaj do ustaleń i nie nazywaj podatnością):';

            foreach (array_slice($facts['to_verify'], 0, self::MAX_LIST) as $item) {
                $lines[] = '- '.trim(($item['ip'] ?? '').' '.$item['where']).': '.$item['title'];
            }

            $lines[] = self::omitted(count($facts['to_verify']), self::MAX_LIST, 'pozycji do weryfikacji');
        }

        if (($facts['totals']['cve_checks_negative'] ?? 0) > 0) {
            $lines[] = 'Sprawdzenia CVE bez wykazanej podatności: '.$facts['totals']['cve_checks_negative']
                .'. Nie są ustaleniami i nie dowodzą bezpieczeństwa urządzenia poza tymi sprawdzeniami.';
        }

        if (($facts['risks_enabled'] ?? []) !== []) {
            $lines[] = 'Dopuszczone testy ryzykowne (dopuszczenie nie dowodzi wykonania): '.self::listed($facts['risks_enabled'], 30).'.';
        }

        if (($facts['probe_notes'] ?? []) !== []) {
            $lines[] = 'UWAGI SONDY O OGRANICZENIACH (dokument przytacza je dosłownie w osobnej ramce; w podsumowaniu powiedz'
                .' konkretnie, czego nie sprawdzono, i nie skracaj tego do „badanie zakończono z ograniczeniami”):';
            array_push($lines, ...array_map(fn (string $note): string => '- '.$note, $facts['probe_notes']));
        }

        return implode("\n", array_filter($lines));
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private static function hosts(array $facts): string
    {
        if ($facts['hosts'] === []) {
            return 'URZĄDZENIA'."\n".'Nie wykryto żadnego urządzenia.';
        }

        $lines = ['URZĄDZENIA'.self::notRun($facts, 'port_scanning')];
        $byType = count($facts['hosts']) > self::DETAILED_HOSTS;
        $types = [];

        foreach ($facts['hosts'] as $host) {
            $parts = [];
            $identity = trim(implode(' ', array_filter([$host['vendor'] ?? null, $host['model'] ?? null])));

            if ($host['mac'] !== null && ! $byType) {
                $parts[] = 'MAC '.$host['mac'];
            }

            if ($identity !== '') {
                $parts[] = $identity;
            }

            if (($host['os'] ?? null) !== null) {
                $parts[] = 'system '.$host['os'];
            }

            $parts[] = match (true) {
                ($host['scan_failed'] ?? null) !== null => 'skanowanie portów nieudane ('.$host['scan_failed'].')',
                ! $host['scanned'] => 'nie objęty skanowaniem portów',
                ! $host['reachable'] => 'nie odpowiedział podczas skanowania portów',
                $host['open_ports'] === [] => 'osiągalny, brak otwartych portów',
                $byType => 'osiągalny, ma otwarte porty',
                default => 'osiągalny, otwarte porty: '.implode(', ', array_map(
                    fn (array $p): string => $p['port'].'/'.$p['transport'],
                    $host['open_ports'],
                )),
            };

            $description = implode(', ', $parts);
            $types[$byType ? $description : $host['ip'].', '.$description][] = $host['ip'];
        }

        return implode("\n", [...$lines, ...($byType ? self::counted($types, 'typów urządzeń') : array_keys($types))]);
    }

    /**
     * One line per description with the devices it fits, most common first.
     *
     * @param  array<string, list<string>>  $types
     * @return list<string>
     */
    private static function counted(array $types, string $what): array
    {
        uasort($types, fn (array $a, array $b): int => count($b) <=> count($a));
        $lines = [];

        foreach (array_slice($types, 0, self::MAX_TYPES, true) as $description => $ips) {
            $lines[] = $description.': '.count($ips).' szt. ('.self::listed($ips, 5).')';
        }

        return array_values(array_filter([...$lines, self::omitted(count($types), self::MAX_TYPES, $what)]));
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private static function services(array $facts): string
    {
        if ($facts['services'] === [] && array_filter($facts['hosts'], fn (array $h): bool => $h['scanned']) === []) {
            return 'OTWARTE USŁUGI'."\n".'Raport nie zawiera wyników skanowania portów - NIE WOLNO napisać, że nie ma otwartych portów.';
        }

        if ($facts['services'] === []) {
            return 'OTWARTE USŁUGI'.self::notRun($facts, 'port_scanning')."\n".'Żadne urządzenie nie wystawiło otwartego portu.';
        }

        $lines = ['OTWARTE USŁUGI'.self::notRun($facts, 'port_scanning')];
        $byType = count($facts['hosts']) > self::DETAILED_HOSTS;
        $types = [];

        foreach ($facts['services'] as $service) {
            $description = sprintf(
                '%s/%s %s%s (stan: %s)',
                $service['port'],
                $service['transport'],
                $service['service'],
                $service['version'] !== null ? ' - '.$service['version'] : '',
                $service['state'],
            );
            $types[$byType ? $description : $service['ip'].' '.$description][] = $service['ip'];
        }

        return implode("\n", [...$lines, ...($byType ? self::counted($types, 'rodzajów usług') : array_keys($types))]);
    }

    /**
     * Notable findings in full; clean ones are only counted, since "nothing
     * found" forty times over tells the model nothing it can use.
     *
     * @param  array<string, mixed>  $facts
     */
    private static function deepFindings(array $facts): string
    {
        $heading = 'POGŁĘBIONE TESTY'.self::notRun($facts, 'vulnerability_scanning');

        if ($facts['deep_findings'] === []) {
            return $heading."\n".'Testy nie zwróciły żadnych ustaleń.';
        }

        $notable = array_values(array_filter($facts['deep_findings'], fn (array $f): bool => $f['notable']));
        $lines = [$heading];
        $results = [];

        foreach ($notable as $finding) {
            $results[$finding['name'].': '.self::clip(str_replace("\n", ' / ', $finding['output']), self::MAX_FINDING)][] = $finding['ip'];
        }

        foreach (array_slice($results, 0, self::MAX_LIST, true) as $result => $ips) {
            $lines[] = '[istotne] '.self::places($ips).' '.$result;
        }

        $lines[] = self::omitted(count($results), self::MAX_LIST, 'rodzajów istotnych ustaleń');

        $clean = count($facts['deep_findings']) - count($notable);

        if ($clean > 0) {
            $lines[] = 'Pozostałe '.$clean.' testów zakończyło się wynikiem czystym.';
        }

        return implode("\n", array_filter($lines));
    }

    /**
     * The checks that most often come back empty. They are listed even when
     * empty, so the model states that they ran rather than skipping them.
     *
     * @param  array<string, mixed>  $facts
     */
    private static function exposure(array $facts): string
    {
        $lines = [
            'EKSPOZYCJA I POŚWIADCZENIA',
            'Uwaga: "test nie wykonał się" to NIE jest wynik czysty. Taki test nic nie sprawdził'
            .' i nie wolno o nim pisać, że niczego nie wykrył - napisz, że się nie odbył.',
        ];

        foreach ($facts['exposure'] as $module) {
            if ($module['excluded'] ?? false) {
                $lines[] = $module['label'].': POMINIĘTE CELOWO - obszar nie został oceniony.';

                continue;
            }

            if (! $module['present'] && ! ($module['not_applicable'] ?? false)) {
                $lines[] = $module['label'].': brak danych w raporcie - sonda nie przekazała wyniku.';

                continue;
            }

            if ($module['failed']) {
                $lines[] = $module['label'].': TEST NIE WYKONAŁ SIĘ'
                    .($module['errors'] !== [] ? ' ('.count($module['errors']).' błędów narzędzia).' : '.');

                foreach (array_slice($module['errors'], 0, 3) as $error) {
                    $lines[] = '  - błąd: '.Conclusion::toolError($error);
                }

                continue;
            }

            if ($module['not_applicable'] ?? false) {
                $lines[] = $module['label'].': nie dotyczy - sonda pominęła test, bo w sieci nie było usług, których dotyczy.';

                continue;
            }

            $partial = ($module['partial'] ?? false)
                ? ' TEST NIE OBJĄŁ CAŁEJ SIECI'.(($module['missed_hosts'] ?? []) !== [] ? ' (nie powiódł się na '.count($module['missed_hosts']).' urządzeniach)' : '')
                    .' - wynik dotyczy tylko sprawdzonej części.'
                : (($module['reduced'] ?? false) ? ' CZĘŚĆ TESTU POMINIĘTO CELOWO - wynik dotyczy tylko sprawdzonego zakresu.' : '');

            // Grouped non-security extractor hits; counted context, not findings.
            $observations = ($module['observations'] ?? 0) > 0
                ? ' Ponadto '.$module['observations'].' technicznych obserwacji narzędzia (nie podatności).'
                : '';

            if ($module['findings'] === []) {
                $lines[] = $module['label'].': nie stwierdzono podatności.'.$partial.$observations;

                continue;
            }

            $lines[] = $module['label'].': '.count($module['findings']).' ustaleń.'.$partial.$observations;

            foreach (array_slice($module['findings'], 0, self::MAX_LIST) as $finding) {
                $lines[] = '  - '.self::clip(ResultText::describe($finding), self::MAX_FINDING);
            }

            $lines[] = self::omitted(count($module['findings']), self::MAX_LIST, 'ustaleń w tym teście', '  - ');
        }

        return implode("\n", array_filter($lines));
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private static function ics(array $facts): string
    {
        $heading = 'PROTOKOŁY ICS/OT'.self::notRun($facts, 'ics_ot');

        if ($facts['ics_endpoints'] === []) {
            return $heading."\n".'Nie wykryto punktów końcowych protokołów przemysłowych.';
        }

        $lines = [$heading];
        $kinds = [];

        foreach ($facts['ics_endpoints'] as $endpoint) {
            $kinds[sprintf(
                '%s/%s %s, stan: %s, ocena sondy: %s',
                $endpoint['port'] ?? '?',
                $endpoint['transport'] ?? '?',
                $endpoint['protocol'] ?? 'nieznany protokół',
                $endpoint['state'] ?? 'nieznany',
                $endpoint['severity'] ?? 'brak oceny',
            )][] = $endpoint['ip'];
        }

        foreach ($kinds as $kind => $ips) {
            $lines[] = self::places($ips).' '.$kind;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private static function diagnostics(array $facts): string
    {
        if ($facts['diagnostics'] === []) {
            return 'DIAGNOSTYKA'."\n".'Brak wyników diagnostycznych.';
        }

        $lines = [
            'DIAGNOSTYKA',
            'Ustalenia poprzedzone "[!]" to te, które sonda uznała za niepokojące.',
        ];

        foreach ($facts['diagnostics'] as $diagnostic) {
            $lines[] = $diagnostic['label'].':';

            if ($diagnostic['error'] !== null) {
                $lines[] = '  - TEST NIE WYKONAŁ SIĘ: '.Conclusion::toolError($diagnostic['error']);
            }

            foreach ($diagnostic['fields'] as $field) {
                $lines[] = '  - '.($field['concern'] ? '[!] ' : '')
                    .($field['label'] !== null ? $field['label'].': ' : '')
                    .self::clip($field['value'], self::MAX_FINDING);
            }

            // The traffic table is a ranking, so only the busiest few matter to
            // the prose; the document itself shows the table.
            foreach (array_slice($diagnostic['rows'], 0, 5) as $row) {
                $lines[] = sprintf(
                    '  - %s: %d pakietów, %s ruchu',
                    $row['address'],
                    $row['packets'],
                    TsharkEndpoints::bytes($row['bytes']),
                );
            }

            if ($diagnostic['text'] !== '') {
                $lines[] = '  - '.self::clip(str_replace("\n", ' / ', $diagnostic['text']), self::MAX_TEXT);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Appended to a section heading when the test behind it did not run, so an
     * empty section is not read as a clean one.
     *
     * @param  array<string, mixed>  $facts
     */
    private static function notRun(array $facts, string $group): string
    {
        $state = $facts['coverage'][$group] ?? null;

        if (! ($state['problem'] ?? false)) {
            if ($state['excluded'] ?? false) {
                return $state['ran']
                    ? ' (część testu pominięto celowo - wyniki dotyczą tylko sprawdzonego zakresu)'
                    : ' (TEST POMINIĘTY CELOWO - brak wyników nie oznacza braku problemów)';
            }

            return '';
        }

        return match (true) {
            ! $state['ran'] => ' (TEN TEST SIĘ NIE ODBYŁ - brak wyników nie oznacza braku problemów)',
            $state['hosts'] !== [] => ' (test nie powiódł się na '.count($state['hosts']).' urządzeniach - wyniki dotyczą tylko pozostałych)',
            default => ' (test wykonany częściowo - wyniki mogą być niepełne)',
        };
    }

    /**
     * The line that says a list was cut, or null when it was not.
     */
    private static function omitted(int $total, int $shown, string $what, string $prefix = ''): ?string
    {
        return $total > $shown ? $prefix.'(pominięto '.($total - $shown).' kolejnych '.$what.' - łącznie '.$total.')' : null;
    }

    /**
     * @param  list<string>  $items
     */
    private static function listed(array $items, int $limit): string
    {
        return implode(', ', array_slice($items, 0, $limit))
            .(count($items) > $limit ? ' i '.(count($items) - $limit).' innych' : '');
    }

    /**
     * One address as it is, several as a count with examples.
     *
     * @param  list<string>  $ips
     */
    private static function places(array $ips): string
    {
        return count($ips) === 1 ? $ips[0] : count($ips).' urządzeń ('.self::listed($ips, self::MAX_PLACES).')';
    }

    private static function clip(string $text, int $limit): string
    {
        $text = trim($text);

        return mb_strlen($text) <= $limit
            ? $text
            : mb_substr($text, 0, $limit).' […] (skrócono)';
    }
}
