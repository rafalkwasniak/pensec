<?php

namespace App\Support;

/**
 * Turns one host's SMB result into findings.
 *
 * The probe puts `status: ok` on the module and the shares beside it, so the
 * status says the check ran, not that it came back clean. Categories and
 * grades follow the probe's own accounting: a share anybody can write to is
 * critical, one anybody can read is high, a bare null session is medium.
 */
class SmbExposure
{
    /**
     * @param  array<string, mixed>  $result
     * @return list<array{ip: string, name: string, severity: string, assessment: string, note: string|null, occurrences: int}>
     */
    public static function findings(array $result, string $ip): array
    {
        $findings = [];

        foreach ([
            'open_shares' => 'Udziały plików SMB dostępne bez logowania',
            'guest_shares' => 'Udziały plików SMB dostępne dla konta gościa',
        ] as $key => $title) {
            $names = [];
            $writable = false;

            foreach (is_array($result[$key] ?? null) ? $result[$key] : [] as $share) {
                $access = is_array($share) && is_string($share['access'] ?? null) ? $share['access'] : '';
                $name = is_array($share) ? ($share['share'] ?? null) : $share;
                $canWrite = str_contains(mb_strtoupper($access), 'WRITE');
                $writable = $writable || $canWrite;
                $names[] = (is_string($name) && $name !== '' ? self::shareName($name) : 'udział bez nazwy')
                    .($canWrite ? ' (odczyt i zapis)' : '');
            }

            if ($names !== []) {
                $findings[] = self::finding($ip, $title, $writable ? 'critical' : 'high', self::listed($names), count($names));
            }
        }

        $ipc = $result['null_session_ipc'] ?? null;

        if (is_array($ipc) && ($ipc['accepted'] ?? true) !== false) {
            $findings[] = self::finding($ip, 'Serwer SMB przyjmuje sesję anonimową', 'medium',
                'Połączenie bez loginu i hasła pozwala odpytywać serwer o jego zasoby.', 1);
        }

        if (is_array($result['loot_files'] ?? null) && $result['loot_files'] !== []) {
            $findings[] = self::finding($ip, 'Pliki o nazwach wskazujących na dane wrażliwe w udziałach SMB', 'medium',
                'Ocena po nazwie pliku, wymaga sprawdzenia zawartości.', 1);
        }

        return $findings;
    }

    /** @return array{ip: string, name: string, severity: string, assessment: string, note: string|null, occurrences: int} */
    private static function finding(string $ip, string $title, string $severity, string $note, int $occurrences): array
    {
        return [
            'ip' => $ip,
            'name' => $title,
            'severity' => $severity,
            'assessment' => $title.'. '.$note,
            'note' => $note,
            'occurrences' => $occurrences,
        ];
    }

    private static function shareName(string $path): string
    {
        $parts = array_values(array_filter(explode('\\', $path), fn (string $p): bool => $p !== ''));

        return mb_substr(end($parts) ?: $path, 0, 80);
    }

    /** @param  list<string>  $names */
    private static function listed(array $names): string
    {
        return implode(', ', array_slice($names, 0, 8)).(count($names) > 8 ? ' i '.(count($names) - 8).' innych' : '');
    }
}
