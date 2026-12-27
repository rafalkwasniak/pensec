@php $group = $facts['coverage']['port_scanning'] ?? null; @endphp
@include('pdf.partials._pokrycie', ['group' => $group])

@if ($facts['services'] === [] && (($group['problem'] ?? false) && ! $group['ran']))
    {{-- The note above already says the scan did not happen; "no open ports" would contradict it. --}}
@elseif ($facts['services'] === [] && ! collect($facts['hosts'])->contains(fn ($h) => $h['scanned']))
    {{-- No host was scanned, so an empty table is missing data, not a clean result. --}}
    <div class="empty">Raport nie zawiera wyników skanowania portów, więc usług w sieci nie oceniono.</div>
@elseif ($facts['services'] === [])
    <div class="empty">
        Żadne z wykrytych urządzeń nie wystawiło otwartego portu spośród badanych.
        {{ ($group['problem'] ?? false) ? 'Wynik dotyczy' : 'To dobry wynik, ale dotyczy' }} wyłącznie portów objętych tym skanowaniem.
    </div>
@elseif (count($facts['services']) > 300)
    {{-- A row per port would take hundreds of pages and more memory than the
         server gives one request. The same services, one row per kind. --}}
    @php
        $kinds = [];
        foreach ($facts['services'] as $service) {
            $kinds[$service['port'].'/'.$service['transport']."\n".$service['service']."\n".($service['version'] ?? 'nie ustalono')][] = $service['ip'];
        }
        uasort($kinds, fn ($a, $b) => count($b) <=> count($a));
        $shown = array_slice($kinds, 0, 300, true);
    @endphp
    <table class="data">
        <thead>
            <tr>
                <th style="width:14%;">Port</th>
                <th style="width:17%;">Usługa</th>
                <th>Wersja rozpoznana przez sondę</th>
                <th style="width:13%;">Urządzeń</th>
                <th style="width:27%;">Adresy</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($shown as $kind => $ips)
                @php [$port, $name, $version] = explode("\n", $kind); @endphp
                <tr>
                    <td class="mono">{{ $port }}</td>
                    <td>{{ $name }}</td>
                    <td>{{ $version }}</td>
                    <td>{{ count($ips) }}</td>
                    <td class="mono">{{ implode(', ', array_slice($ips, 0, 6)) }}{{ count($ips) > 6 ? ' i '.(count($ips) - 6).' innych' : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="font-size:9px; color:#667a96;">
        Otwartych portów łącznie: <strong>{{ $totals['open_ports'] }}</strong>,
        na <strong>{{ $totals['hosts_with_open_ports'] }}</strong> urządzeniach. Sieć jest duża, więc usługi
        zebrano według rodzaju ({{ count($shown) < count($kinds) ? 'pokazano '.count($shown).' z '.count($kinds) : count($kinds) }}).
        Pełna lista jest w raporcie źródłowym.
    </p>
@else
    <table class="data">
        <thead>
            <tr>
                <th style="width:22%;">Urządzenie</th>
                <th style="width:14%;">Port</th>
                <th style="width:20%;">Usługa</th>
                <th>Wersja rozpoznana przez sondę</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($facts['services'] as $service)
                <tr>
                    <td class="mono">{{ $service['ip'] }}</td>
                    <td class="mono">{{ $service['port'] }}/{{ $service['transport'] }}</td>
                    <td>{{ $service['service'] }}</td>
                    <td>{{ $service['version'] ?? 'nie ustalono' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="font-size:9px; color:#667a96;">
        Otwartych portów łącznie: <strong>{{ $totals['open_ports'] }}</strong>,
        na <strong>{{ $totals['hosts_with_open_ports'] }}</strong> urządzeniach.
    </p>
@endif
