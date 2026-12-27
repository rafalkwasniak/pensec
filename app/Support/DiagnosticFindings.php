<?php

namespace App\Support;

/**
 * Problems a diagnostic states through more than one plain flag: lists of
 * findings of its own, or a verdict left open because nobody told the probe
 * which servers are authorised. Diagnostics adds them to the readings it shows.
 *
 * `severity` is the probe's word. A "low" one is kept as an informational row,
 * because these documents have no lower step.
 */
class DiagnosticFindings
{
    /** @var array<string, string> */
    private const CONTROL_PLANE = [
        'routing_protocol_on_access_port' => 'Protokół routingu widoczny na zwykłym porcie sieci. Obce urządzenie może wpływać na trasy ruchu.',
        'fhrp_without_auth' => 'Protokół zapasowej bramy widoczny na zwykłym porcie sieci. Obce urządzenie może próbować przejąć rolę bramy.',
        'unauthorized_ipv6_router_advertisement' => 'Nieuprawnione urządzenie ogłasza się jako router IPv6.',
        'ipv6_router_advertisement_sources_unreviewed' => 'Kilka urządzeń ogłasza się jako router IPv6, a lista uprawnionych nie została podana.',
    ];

    /** @var array<string, string> */
    private const WIFI = [
        'wifi_open_network' => 'brak szyfrowania, każdy w zasięgu może się połączyć i podsłuchać ruch',
        'wifi_wep_network' => 'szyfrowanie WEP, które można złamać w kilka minut',
        'wifi_legacy_wpa_tkip' => 'dopuszczone przestarzałe szyfrowanie WPA/TKIP',
        'wifi_wps_enabled' => 'włączony WPS, który ułatwia uzyskanie dostępu',
        'wifi_pmf_disabled' => 'brak ochrony ramek zarządzających (PMF), można rozłączać urządzenia',
        'wifi_wpa3_transition_mode' => 'tryb przejściowy WPA2/WPA3 pozwala obniżyć poziom ochrony',
        'wifi_possible_evil_twin' => 'możliwy fałszywy punkt dostępowy o tej samej lub podobnej nazwie',
    ];

    /**
     * @param  array<string, mixed>  $value
     * @return list<array{label: ?string, value: string, concern: bool, level: string, gap: bool, known: bool, ip: ?string, confirmed: bool}>
     */
    public static function read(string $key, array $value): array
    {
        return match ($key) {
            'rogue_dhcp' => self::dhcp($value),
            'rogue_dhcpv6' => self::dhcpv6($value),
            'control_plane_exposure' => self::controlPlane($value),
            'wireless_security' => self::wifi($value),
            // The older flag already says the same thing in its own sentence.
            'ipv6_spoofing' => ($value['dhcpv6_lease_accepted'] ?? null) === true && ($value['ipv6_spoofing_vulnerable'] ?? null) !== true
                ? [self::row('Urządzenie w sieci przyjęło adres od podstawionego serwera DHCPv6. Można przejąć jego ruch.', Severity::HIGH)]
                : [],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $value
     * @return list<array<string, mixed>>
     */
    private static function dhcp(array $value): array
    {
        return ($value['rogue_dhcp_detected'] ?? null) === null && ($value['multiple_dhcp_responders'] ?? null) === true
            ? [self::row('Na zapytania odpowiada kilka serwerów DHCP. Trzeba sprawdzić, czy wszystkie są uprawnione.', Severity::MEDIUM, confirmed: false)]
            : [];
    }

    /**
     * @param  array<string, mixed>  $value
     * @return list<array<string, mixed>>
     */
    private static function dhcpv6(array $value): array
    {
        // A detected rogue server has its sentence in Diagnostics::KNOWN.
        if (($value['rogue_dhcpv6_detected'] ?? null) !== null
            || ! is_array($value['dhcpv6_servers'] ?? null) || $value['dhcpv6_servers'] === []
            || ! empty($value['authorized_dhcpv6_servers'])) {
            return [];
        }

        return ($value['multiple_dhcpv6_responders'] ?? null) === true
            ? [self::row('Na zapytania odpowiada kilka serwerów DHCPv6. Trzeba sprawdzić, czy wszystkie są uprawnione.', Severity::MEDIUM, confirmed: false)]
            : [self::row('W sieci działa serwer DHCPv6. Trzeba sprawdzić, czy jest uprawniony.', Severity::INFO, confirmed: false)];
    }

    /**
     * @param  array<string, mixed>  $value
     * @return list<array<string, mixed>>
     */
    private static function controlPlane(array $value): array
    {
        $rows = [];

        foreach (is_array($value['findings'] ?? null) ? $value['findings'] : [] as $finding) {
            $text = is_array($finding) && is_string($finding['id'] ?? null) ? (self::CONTROL_PLANE[$finding['id']] ?? null) : null;

            if ($text === null || ! in_array($finding['severity'] ?? null, ['high', 'medium'], true)) {
                continue;
            }

            $source = $finding['source_address'] ?? null;
            $protocol = is_string($finding['protocol'] ?? null) && $finding['protocol'] !== '' ? mb_strtoupper($finding['protocol']).': ' : '';
            $rows[] = self::row($protocol.$text, Severity::ofProbeWord($finding['severity']), is_string($source) && $source !== '' ? $source : null);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return list<array<string, mixed>>
     */
    private static function wifi(array $value): array
    {
        $rows = [];

        foreach (is_array($value['survey']['findings'] ?? null) ? $value['survey']['findings'] : [] as $finding) {
            $text = is_array($finding) && is_string($finding['category'] ?? null) ? (self::WIFI[$finding['category']] ?? null) : null;

            if ($text === null) {
                continue;
            }

            $ssid = is_string($finding['ssid'] ?? null) && $finding['ssid'] !== '' ? 'Sieć Wi-Fi „'.mb_substr($finding['ssid'], 0, 64).'”' : 'Ukryta sieć Wi-Fi';
            $rows[] = self::row($ssid.': '.$text.'.', Severity::ofProbeWord($finding['severity'] ?? null),
                confirmed: $finding['category'] !== 'wifi_possible_evil_twin');
        }

        return $rows;
    }

    /** @return array{label: ?string, value: string, concern: bool, level: string, gap: bool, known: bool, ip: ?string, confirmed: bool} */
    private static function row(string $text, string $level, ?string $ip = null, bool $confirmed = true): array
    {
        return ['label' => null, 'value' => $text, 'concern' => true, 'level' => $level, 'gap' => false, 'known' => true, 'ip' => $ip, 'confirmed' => $confirmed];
    }
}
