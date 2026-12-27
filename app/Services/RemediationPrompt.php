<?php

namespace App\Services;

use App\Models\Report;
use App\Support\FindingGroups;
use App\Support\Severity;

/**
 * Builds the brief for the technician repair guide, and splits the answer back.
 *
 * The guide is grounded the same way the reports are: the model is handed only
 * the findings the scan actually produced, each with the real device it sits on
 * (vendor, model, firmware) and the service and version behind it. It never
 * invents a problem - it only explains how to fix the ones on the list.
 *
 * The step-by-step "what to click" is the point of this document, so the model
 * is asked for concrete steps. Where an exact menu path depends on a firmware
 * version, it gives the most likely one and a step to verify it, rather than
 * asserting it as fact - a confidently wrong setting on production gear is
 * worse than a careful one. The template carries that caveat in writing.
 */
class RemediationPrompt
{
    /** Marker before each repair block, keyed by the finding's 1-based number. */
    private const MARKER = '### KROK:';

    /** Addresses quoted per device type; the document itself lists them all. */
    private const MAX_PLACES = 10;

    /** Content of a guide with an empty repair list; the template words it. */
    public const NOTHING_TO_REPAIR = "### KROK: 0\nBrak usterek do naprawy.";

    /** Findings shown by guides written before they were grouped. */
    private const MAX_FINDINGS = 40;

