{{--
    The probe's own sentences about its limits, word for word. First what a
    person has to check on the devices after the audit.
--}}
@php
    use App\Support\ProbeNotes;

    [$afterTest, $limits] = collect($facts['probe_notes'] ?? [])->partition(ProbeNotes::isAfterTest(...));
@endphp

@if ($afterTest->isNotEmpty())
    <div style="background:#fdf6ea; border-left:3px solid #b45309; padding:9px 12px; margin:12px 0;">
        <div style="font-weight:bold; color:#8a4b06; margin-bottom:5px;">Do sprawdzenia na urządzeniach po badaniu</div>
        @foreach ($afterTest as $note)
            <div style="color:#8a4b06; margin-bottom:2px;">{{ $note }}</div>
        @endforeach
    </div>
@endif

@if ($limits->isNotEmpty())
    <div style="background:#f5f8fd; border-left:3px solid #8a97ab; padding:9px 12px; margin:12px 0;">
        <div style="font-weight:bold; color:#0b1426; margin-bottom:5px;">Uwagi sondy do zakresu i wyników</div>
        <div style="color:#55647f; margin-bottom:6px;">Zdania zapisane przez sondę, przytoczone bez zmian.</div>
        @foreach ($limits as $note)
            <div style="margin-bottom:3px;">&bull; {{ $note }}</div>
        @endforeach
    </div>
@endif
