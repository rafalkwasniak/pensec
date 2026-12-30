@extends('site.layout')

@section('title', 'Kontakt i zamówienie audytu bezpieczeństwa sieci | Pensec')
@section('description', 'Formularz zamówienia audytu bezpieczeństwa sieci wewnętrznej firmy lub zakładu przemysłowego oraz zadawania pytań o zakres badania.')

@section('content')
    <header class="page-head">
        <div class="wrap">
            <h1>Wycena i pytania</h1>
            <p>Zapytanie trafia bezpośrednio do zespołu prowadzącego badania.</p>
        </div>
    </header>

    <div class="wrap section split contact">
        <section aria-label="Formularz">@include('site.lead-form')</section>
        <aside class="hint">
            <h2>Co przyspiesza wycenę</h2>
            <ul>
                <li>Przybliżona liczba urządzeń i segmentów</li>
                <li>Liczba lokalizacji</li>
                <li>Bazy danych i usługi katalogowe</li>
                <li>Obecność automatyki przemysłowej</li>
            </ul>
            <h2>Co dzieje się dalej</h2>
            <p>Na podstawie opisu przygotowywana jest wycena. Przed rozpoczęciem prac ustalane są zasady badania i zawierana jest umowa o zachowaniu poufności.</p>
            <p><a href="/jak-przebiega-audyt">Jak przebiega audyt</a></p>
            <p><a href="/wiedza">Koszt i zakres w bazie wiedzy</a></p>
        </aside>
    </div>
@endsection
