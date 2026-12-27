{{--
    What was left out on purpose, what still needs a person to check, and which
    risky tests were allowed. Kept apart from the gaps: a decision is not a
    failure, and neither is a clean result.
--}}
@php
    $toVerify = $facts['to_verify'] ?? [];
    $negative = $facts['totals']['cve_checks_negative'] ?? 0;
@endphp

@if ($toVerify !== [])
    <div style="background:#f5f8fd; border-left:3px solid #8a97ab; padding:9px 12px; margin:12px 0;">
        <div style="font-weight:bold; color:#0b1426; margin-bottom:5px;">Do weryfikacji ({{ count($toVerify) }})</div>
        <div style="color:#55647f; margin-bottom:6px;">
            Sygnały, których sonda nie potwierdziła. Nie są wliczone do ustaleń powyżej.
        </div>
        @foreach (array_slice($toVerify, 0, 20) as $item)
            <div style="margin-bottom:2px;">&bull; <span class="mono">{{ $item['ip'] ?? 'cała sieć' }} {{ $item['where'] }}</span>: {{ $item['title'] }}</div>
        @endforeach
        @if (count($toVerify) > 20)
            <div style="color:#8a97ab;">… oraz {{ count($toVerify) - 20 }} kolejnych, w pełnym raporcie źródłowym.</div>
        @endif
    </div>
@endif

@if ($negative > 0)
    <div style="color:#55647f; margin:12px 0;">
        Sprawdzenia CVE bez wykazanej podatności: {{ $negative }}
        (różne pary urządzenie i CVE: {{ $facts['totals']['cve_checks_negative_pairs'] }}).
        Wynik dotyczy tylko tych sprawdzeń.
    </div>
@endif

@foreach ($facts['exclusions'] ?? [] as $exclusion)
    <div style="background:#eef2f9; border-left:3px solid #8a97ab; padding:9px 12px; margin:12px 0;">
        <div style="font-weight:bold; color:#0b1426; margin-bottom:5px;">Zakres ograniczony celowo</div>
        <div style="color:#55647f; margin-bottom:6px;">
            {{ $exclusion['reason'] }} Tych obszarów badanie nie oceniło.
        </div>
        @foreach ($exclusion['items'] as $item)
            <div style="margin-bottom:2px;">&bull; {{ $item }}</div>
        @endforeach
    </div>
@endforeach

@if (($facts['risks_enabled'] ?? []) !== [])
    <div style="color:#55647f; margin:12px 0;">
        W tym badaniu dopuszczono testy, które mogą zmienić dane albo zakłócić usługi (dopuszczenie nie
        oznacza, że każdy z nich się wykonał): {{ implode(', ', $facts['risks_enabled']) }}.
    </div>
@endif
