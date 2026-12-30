@extends('site.layout')

@section('title', 'Audyt bezpieczeństwa sieci wewnętrznej | Pensec')
@section('description', 'Pensec bada bezpieczeństwo sieci od środka. Sondy Raspberry Pi umieszczone w sieci przeprowadzają pełne badanie lokalnie i przekazują jeden kompletny raport.')

@section('head')
    @php
        $ld = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => 'Pensec',
            'url' => url('/'),
            'logo' => url('/images/pensec-logo.webp'),
            'description' => 'Pensec przeprowadza audyt bezpieczeństwa sieci wewnętrznej za pomocą sond umieszczanych w sieci klienta. Pełne badanie biegnie lokalnie, a jego wynikiem jest kompletny raport.',
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@php
    // Od lewej do prawej, jak budynki na rysunku. `building` to numer budynku w resources/js/plant.js.
    $places = [
        ['id' => 'magazyn', 'building' => 3, 'name' => 'Magazyn i Wi-Fi',
            'text' => 'Punkty dostępowe i terminale działają na dużej powierzchni, a ich zasięg często wychodzi poza budynek.',
            'checks' => ['Zabezpieczenia WPA2 i WPA3', 'Ukryte punkty dostępowe', 'Omijanie kontroli portów (MAB)'],
            'finding' => 'Uwierzytelnianie Wi-Fi można przechwycić z zewnątrz',
            'effect' => 'Słabe hasło do sieci da się wtedy łamać poza zakładem.'],
        ['id' => 'serwerownia', 'building' => 1, 'name' => 'Serwerownia',
            'text' => 'Udziały plików, bazy danych i kontroler domeny przechowują to, co ma dla firmy największą wartość.',
            'checks' => ['Udziały SMB bez hasła', 'Bazy danych i hasła domyślne', 'Anonimowy odczyt LDAP'],
            'finding' => 'Udział „dokumenty” jest dostępny bez hasła',
            'effect' => 'Kopię dokumentów może wykonać każdy, kto podłączy się do sieci.'],
        ['id' => 'hala', 'building' => 2, 'name' => 'Hala produkcyjna',
            'text' => 'Sterowniki i panele operatorskie rzadko mają własne zabezpieczenia, dlatego nie powinny być widoczne z biura.',
            'checks' => ['Sterowniki Siemens S7', 'Modbus, PROFINET, BACnet', 'Izolacja sieci VLAN'],
            'finding' => 'Sterownik jest widoczny z sieci biurowej',
            'effect' => 'Awaria w biurze może przenieść się na linię produkcyjną.'],
        ['id' => 'biuro', 'building' => 0, 'name' => 'Biuro',
            'text' => 'Komputery, drukarki i telefony zwykle dzielą jeden segment sieci. Wystarczy jedno przejęte stanowisko, aby podsłuchiwać pozostałe.',
            'checks' => ['Zatruwanie LLMNR i WPAD', 'Drukarki z domyślnym SNMP', 'Obce serwery DHCP'],
            'finding' => 'Komputery odpowiadają na podrobione zapytania LLMNR',
            'effect' => 'Obce urządzenie może przechwycić skróty haseł pracowników.'],
    ];
    $chosen = 'hala';

    $steps = [
        ['Zakres i umowa', 'Ustalany jest zakres badania, zasady prowadzenia prac (Rules of Engagement) oraz poufność (NDA).'],
        ['Badanie w sieci', 'Urządzenie umieszczone w sieci wykonuje testy lokalnie i automatycznie. Ruch pozostaje wewnątrz sieci.'],
        ['Trzy dokumenty', 'Wynikiem jest raport menedżerski, raport ekspercki oraz przewodnik naprawy dla technika.'],
        ['Naprawa i ponowny audyt', 'Po wdrożeniu poprawek przeprowadzany jest bezpłatny audyt potwierdzający ich skuteczność.'],
    ];

    $areas = [
        ['Mapowanie topologii', 'aktywne hosty i wersje usług'],
        ['Skanowanie podatności', 'znane luki CVE, aplikacje, TLS'],
        ['Automatyka przemysłowa', 'Modbus, PROFINET, BACnet'],
        ['Bazy danych', 'MySQL, MSSQL, Oracle, Redis'],
        ['Higiena poświadczeń', 'domyślne hasła SSH, FTP i baz danych'],
        ['Usługi katalogowe', 'SMB, LDAP, polityka haseł'],
        ['Przechwytywanie ruchu', 'LLMNR, WPAD, Rogue DHCP'],
        ['Diagnostyka sieci', 'VLAN, BPDU Guard, ruch wychodzący'],
        ['Bezpieczeństwo Wi-Fi', 'WPA2, WPA3, EAPOL'],
    ];

    $questions = [
        ['Czy badanie zakłóci pracę sieci?', 'Priorytetem jest ciągłość pracy. Badanie przebiega w uzgodnionym zakresie i profilu intensywności, testy bardziej inwazyjne wymagają osobnej zgody, a segmenty z automatyką są traktowane szczególnie ostrożnie.'],
        ['Ile trwa badanie?', 'Czas zależy od liczby aktywnych hostów, segmentów i usług. Badanie biegnie lokalnie, bez udziału personelu klienta, a przybliżony harmonogram jest ustalany razem z zakresem.'],
        ['Kto zobaczy wyniki?', 'Wyniki trafiają wyłącznie do osób wskazanych przez klienta. Przed rozpoczęciem prac zawierana jest umowa o zachowaniu poufności (NDA).'],
        ['Od czego zależy cena?', 'Największy wpływ ma skala sieci oraz obecność baz danych, usług katalogowych i automatyki przemysłowej. Do wyceny zwykle wystarcza krótki opis środowiska.'],
    ];
