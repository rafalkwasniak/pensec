@php
    use App\Support\Severity;

    $colours = [
        Severity::CRITICAL => ['#7f1d1d', '#fdeaea'],
        Severity::HIGH => ['#8a4b06', '#fdf0d5'],
        Severity::MEDIUM => ['#5b4a1a', '#fbf6e4'],
        Severity::INFO => ['#55647f', '#eef2f9'],
    ];

    // One row per problem, however many devices have it. Ranked most severe
    // first, so what falls past the limit is never the more pressing part. The
    // tiles above always count every finding.
    $groups = App\Support\FindingGroups::of($facts['findings']);
    $listed = array_slice($groups, 0, 120);

    $client = ($variant ?? null) === App\Enums\NarrativeVariant::Client;

    // Manager report: the "Gdzie" column is a location, not a test id. Keep the
    // port, drop the raw script name a reader there does not need. The expert
    // report keeps the full "skrypt · port" locator.
    $whereFor = function (?string $w) use ($client): ?string {
        if (! $client || $w === null) {
            return $w;
        }
        if (preg_match('/·\s*(port\s+\S+)$/u', $w, $m) === 1) {
            return $m[1];
        }

        return preg_match('/^[a-z][a-z0-9-]*$/i', $w) === 1 ? null : $w;
    };
@endphp

@if ($facts['findings'] === [])
    <div class="empty">
        {{ App\Support\Conclusion::nothingFound($facts) }} Poszczególne testy i ich wyniki
        opisano w dalszych sekcjach.
    </div>
@else
    {{-- Weights come from App\Support\Severity, never from the model. --}}
    <table style="width:100%; border-collapse:separate; border-spacing:6px; margin-bottom:12px;">
        <tr>
            @foreach (Severity::ORDER as $level)
                @php ([$ink, $background] = $colours[$level]) @endphp
                <td style="width:25%; background:{{ $facts['severity_counts'][$level] > 0 ? $background : '#f5f8fd' }}; border:1px solid #e2e8f2; border-radius:6px; padding:9px; text-align:center;">
                    <div style="font-size:18px; font-weight:bold; color:{{ $facts['severity_counts'][$level] > 0 ? $ink : '#8a97ab' }};">
                        {{ $facts['severity_counts'][$level] }}
                    </div>
                    <div style="font-size:8px; color:#55647f;">{{ Severity::label($level) }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width:13%;">Waga</th>
                <th style="width:20%;">Gdzie</th>
                <th>Ustalenie</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($listed as $group)
                @php
                    $finding = $facts['findings'][$group[0]];
                    $members = array_map(fn ($i) => $facts['findings'][$i], $group);
                    $cves = array_values(array_unique(array_merge(...array_column($members, 'cves'))));
                    $occurrences = array_sum(array_map(fn ($f) => $f['occurrences'] ?? 1, $members));
                    // A table cell cannot continue on the next page.
                    $places = array_slice($members, 0, 8);
                @endphp
                @php ([$ink, $background] = $colours[$finding['level']]) @endphp
                <tr>
                    <td>
                        <span class="tag" style="background:{{ $background }}; color:{{ $ink }};">
                            {{ Severity::label($finding['level']) }}
                        </span>
                    </td>
                    <td class="mono">
                        @if (count(array_unique(array_column($members, 'where'))) <= 1)
                            {{ implode(', ', array_map(fn ($f) => $f['ip'] ?? 'cała sieć', $places)) }}
                            @if ($whereFor($finding['where']))
                                <div style="color:#8a97ab;">{{ $whereFor($finding['where']) }}</div>
                            @endif
                        @else
                            @foreach ($places as $place)
                                <div>{{ $place['ip'] ?? 'cała sieć' }} <span style="color:#8a97ab;">{{ $whereFor($place['where']) }}</span></div>
                            @endforeach
                        @endif
                        @if (count($members) > count($places))
                            <div style="color:#8a97ab;">i {{ count($members) - count($places) }} innych miejsc, pełna lista w panelu</div>
                        @endif
                    </td>
                    <td>
                        {{ $finding['title'] }}{{ $occurrences > 1 ? ' (wystąpienia: '.$occurrences.')' : '' }}
                        @if ($cves)
                            <div class="mono" style="color:#8a97ab;">
                                {{ implode(', ', array_slice($cves, 0, 8)) }}{{ count($cves) > 8 ? ' i '.(count($cves) - 8).' innych' : '' }}
                            </div>
                        @endif
                        @if (! ($finding['confirmed'] ?? true))
                            <div style="font-size:9px; color:#8a4b06; margin-top:3px;">ustalenie niepotwierdzone, najpierw zweryfikuj</div>
                        @endif
                        @if ($finding['note'])
                            <div style="color:#55647f;">{{ $finding['note'] }}</div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (count($groups) > count($listed))
        <div class="empty">
            Pokazano {{ count($listed) }} najpoważniejszych z {{ count($groups) }} rodzajów ustaleń. Pozostałe nie mają
            wyższej wagi i znajdują się w pełnym raporcie źródłowym.
        </div>
    @endif
@endif

@if ($facts['gaps'] !== [])
    {{-- Deliberately not merged into the table above. A test that never ran is
         not a mild finding; sorted among them it would sit below real problems,
         when it is exactly what hides them. --}}
    <div style="background:#fdf6ea; border-left:3px solid #b45309; padding:9px 12px; margin-top:12px;">
        <div style="font-weight:bold; color:#8a4b06; margin-bottom:5px;">
            Luki w pokryciu badania ({{ count($facts['gaps']) }})
        </div>
        <div style="color:#55647f; margin-bottom:6px;">
            Poniższe testy nie dostarczyły wyniku. Tych obszarów badanie nie sprawdziło, więc nie
            można ich uznać ani za bezpieczne, ani za zagrożone.
        </div>
        @foreach ($facts['gaps'] as $gap)
            @php ($hosts = $gap['hosts'] ?? []) @endphp
            <div style="margin-bottom:2px;">
                &bull; {{ $gap['ip'] ? $gap['ip'].': ' : '' }}{{ $gap['title'] }}
                @if ($hosts !== [])
                    <span class="mono" style="color:#8a97ab;">({{ implode(', ', array_slice($hosts, 0, 6)) }}{{ count($hosts) > 6 ? ' i '.(count($hosts) - 6).' innych' : '' }})</span>
                @endif
            </div>
        @endforeach
    </div>
@endif

@include('pdf.partials._zakres', ['facts' => $facts])
@include('pdf.partials._uwagi_sondy', ['facts' => $facts])
