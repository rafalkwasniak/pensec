@extends('site.layout')

@section('title', 'Polityka prywatności | Pensec')
@section('description', 'Zasady przetwarzania danych osobowych osób odwiedzających stronę pensec.top, korzystających z formularza kontaktowego i z portalu klienta.')

@section('content')
    <header class="page-head">
        <div class="wrap">
            <h1>Polityka prywatności</h1>
            <p>Dotyczy osób odwiedzających stronę pensec.top, korzystających z formularza kontaktowego oraz z portalu klienta.</p>
        </div>
    </header>

    <div class="wrap reading">
        <div class="prose">
        <section>
            <h2>Administrator danych</h2>
            <p>
                Administratorem danych osobowych jest Norbert Kwaśniak.
                W sprawach dotyczących danych osobowych można kontaktować się pod adresem
                <a href="mailto:norbert@kwasniak.org">norbert@kwasniak.org</a>.
            </p>
        </section>

        <section>
            <h2>Zakres i cel przetwarzania danych</h2>
            <ul>
                <li><strong>Formularz kontaktowy.</strong> Imię i nazwisko, adres e-mail, nazwa firmy (opcjonalnie) oraz treść wiadomości, a także informacja o źródle wizyty: oznaczenie kampanii z linku (parametry utm), adres strony odsyłającej i strona, od której wizyta się rozpoczęła. Źródło wizyty jest przechowywane w sesji i zapisywane wyłącznie razem z wysłanym zapytaniem. Dane są przetwarzane w celu udzielenia odpowiedzi na zapytanie i prowadzenia ewentualnej współpracy. Podstawą jest prawnie uzasadniony interes w obsłudze korespondencji handlowej oraz podjęcie działań na żądanie osoby przed zawarciem umowy. Dane są przechowywane do czasu zakończenia korespondencji lub współpracy, a następnie przez okres wymagany przepisami.</li>
                @if (config('pensec.analytics.ga_id'))
                    <li><strong>Pliki cookie.</strong> Niezbędne do działania strony i utrzymania sesji oraz, wyłącznie po wyrażeniu zgody w banerze, pliki cookie Google Analytics 4 służące do statystyk odwiedzin (liczba wizyt, odwiedzane strony, źródła ruchu, wysłanie formularza). Podstawą jest zgoda, którą można w każdej chwili wycofać przyciskiem „Ustawienia cookie” w stopce strony. Dostawcą usługi jest Google Ireland Limited; dane mogą być przekazywane do Stanów Zjednoczonych na podstawie EU-US Data Privacy Framework. Bez zgody skrypt analityczny nie jest ładowany.</li>
                @else
                    <li><strong>Pliki cookie.</strong> Wyłącznie niezbędne do działania strony i utrzymania sesji. Strona nie stosuje śledzenia, profilowania ani analityki marketingowej.</li>
                @endif
                <li><strong>Logi serwera.</strong> Standardowe dane techniczne (adres IP, czas żądania), przetwarzane w celu zapewnienia bezpieczeństwa i prawidłowego działania usługi.</li>
                <li><strong>Konto w portalu klienta.</strong> W przypadku klientów z dostępem do portalu przetwarzane są nazwa, adres e-mail oraz hasło, przechowywane wyłącznie w postaci skrótu kryptograficznego, w celu umożliwienia logowania i wglądu w raporty z przypisanych urządzeń. Podstawą jest wykonanie umowy.</li>
            </ul>
        </section>

        <section>
            <h2>Odbiorcy danych</h2>
            <p>Dane nie są sprzedawane ani udostępniane w celach marketingowych. Mogą zostać powierzone podmiotom świadczącym usługi hostingu i poczty elektronicznej, wyłącznie w zakresie niezbędnym do działania strony{{ config('pensec.analytics.ga_id') ? ', a po wyrażeniu zgody na statystyki także dostawcy Google Analytics' : '' }}.</p>
        </section>

        <section>
            <h2>Prawa osób, których dane dotyczą</h2>
            <p>Osobie, której dane dotyczą, przysługuje prawo dostępu do danych, ich sprostowania, usunięcia lub ograniczenia przetwarzania, prawo sprzeciwu oraz prawo do przenoszenia danych, a także prawo wniesienia skargi do Prezesa Urzędu Ochrony Danych Osobowych. Żądania dotyczące realizacji tych praw przyjmowane są pod adresem podanym wyżej.</p>
        </section>

        <section>
            <h2>Dane zebrane podczas audytu</h2>
            <p>Dane pozyskiwane w trakcie badania bezpieczeństwa sieci klienta są przetwarzane na zasadach ustalonych w odrębnej umowie oraz klauzuli poufności (NDA) zawieranej przed rozpoczęciem prac i nie są przedmiotem niniejszej polityki.</p>
        </section>

            <p class="small">Ostatnia aktualizacja: 25.10.2026.</p>
            <p><a href="/contact">Formularz kontaktowy</a></p>
        </div>
    </div>
@endsection
