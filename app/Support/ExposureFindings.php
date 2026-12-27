<?php

namespace App\Support;

/**
 * Reads what the exposure modules found out of the facts beside their status.
 *
 * The probe puts `status: ok` on a module that ran to the end, whatever it
 * found, and states the result in its own fields (`successful_logins`,
 * `anonymous_bind`, ...). Reading the status alone turned a confirmed default
 * password into "checked, clean". Categories and grades follow the probe's own
 * accounting; one problem is one category on one device, however many services
 * or observations it was seen on.
 *
 * Account names, directory entries and sample users are deliberately not
 * carried over: a document needs to say that a login worked, not which one.
 */
class ExposureFindings
{
    private const SERVICES = ['ssh' => 'SSH', 'ftp' => 'FTP', 'telnet' => 'Telnet'];

    /**
     * @param  array<array-key, mixed>  $value  the module's whole section
     * @return array{findings: list<array<string, mixed>>, rest: array<array-key, mixed>} what was found, and the entries left to read by status
     */
    public static function read(string $module, array $value): array
    {
        return match ($module) {
            'smb_null_sessions' => self::perEntry($value, SmbExposure::findings(...)),
            'ldap_leaks' => self::perEntry($value, self::directory(...)),
            'default_credentials' => self::credentials($value),
            'broadcast_poisoning_risks' => self::broadcast($value),
            default => ['findings' => [], 'rest' => $value],
        };
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @param  callable(array<string, mixed>, string): list<array<string, mixed>>  $reader
     * @return array{findings: list<array<string, mixed>>, rest: array<array-key, mixed>}
     */
    private static function perEntry(array $value, callable $reader): array
    {
        $findings = [];

        foreach ($value as $key => $result) {
            $found = is_array($result) ? $reader($result, self::ip((string) $key)) : [];

            if ($found !== []) {
                $findings = [...$findings, ...$found];
                unset($value[$key]);
            }
        }

        return ['findings' => $findings, 'rest' => $value];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return list<array<string, mixed>>
     */
    private static function directory(array $result, string $ip): array
    {
        $findings = [];

        if (($result['anonymous_bind'] ?? null) === true) {
            $findings[] = self::finding($ip, 'Katalog LDAP dostępny bez logowania', Severity::HIGH,
                'Każdy w sieci może odczytać wpisy katalogu firmowego.', self::port($result));
        }

        if (($result['password_policy_leaked'] ?? null) === true) {
            $findings[] = self::finding($ip, 'Zasady haseł domeny odczytane bez logowania', Severity::MEDIUM,
                'Znajomość zasad ułatwia odgadywanie haseł.');

            [$weaknesses, $severe] = self::policyWeaknesses($result);

            if ($weaknesses !== []) {
                $findings[] = self::finding($ip, 'Słabe zasady haseł w domenie', $severe ? Severity::HIGH : Severity::MEDIUM,
                    ucfirst(implode(', ', $weaknesses)).'.');
            }
        }

        $users = $result['users_extracted'] ?? 0;

        if (is_numeric($users) && (int) $users > 0) {
            $findings[] = self::finding($ip, 'Lista kont domeny dostępna bez logowania', Severity::HIGH,
                'Liczba odczytanych kont: '.(int) $users.'.');
        }

        return $findings;
    }

    /**
     * The probe's own thresholds; its verdict wins where it sent one.
     *
     * @param  array<string, mixed>  $policy
     * @return array{list<string>, bool} what is weak, and whether passwords are recoverable
     */
    private static function policyWeaknesses(array $policy): array
    {
        $codes = array_filter((array) ($policy['policy_weaknesses'] ?? []), is_string(...));

        if ($codes === []) {
            $length = is_int($policy['min_password_length'] ?? null) ? $policy['min_password_length'] : null;

            if ($length !== null && $length < 8) {
                $codes[] = 'minimum_length_below_8';
            }

            if (($policy['complexity_required'] ?? null) === false && ($length === null || $length < 14)) {
                $codes[] = 'complexity_not_required';
            }

            if (in_array('DOMAIN_PASSWORD_STORE_CLEARTEXT', (array) ($policy['password_properties'] ?? []), true)) {
                $codes[] = 'reversible_encryption_enabled';
            }
        }

        $texts = [
            'minimum_length_below_8' => 'dopuszczone hasła krótsze niż 8 znaków',
            'complexity_not_required' => 'brak wymogu złożoności haseł',
            'reversible_encryption_enabled' => 'hasła przechowywane w postaci odwracalnej',
        ];

        return [
            array_values(array_unique(array_map(fn (string $c): string => $texts[$c] ?? 'inna słabość zasad haseł', $codes))),
            in_array('reversible_encryption_enabled', $codes, true),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array{findings: list<array<string, mixed>>, rest: array<array-key, mixed>}
     */
    private static function credentials(array $value): array
    {
        $issues = [];

        foreach ($value as $key => $result) {
            $logins = is_array($result) && is_array($result['successful_logins'] ?? null) ? $result['successful_logins'] : [];

            if ($logins === []) {
                continue;
            }

            unset($value[$key]);
            $ip = self::ip((string) $key);
            $suffix = mb_strtolower(substr((string) strrchr((string) $key, '_'), 1));
            $service = self::SERVICES[$suffix] ?? 'usługa';

            foreach ($logins as $login) {
                $login = is_array($login) ? $login : [];
                $confirmed = ($login['credential_confirmed'] ?? null) !== false;

                [$kind, $title, $note] = match (true) {
                    (bool) ($login['no_authentication'] ?? false) => ['open', $service.' dostępny bez logowania', 'Każdy w sieci dostaje dostęp do urządzenia bez podawania hasła.'],
                    (bool) ($login['accepts_any_credentials'] ?? false) => ['any-'.$suffix, $service.' przyjmuje dowolny login i hasło', 'Logowanie nie chroni tej usługi.'],
                    $confirmed => ['default', 'Domyślne lub słabe hasło przyjęte przez urządzenie', 'Sonda zalogowała się hasłem z listy powszechnie znanych. Hasła nie zapisano w raporcie.'],
                    default => ['candidate', 'Domyślne lub słabe hasło prawdopodobnie przyjęte przez urządzenie', 'Urządzenie przyjęło hasło, ale nie udało się potwierdzić dostępu.'],
                };

                // An unproven password is a category of its own; for the other
                // kinds proof only decides the weight.
                $level = $confirmed ? Severity::CRITICAL : Severity::HIGH;
                $port = self::port($login) ?? self::port($result);
                $issue = &$issues[$ip.'|'.$kind];
                $issue ??= self::finding($ip, $title, $level, $note) + ['confirmed' => $confirmed, 'places' => []];

                if (Severity::rank($level) < Severity::rank($issue['severity'])) {
                    $issue['severity'] = $level;
                }

                $issue['confirmed'] = $issue['confirmed'] || $confirmed;
                $issue['places'][$service.($port !== null ? ', '.$port : '')] = true;
                $issue['seen'] = ($issue['seen'] ?? 0) + 1;
                unset($issue);
            }
        }

        $findings = array_map(function (array $issue): array {
            $issue['where'] = implode('; ', array_keys($issue['places']));
            $issue['occurrences'] = $issue['seen'];
            unset($issue['places'], $issue['seen']);

            return $issue;
        }, array_values($issues));

        return ['findings' => $findings, 'rest' => $value];
    }

    /**
     * One station answering over LLMNR and NBT-NS is one problem; captured
     * login material is another. Everything else is read by status, as before.
     *
     * @param  array<array-key, mixed>  $value
     * @return array{findings: list<array<string, mixed>>, rest: array<array-key, mixed>}
     */
    private static function broadcast(array $value): array
    {
        $issues = [];

        foreach ($value as $key => $item) {
            $type = is_array($item) ? ($item['type'] ?? null) : null;
            $material = $type === 'CREDENTIAL_MATERIAL_OBSERVED';

            if (! $material && ! (in_array($type, ['LLMNR', 'NBT-NS'], true) && ($item['finding_type'] ?? null) === 'protocol_observation')) {
                continue;
            }

            unset($value[$key]);
            $ip = is_string($item['source_ip'] ?? null) && $item['source_ip'] !== '' ? $item['source_ip'] : null;
            $level = Severity::ofProbeWord($item['severity'] ?? null);
            $issue = &$issues[$ip.'|'.($material ? 'material' : 'protocol')];
            $issue ??= $material
                ? self::finding($ip, 'Dane logowania widoczne w ruchu rozgłoszeniowym', $level, 'Można je przechwycić i próbować złamać poza siecią.')
                : self::finding($ip, 'Urządzenie szuka nazw przez LLMNR lub NBT-NS', $level, 'Fałszywa odpowiedź pozwala przejąć dane logowania.');
            $issue['occurrences'] = ($issue['seen'] = ($issue['seen'] ?? 0) + 1);

            if (Severity::rank($level) < Severity::rank($issue['severity'])) {
                $issue['severity'] = $level;
            }

            unset($issue);
        }

        return [
            'findings' => array_map(fn (array $i): array => array_diff_key($i, ['seen' => true]), array_values($issues)),
            'rest' => $value,
        ];
    }

    /** @return array<string, mixed> */
    private static function finding(?string $ip, string $title, string $severity, string $note, ?string $where = null): array
    {
        return [
            'ip' => $ip,
            'name' => $title,
            'severity' => $severity,
            'assessment' => $title.'. '.$note,
            'note' => $note,
            'where' => $where,
            'occurrences' => 1,
        ];
    }

    /** @param  array<string, mixed>  $result */
    private static function port(array $result): ?string
    {
        return is_int($result['port'] ?? null) ? 'port '.$result['port'] : null;
    }

    private static function ip(string $key): string
    {
        return explode('_', $key, 2)[0];
    }
}
