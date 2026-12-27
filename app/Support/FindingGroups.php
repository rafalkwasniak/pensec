<?php

namespace App\Support;

/**
 * Puts the same problem seen on many devices into one group.
 *
 * A neglected network of a thousand devices carries thousands of findings but
 * only some dozens of different problems. Written about one by one they would
 * have to be cut short; as groups they all fit, and every address is kept.
 */
class FindingGroups
{
    /**
     * @param  list<array<string, mixed>>  $findings  ordered most severe first
     * @return list<non-empty-list<int>> positions in $findings, in their order
     */
    public static function of(array $findings): array
    {
        $groups = [];

        foreach ($findings as $index => $finding) {
            $groups[self::key($finding)][] = $index;
        }

        return array_values($groups);
    }

    /**
     * The kinds of device a group sits on, each with its places, most common
     * first. The way to fix one problem differs between a camera and a switch.
     *
     * @param  array<string, mixed>  $facts
     * @param  list<int>  $group
     * @return array<string, list<string>> device type => "address where"
     */
    public static function devices(array $facts, array $group): array
    {
        $hosts = array_column($facts['hosts'], null, 'ip');
        $types = [];

        foreach ($group as $index) {
            $finding = $facts['findings'][$index];
            $host = $finding['ip'] !== null ? ($hosts[$finding['ip']] ?? []) : [];
            $type = implode(', ', array_filter([
                $host['vendor'] ?? null,
                $host['model'] ?? null,
                ($host['os'] ?? null) !== null ? 'system '.$host['os'] : null,
            ]));

            $types[$type][] = self::place($finding);
        }

        uasort($types, fn (array $a, array $b): int => count($b) <=> count($a));

        return $types;
    }

    /** @param array<string, mixed> $finding */
    public static function place(array $finding): string
    {
        return trim(($finding['ip'] ?? 'cała sieć').' '.($finding['where'] ?? ''));
    }

    /**
     * Same weight, same certainty, same test, same problem. How many CVEs a
     * version matched differs from host to host and is not a different problem.
     *
     * @param  array<string, mixed>  $finding
     */
    private static function key(array $finding): string
    {
        return implode('|', [
            $finding['level'],
            ($finding['confirmed'] ?? true) ? '1' : '0',
            $finding['source'],
            preg_replace('/ \(\d+ CVE, najwyższy CVSS [\d.]+\)$/u', '', $finding['title']),
        ]);
    }
}