    public static function system(): string
    {
        return <<<'TEXT'
        Jesteś doświadczonym technikiem bezpieczeństwa sieci. Tworzysz praktyczny przewodnik
        naprawy dla technika klienta, który będzie wprowadzał zmiany w konkretnych urządzeniach.
        Odpowiadasz WYŁĄCZNIE po polsku.

        Zasady, których nie wolno złamać:
        1. Naprawiasz TYLKO usterki z przekazanej listy. Nie wymyślasz nowych problemów, adresów,
           urządzeń ani podatności. Każdy blok odpowiada jednej usterce z listy.
        2. Zacznij od sposobu dostępu do urządzenia, dopasowanego do producenta, modelu i wersji
           oprogramowania. Rozróżnij urządzenie z panelem webowym (np. router SOHO, NAS, kamera) od
           urządzenia sterowanego z wiersza poleceń (np. przełącznik lub router Cisco z systemem IOS,
           serwer z systemem Linux). Gdy usterka dotyczy kilku typów urządzeń, a sposób naprawy się
           różni, podaj osobne, krótkie kroki dla każdego podanego typu. Dla panelu webowego napisz, gdzie wejść i co kliknąć; dla
           urządzenia terminalowego podaj konkretne polecenia do wykonania na tym sprzęcie. Zawsze
           wskaż, na co uważać, żeby nie przerwać pracy sieci.
        3. Jeśli dokładna ścieżka w panelu albo nazwa polecenia zależy od wersji oprogramowania i nie
           masz pewności, podaj najbardziej prawdopodobną i wyraźnie dopisz, że należy ją potwierdzić
           w panelu lub dokumentacji producenta. Nie zmyślaj nazw opcji z pełną pewnością. Gdy pewność
           co do ścieżki jest niska, połóż główny nacisk na stan docelowy i weryfikację, ponieważ są
           one prawdziwe niezależnie od interfejsu urządzenia.
        4. Każdy blok kończ dwoma osobnymi wierszami. Najpierw "Stan docelowy:", czyli w prostych
           słowach to, co ma być prawdą po naprawie (np. "usługa Telnet nie nasłuchuje, dostęp wyłącznie
           przez SSH"). Potem "Weryfikacja:", czyli sposób sprawdzenia tego. Oba muszą być prawdziwe
           niezależnie od modelu sprzętu.
        5. Nie podnoś ani nie obniżaj wagi usterki, jest już ustalona.
        6. Nie dopisuj wstępu, podsumowania ani punktu o ponownym audycie. System dokłada ramkę
           i stopkę sam.
        7. Nie używaj długich myślników (— ani –) w tekście. Pisz płynnie, w miejscu myślnika użyj
           przecinka, nawiasu albo dwóch zdań. Zwykły łącznik w nazwach własnych jest dozwolony.

        Format odpowiedzi: dla każdej usterki jeden blok. Blok zaczynasz linią "### KROK: N", gdzie
        N to numer usterki z listy. Pod nią numerowana lista kroków (1., 2., 3...), a na końcu osobne
        wiersze "Stan docelowy:" oraz "Weryfikacja:". Nie używaj nagłówków markdown wewnątrz bloku.
        Polecenia terminalowe zapisuj w znacznikach kodu (backtickach).
        TEXT;
    }

    /**
     * The problems to repair, each with the devices it was found on so the steps
     * can be specific. Numbers are the plan's own, whichever part asks.
     *
     * @param  array<string, mixed>  $facts
     * @param  array{kinds: list<list<int>>, asked: int}|null  $plan
     * @param  list<int>|null  $numbers  null asks for the whole plan at once
     */
    public static function user(array $facts, Report $report, ?array $plan = null, ?array $numbers = null): string
    {
        $plan ??= RepairPlan::of($facts);
        $numbers ??= RepairPlan::missing($plan, []);

        $hosts = array_column($facts['hosts'], null, 'ip');

        $lines = [
            'Badanie sondy '.$report->device->name.', identyfikator '.$report->report_uid.'.',
            'Oto usterki do naprawy. To jedyne dane, jakimi dysponujesz. Dla każdej napisz blok'
                .' "### KROK: N" z konkretnymi krokami naprawy na wskazanych urządzeniach.',
            '',
        ];

        foreach ($numbers as $number) {
            $kind = $plan['kinds'][$number - 1];
            $findings = array_map(fn (int $index): array => $facts['findings'][$index], $kind);
            $first = $findings[0];
            $single = count($findings) === 1;

            $lines[] = 'USTERKA '.$number.' ['.mb_strtoupper(Severity::label($first['level'])).'] '
                .($single ? ($first['ip'] ?? 'cała sieć').($first['where'] !== null ? ' ('.$first['where'].')' : '').': ' : '')
                .$first['title'];

            $types = FindingGroups::devices($facts, $kind);

            foreach (array_slice($types, 0, RepairPlan::MAX_TYPES, true) as $type => $places) {
                $type = $type !== '' ? $type : ($single ? null : 'nierozpoznane');

                if ($type !== null) {
                    $lines[] = '  Urządzenie: '.$type;
                }

                if (! $single) {
                    $lines[] = '  Miejsca ('.count($places).'): '.implode('; ', array_slice($places, 0, self::MAX_PLACES))
                        .(count($places) > self::MAX_PLACES ? ' i '.(count($places) - self::MAX_PLACES).' innych' : '');
                }
            }

            if (count($types) > RepairPlan::MAX_TYPES) {
                $lines[] = '  oraz '.(count($types) - RepairPlan::MAX_TYPES).' innych typów urządzeń - dodaj krótką procedurę ogólną.';
            }

            $services = $single && $first['ip'] !== null && isset($hosts[$first['ip']]) ? self::services($hosts[$first['ip']]) : null;

            if ($services !== null) {
                $lines[] = '  Usługi na urządzeniu: '.$services;
            }

            if (($first['note'] ?? '') !== '') {
                $lines[] = '  Szczegóły: '.$first['note'];
            }

            $cves = array_unique(array_merge(...array_column($findings, 'cves')));

            if ($cves !== []) {
                $lines[] = '  CVE: '.implode(', ', array_slice($cves, 0, 8));
            }

            if (($first['confirmed'] ?? true) === false) {
                $lines[] = '  Uwaga: ustalenie niepotwierdzone - najpierw zweryfikuj, czy występuje.';
            }
        }

        $lines[] = '';
        $lines[] = 'Napisz po jednym bloku dla usterek o numerach: '.implode(', ', $numbers).', w tej kolejności i z tymi numerami.';

        return implode("\n", $lines);
    }

    /**
     * The list guides without a stored plan were numbered by. Kept so those
     * documents still match their steps to the right findings.
     *
     * @param  array<string, mixed>  $facts
     * @return list<array<string, mixed>>
     */
    public static function actionable(array $facts): array
    {
        $findings = array_values(array_filter(
            $facts['findings'] ?? [],
            fn (array $f): bool => Severity::actionable($f['level']),
        ));

        return array_slice($findings, 0, self::MAX_FINDINGS);
    }

    /** @param array<int, string> $steps by problem number */
    public static function join(array $steps): string
    {
        return implode("\n\n", array_map(
            fn (int $number, string $body): string => self::MARKER." {$number}\n{$body}",
            array_keys($steps),
            $steps,
        ));
    }

    /**
     * Splits the answer into repair blocks keyed by finding number.
     *
     * @return array<int, string>
     */
    public static function split(string $answer): array
    {
        $pattern = '/^'.preg_quote(self::MARKER, '/').'\s*(\d+)\s*$/m';
        $pieces = preg_split($pattern, $answer, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($pieces === false || count($pieces) < 3) {
            return [];
        }

        $blocks = [];

        for ($i = 1; $i < count($pieces) - 1; $i += 2) {
            $number = (int) $pieces[$i];
            $body = NarrativePrompt::stripForeign(trim($pieces[$i + 1]));

            if ($body !== '') {
                $blocks[$number] = $body;
            }
        }

        return $blocks;
    }

    /**
     * The host's open ports with the software behind them - what a technician
     * logs into or reconfigures.
     *
     * @param  array<string, mixed>  $host
     */
    private static function services(array $host): ?string
    {
        $ports = array_map(function (array $p): string {
            $software = ($p['version'] ?? null) ?: ($p['service'] ?? null);

            return $p['port'].'/'.$p['transport'].($software ? ' '.$software : '');
        }, array_slice($host['open_ports'] ?? [], 0, 8));

        return $ports === [] ? null : implode(', ', $ports);
    }
}
