<?php

namespace App\Support;

/**
 * What the audit left out on purpose, and which risky tests it was allowed to
 * run - read from the probe's `audit_parts`.
 *
 * A switched-off test is neither a failure nor a clean result. The probe says
 * who decided: its own client-safe default, or the operator. Only the first
 * justifies telling a client the test was held back for their safety.
 */
class AuditScope
{
    public const DISABLED_BY_OPERATOR = 'disabled_by_operator';

    public const RETEST_NOT_SELECTED = 'retest_not_selected';

    private const SLOW_NSE = 'Długotrwałe skrypty NSE';

    /** @var array<string, string> */
    private const REASONS = [
        'safety' => 'Tych testów nie wykonano celowo: mogłyby zmienić dane, zatrzymać usługę albo zablokować konto.',
        'operator' => 'Tych testów nie wykonano celowo: zostały wyłączone decyzją operatora badania.',
        'retest' => 'Tych obszarów nie obejmował ponowny test po naprawie.',
        'consent' => 'Wcześniejsza zgoda na testy ryzykowne nie dotyczyła tego zlecenia, więc sonda jej nie użyła.',
    ];

    /** @var array<string, string> */
    private const PARTS = [
        'responder_active' => 'Aktywne odpowiadanie na zapytania rozgłoszeniowe (Responder)',
        'responder_wpad_dhcp' => 'Podstawianie konfiguracji WPAD przez DHCP',
        'mitm6' => 'Przejmowanie ruchu przez IPv6 (mitm6)',
        'mitm6_whole_segment' => 'Przejmowanie ruchu IPv6 w całym segmencie (mitm6)',
        'db_post_auth' => 'Dalsze testy po zalogowaniu do bazy danych',
        'db_pii_sampling' => 'Wyszukiwanie danych osobowych w bazach danych',
        'account_password_tests' => 'Próby haseł domyślnych i słabych',
        'ssh_legacy_algorithms' => 'Próby haseł SSH na starszych urządzeniach',
        'nse_vuln_all' => 'Pełny zestaw skryptów NSE wykrywających podatności',
        'account_lockout_policy' => 'Próby haseł bez ochrony przed blokadą kont',
        'nuclei_js_state_changing' => 'Szablony Nuclei mogące zmienić dane',
        'nuclei_state_changing' => 'Szablony Nuclei mogące zmienić dane',
        'nuclei_js_service_stop' => 'Szablony Nuclei mogące zatrzymać usługę',
        'nuclei_service_stop' => 'Szablony Nuclei mogące zatrzymać usługę',
        'nuclei_external_services' => 'Szablony Nuclei korzystające z usług zewnętrznych',
        'nse_state_changing' => 'Skrypty NSE mogące zmienić dane',
        'vulners_online' => 'Wyszukiwanie podatności w katalogu online',
        'udp_top_ports' => 'Skanowanie portów UDP',
        'http_enum' => 'Wyliczanie ścieżek WWW',
        'zerologon' => 'Test Zerologon na kontrolerach domeny',
        'authenticated_audit' => 'Audyt z użyciem konta',
        'authenticated_ssh' => 'Audyt przez SSH z użyciem konta',
    ];

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, array<string, mixed>>  $groups  coverage groups, as ReportFacts builds them
     * @return array{exclusions: list<array{kind: string, reason: string, items: list<string>}>, parts_excluded: int, risks_enabled: list<string>}
     */
    public static function read(array $document, array $groups): array
    {
        $parts = is_array($document['audit_parts'] ?? null) ? $document['audit_parts'] : [];
        $labels = array_column(array_map(fn (string $k, array $g): array => [$k, $g['label']], array_keys($groups), $groups), 1, 0);
        $byKind = [];
        $count = 0;

        foreach (is_array($parts['not_executed'] ?? null) ? $parts['not_executed'] : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['part'] ?? null)) {
                continue;
            }

            $count++;
            $decider = is_string($entry['disabled_part'] ?? null) ? $entry['disabled_part'] : $entry['part'];

            // The whole group is off and named itself; its sub-tests add nothing.
            if ($decider !== $entry['part'] && isset($labels[$decider])) {
                continue;
            }

            $kind = ($entry['setting'] ?? null) === 'client_safe_default' ? 'safety' : 'operator';
            $reason = is_string($entry['operator_reason'] ?? null) ? trim($entry['operator_reason']) : '';
            $label = self::label($entry['part'], $labels).($reason !== '' ? ' (powód: '.mb_substr($reason, 0, 200).')' : '');
            $byKind[$kind][$label] = ($byKind[$kind][$label] ?? 0) + 1;
        }

        // A probe that reports the group but not the parts still said enough.
        foreach ($groups as $group) {
            if ($count === 0 && $group['excluded'] && $group['reason_code'] === self::DISABLED_BY_OPERATOR) {
                $byKind['operator'][$group['label']] = 1;
            }

            if ($group['reason_code'] === self::RETEST_NOT_SELECTED) {
                $byKind['retest'][$group['label']] = 1;
            }
        }

        $withheld = $parts['client_consent_withheld'] ?? null;

        if (is_array($withheld) && $withheld !== []) {
            $byKind['consent'] = [];

            foreach (array_filter((array) ($withheld['parts'] ?? []), is_string(...)) as $part) {
                $byKind['consent'][self::label($part, $labels)] = 1;
            }

            if (($withheld['accounts_withheld'] ?? false) === true) {
                $byKind['consent']['Audyt z użyciem kont podanych wcześniej'] = 1;
            }
        }

        $exclusions = [];

        foreach (self::REASONS as $kind => $reason) {
            if (isset($byKind[$kind])) {
                $exclusions[] = ['kind' => $kind, 'reason' => $reason, 'items' => self::items($byKind[$kind])];
            }
        }

        $risks = [];

        foreach (array_filter((array) ($parts['client_risks_enabled'] ?? []), is_string(...)) as $part) {
            $label = self::label($part, $labels);
            $risks[$label] = ($risks[$label] ?? 0) + 1;
        }

        return ['exclusions' => $exclusions, 'parts_excluded' => $count, 'risks_enabled' => self::items($risks)];
    }

    /** @param  array<string, string>  $groups */
    private static function label(string $part, array $groups): string
    {
        return match (true) {
            isset(self::PARTS[$part]) => self::PARTS[$part],
            isset($groups[$part]) => $groups[$part],
            str_starts_with($part, 'nse_slow_') => self::SLOW_NSE,
            default => ucfirst(str_replace('_', ' ', mb_substr($part, 0, 80))),
        };
    }

    /**
     * @param  array<string, int>  $labels
     * @return list<string>
     */
    private static function items(array $labels): array
    {
        return array_map(
            fn (string $label, int $n): string => str_starts_with($label, self::SLOW_NSE) && $n > 1 ? $label.' ('.$n.')' : $label,
            array_keys($labels),
            $labels,
        );
    }
}
