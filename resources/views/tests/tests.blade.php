@extends('site.layout')

@section('title', 'Zakres badania i silnik audytu | Pensec')
@section('description', 'Specyfikacja silnika audytu Pensec: rozpoznanie sieci, enumeracja usług, testy podatności, wykrywanie urządzeń przemysłowych ICS/OT oraz diagnostyka.')

@section('content')
    @php
        $scope = File::json(resource_path('scope.json'));
    @endphp
    <header class="page-head">
        <div class="wrap">
            <h1>Pełny zakres badania</h1>
            <p>Lista testów wykonywanych w jednym badaniu. Wyszukiwarka przyjmuje nazwę usługi, protokołu albo narzędzia.</p>
            {{-- Bez JavaScriptu pasek nie ma czego filtrować, więc pokazuje go dopiero skrypt. --}}
            <div class="search glass" id="scope-search" role="search" hidden>
                <label class="sr-only" for="q">Szukaj testu</label>
                <input class="field" id="q" type="search" autocomplete="off" placeholder="Szukaj: SMB, Modbus, PESEL">
                <div class="chips" role="group" aria-label="Miejsce">
                    <button class="chip" type="button" data-place="" aria-pressed="true">Wszystkie</button>
                    @foreach ($scope['places'] as $key => $label)
                        <button class="chip" type="button" data-place="{{ $key }}" aria-pressed="false">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>
    </header>

    <section class="wrap scope" id="scope" aria-label="Lista testów">
        <p class="scope-count" role="status" id="scope-count">Liczba testów: {{ collect($scope['areas'])->sum(fn (array $area): int => count($area['tests'])) }}</p>
        @foreach ($scope['areas'] as $area)
            <section class="scope-area" data-place="{{ $area['place'] }}">
                <h2>{{ $area['title'] }}</h2>
                <ul>
                    @foreach ($area['tests'] as $test)
                        <li>{{ $test['name'] }}@if ($test['tools'] !== []) <span class="mono">{{ implode(', ', $test['tools']) }}</span>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        <div class="scope-empty" id="scope-empty" hidden>
            <p>Brak testu o takiej nazwie.</p>
            <button class="button" type="button" id="scope-reset">Pokaż wszystkie</button>
        </div>
    </section>
@endsection
