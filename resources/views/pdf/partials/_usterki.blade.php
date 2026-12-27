{{--
    Repairs by problem: one card per problem with every device it sits on, then
    the steps. Addresses and weights come from $facts and the stored $plan; the
    model wrote only the steps, and a problem without them says so.
--}}
@php
    use App\Support\FindingGroups;
    use App\Support\Polish;
    use App\Support\Severity;
    use App\Services\RepairPlan;
    use Illuminate\Support\Str;

    $missing = count(RepairPlan::missing($plan, $steps));
@endphp

{{-- Only the count: why it happened is the operator's business, not the client's. --}}
@if ($missing > 0 && ! $withoutAi)
    <div class="notice"><strong>Przewodnik niepełny: brak kroków dla {{ $missing }} z {{ $plan['asked'] }} rodzajów usterek.</strong></div>
@endif

@foreach (array_slice($plan['kinds'], 0, $plan['asked']) as $i => $kind)
    @php
        $number = $i + 1;
        $finding = $facts['findings'][$kind[0]];
        [$ink, $bg] = $levelInk[$finding['level']] ?? ['#55647f', '#eef2f9'];
        $cves = array_values(array_unique(array_merge(...array_map(fn ($n) => $facts['findings'][$n]['cves'], $kind))));
    @endphp

    <div class="card">
        <div class="card-head">
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="vertical-align:top;">
                        <span style="font-size:12px; font-weight:bold; color:#0b1426;">{{ $number }}. {{ $finding['title'] }}</span>
                    </td>
                    <td style="vertical-align:top; text-align:right; width:90px;">
                        <span class="tag" style="color:{{ $ink }}; background:{{ $bg }};">{{ Severity::label($finding['level']) }}</span>
                    </td>
                </tr>
            </table>
            @if (! $finding['confirmed'])
                <div style="font-size:9px; color:#8a4b06; margin-top:3px;">ustalenie niepotwierdzone, najpierw zweryfikuj</div>
            @endif
            @php $types = FindingGroups::devices($facts, $kind); @endphp
            @foreach ($types as $type => $places)
                <div style="font-size:9px; color:#55647f; margin-top:3px;">
                    @if ($type !== '' || count($types) > 1)<strong>{{ $type ?: 'Pozostałe' }}</strong>&nbsp;@endif
                    @if (count($places) > 1)({{ Polish::count(count($places), 'miejsce', 'miejsca', 'miejsc') }})&nbsp;@endif
                    <span class="mono">{{ implode('; ', $places) }}</span>
                </div>
            @endforeach
            @if ($finding['note'])
                <div style="font-size:9px; color:#55647f; margin-top:3px;">{{ Str::limit($finding['note'], 300) }}</div>
            @endif
            @if ($cves !== [])
                <div class="mono" style="color:#55647f; margin-top:3px;">{{ implode(', ', array_slice($cves, 0, 8)) }}{{ count($cves) > 8 ? ' i '.(count($cves) - 8).' innych' : '' }}</div>
            @endif
        </div>

        @if (! $withoutAi)
            <div class="card-body">
                @if (isset($steps[$number]))
                    {!! $markdown($steps[$number]) !!}
                @else
                    <div class="empty" style="margin-bottom:8px;">
                        Kroki dla tej usterki nie zostały wygenerowane. Ustalenie pozostaje do naprawy -
                        zaplanuj działanie na podstawie opisu powyżej.
                    </div>
                @endif
            </div>
        @endif
    </div>
@endforeach

@if (count($plan['kinds']) > $plan['asked'])
    <h2 style="font-size:13px; color:#0b1426; margin:18px 0 8px;">{{ $withoutAi ? 'Pozostałe usterki' : 'Pozostałe usterki, bez kroków naprawy' }}</h2>
    <p>Powyżej są najpilniejsze rodzaje usterek. Poniższe również wymagają naprawy.</p>
    @foreach (array_slice($plan['kinds'], $plan['asked']) as $kind)
        @php $finding = $facts['findings'][$kind[0]]; @endphp
        <div style="font-size:9px; margin-bottom:5px;">
            <strong>[{{ Severity::label($finding['level']) }}] {{ $finding['title'] }}</strong>
            <span class="mono">{{ implode('; ', array_map(fn ($n) => FindingGroups::place($facts['findings'][$n]), $kind)) }}</span>
        </div>
    @endforeach
@endif