@endphp

@section('content')
    <section class="hero" aria-labelledby="h-start">
        <div class="wrap hero-text">
            <h1 id="h-start">Automatyczny audyt bezpieczeństwa</h1>
            <p>System diagnostyczny przeprowadza testy penetracyjne wewnątrz sieci firmowych i przemysłowych. Wykrywa błędne konfiguracje i podatności, zanim zostaną wykorzystane.</p>
            <div class="actions">
                <a class="button" href="#wycena">Zamów wycenę</a>
                <a class="button glass" href="/tests">Zakres badania</a>
            </div>
        </div>
        <canvas class="plant" id="plant" role="img" aria-label="Zakład przemysłowy. Wybrany budynek jest podświetlony i pokazuje urządzenia sieciowe wewnątrz."></canvas>
    </section>

    <section class="places" aria-label="Miejsca w zakładzie">
        <div class="places-inner">
            <div class="places-glass glass">
                <div class="place-tabs" role="tablist" aria-label="Wybór miejsca">
                    @foreach ($places as $place)
                        <button class="place-tab" id="tab-{{ $place['id'] }}" type="button" role="tab" data-building="{{ $place['building'] }}" aria-controls="miejsce-{{ $place['id'] }}" aria-selected="{{ $place['id'] === $chosen ? 'true' : 'false' }}" tabindex="{{ $place['id'] === $chosen ? 0 : -1 }}">{{ $place['name'] }}</button>
                    @endforeach
                </div>
                <div class="place-panels">
                    @foreach ($places as $place)
                        <div @class(['place-panel', 'is-active' => $place['id'] === $chosen]) id="miejsce-{{ $place['id'] }}" role="tabpanel" aria-labelledby="tab-{{ $place['id'] }}">
                            <p>{{ $place['text'] }}</p>
                            <ul>
                                @foreach ($place['checks'] as $check)
                                    <li><svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9.5l4 4 8-9"/></svg>{{ $check }}</li>
                                @endforeach
                            </ul>
                            <div>
                                <p class="finding-label">Przykładowe ustalenie</p>
                                <p class="finding-title">{{ $place['finding'] }}</p>
                                <p class="finding-effect">{{ $place['effect'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="soft" aria-labelledby="h-dokumenty">
        <div class="wrap section">
            <h2 id="h-dokumenty" style="max-width: 18em">Jedno badanie, trzy dokumenty dla trzech czytelników</h2>
            <p class="lead" style="max-width: 40em">Każdy dokument opisuje to samo ustalenie językiem odbiorcy. Poniżej dane przykładowe.</p>
            <div class="documents">
                <article class="document">
                    <h3>Raport Menedżerski</h3>
                    <p>Dla zarządu. Ryzyko biznesowe, priorytety i przygotowanie do wymogów NIS2.</p>
                    <p class="excerpt quote">Dokumenty firmy są dostępne bez hasła dla każdego, kto podłączy się do sieci.</p>
                    <a href="/reports/pensec-raport-kliencki.pdf" target="_blank" rel="noopener" aria-label="Zobacz przykładowy Raport Menedżerski (PDF)">Zobacz przykładowy raport</a>
                </article>
                <article class="document">
                    <h3>Raport Ekspercki</h3>
                    <p>Dla działu IT. Numery CVE, adresy IP, nazwy usług i zapis dowodów.</p>
                    <p class="excerpt mono">192.168.10.24, 445/tcp<br>Sesja anonimowa SMB umożliwia odczyt udziału „dokumenty”.</p>
                    <a href="/reports/pensec-raport-ekspercki.pdf" target="_blank" rel="noopener" aria-label="Zobacz przykładowy Raport Ekspercki (PDF)">Zobacz przykładowy raport</a>
                </article>
                <article class="document">
                    <h3>Przewodnik naprawy</h3>
                    <p>Dla technika. Kolejne kroki, polecenia i ustawienia do zmiany.</p>
                    <p class="excerpt mono">map to guest = never<br>server signing = mandatory</p>
                    <p>Zmiana wymaga kopii konfiguracji i okna serwisowego.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="wrap section" aria-labelledby="h-przebieg">
        <div class="head-row">
            <h2 id="h-przebieg">Od ustalenia zakresu do ponownego audytu</h2>
            <a class="more" href="/jak-przebiega-audyt">Szczegóły przebiegu</a>
        </div>
        <ol class="steps">
            @foreach ($steps as [$title, $text])
                <li><h3>{{ $title }}</h3><p>{{ $text }}</p></li>
            @endforeach
        </ol>
    </section>

    <section class="navy" aria-labelledby="h-zakres">
        <div class="wrap section split">
            <div>
                <h2 id="h-zakres">Dziewięć obszarów w jednym badaniu</h2>
                <p class="lead">Od warstwy dostępowej, przez serwery i bazy danych, po automatykę przemysłową i sieć bezprzewodową.</p>
                <a class="button on-colour" href="/tests">Pełna lista testów</a>
            </div>
            <ul class="areas">
                @foreach ($areas as [$title, $text])
                    <li><b>{{ $title }}</b><span>{{ $text }}</span></li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="wrap section split" aria-labelledby="h-pytania">
        <div>
            <h2 id="h-pytania">Pytania przed rozpoczęciem</h2>
            <p class="lead"><a class="more" href="/wiedza">Wszystkie odpowiedzi w bazie wiedzy</a></p>
        </div>
        <div>
            @foreach ($questions as [$question, $reply])
                <details class="faq" @if ($loop->first) open @endif>
                    <summary>{{ $question }}<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 3v14M3 10h14"/></svg></summary>
                    <p>{{ $reply }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <section class="brand" aria-labelledby="h-kurs">
        <div class="wrap section split">
            <h2 id="h-kurs">Kurs audytu infrastruktury wewnętrznej</h2>
            <div>
                <p>Te same obszary sprawdzane ręcznie, z terminala. Od fundamentów sieciowych po bazy danych i raport, z testem końcowym i imiennym certyfikatem.</p>
                <a class="button on-colour" href="/course">Zobacz program kursu</a>
            </div>
        </div>
    </section>

    <section class="wrap section split" id="wycena" aria-labelledby="h-wycena">
        <div>
            <h2 id="h-wycena">Wycena na podstawie krótkiego opisu</h2>
            <p class="lead">Wystarczy przybliżona wielkość sieci, liczba lokalizacji i informacja, czy w zakładzie działa automatyka przemysłowa.</p>
        </div>
        <div>@include('site.lead-form')</div>
    </section>
@endsection
