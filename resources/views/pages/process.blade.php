@extends('site.layout')

@section('title', 'Jak przebiega audyt bezpieczeństwa sieci | Pensec')
@section('description', 'Przebieg audytu Pensec krok po kroku: umieszczenie urządzenia w sieci, badanie, raport menedżerski i techniczny, naprawa oraz bezpłatny audyt potwierdzający.')

@section('content')
    @php
        $stages = [
            ['Przygotowanie i zakres', 'Przed startem ustalany jest zakres badania, zasady prowadzenia prac (Rules of Engagement) oraz poufność (NDA). Dopiero po tych uzgodnieniach urządzenie trafia do sieci.', 'Uzgodniony zakres i podpisana umowa NDA'],
            ['Badanie w sieci', 'Urządzenie wykonuje zautomatyzowane testy. Obejmują one rozpoznanie hostów, enumerację usług, testy podatności, wykrywanie infrastruktury przemysłowej i diagnostykę. Ruch pozostaje wewnątrz sieci.', 'Komplet wyników, bez udziału personelu klienta'],
            ['Raporty', 'Wynik obejmuje raport menedżerski opisujący ryzyko językiem biznesu, raport ekspercki z numerami CVE, adresami i usługami oraz osobny przewodnik naprawy krok po kroku dla technika.', 'Trzy dokumenty z uszeregowanymi zaleceniami'],
            ['Naprawa i ponowny audyt', 'Naprawa błędów konfiguracyjnych i wdrożenie zabezpieczeń leżą po stronie klienta. Po ich zakończeniu przeprowadzany jest bezpłatny audyt potwierdzający usunięcie podatności oraz to, że zmiany nie otworzyły nowych.', 'Potwierdzenie skuteczności naprawy'],
        ];
    @endphp
    <header class="page-head">
        <div class="wrap">
            <h1>Jak przebiega audyt</h1>
            <p>Badanie prowadzi urządzenie umieszczone wewnątrz sieci klienta. Testy są wykonywane lokalnie i automatycznie, a wynikiem są dokumenty z zaleceniami naprawy.</p>
        </div>
    </header>

    <section class="wrap" aria-label="Etapy">
        <ol class="stages">
            @foreach ($stages as [$title, $text, $effect])
                <li>
                    <span class="stage-number" aria-hidden="true">{{ $loop->iteration }}</span>
                    <div class="stage">
                        <div><h2>{{ $title }}</h2><p>{{ $text }}</p></div>
                        <p class="stage-effect"><span>Efekt etapu</span>{{ $effect }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="soft" aria-labelledby="h-pytania">
        <div class="wrap section split">
            <h2 id="h-pytania">Pytania przed rozpoczęciem</h2>
            <div>@include('site.questions')</div>
        </div>
    </section>

    <section class="wrap section closing">
        <h2>Do wyceny wystarczy krótki opis środowiska</h2>
        <a class="button" href="/contact">Zamów wycenę</a>
    </section>
@endsection
