{{--
    Fixed wording for the two sections that would otherwise be blank when the
    model wrote nothing. States only what the facts prove: no advice is invented,
    the "what to do" lines are the probe's own notes.

    $key: podsumowanie or rekomendacje.
--}}
@php
    use App\Support\Conclusion;
    use App\Support\FindingGroups;
    use App\Support\Polish;
    use App\Support\Severity;

    $kinds = array_values(array_filter(
        FindingGroups::of($facts['findings']),
        fn (array $group): bool => Severity::actionable($facts['findings'][$group[0]]['level']),
    ));
@endphp

@if ($key === 'podsumowanie')
    <p>
        Wykryte urządzenia: {{ $totals['hosts_discovered'] }}.
        @if ($kinds === [])
            {{ Conclusion::nothingFound($facts) }}
        @else
            Ustalenia wymagające działania: {{ $facts['actionable'] }}
            ({{ Polish::count(count($kinds), 'rodzaj problemu', 'rodzaje problemów', 'rodzajów problemów') }}), w tym
            krytyczne: {{ $facts['severity_counts'][Severity::CRITICAL] }},
            wysokie: {{ $facts['severity_counts'][Severity::HIGH] }},
            średnie: {{ $facts['severity_counts'][Severity::MEDIUM] }}.
        @endif
    </p>
    @if ($kinds !== [] && Conclusion::limited($facts))
        <p>Badanie było częściowe, więc nie jest to ocena całej sieci.</p>
    @endif
@elseif ($kinds === [])
    <p>
        {{ Conclusion::nothingFound($facts) }}
        @if (! Conclusion::limited($facts)) Konfigurację należy utrzymać w obecnym stanie. @endif
    </p>
@else
    <p>Problemy do usunięcia, od najpilniejszego. Adresy urządzeń podano w sekcji „Ustalenia według wagi”.</p>
    <ol>
        @foreach (array_slice($kinds, 0, 120) as $group)
            @php $finding = $facts['findings'][$group[0]]; @endphp
            <li>
                <strong>{{ $finding['title'] }}</strong>
                ({{ mb_strtolower(Severity::label($finding['level'])) }}, {{ count($group) === 1 ? ($finding['ip'] ?? 'cała sieć') : Polish::count(count($group), 'miejsce', 'miejsca', 'miejsc') }}{{ $finding['confirmed'] ? '' : ', do potwierdzenia' }}){{ $finding['note'] ? '. '.$finding['note'] : '' }}
            </li>
        @endforeach
    </ol>
    @if (count($kinds) > 120)
        <p>Oraz {{ count($kinds) - 120 }} kolejnych rodzajów problemów o nie wyższej wadze.</p>
    @endif
@endif
