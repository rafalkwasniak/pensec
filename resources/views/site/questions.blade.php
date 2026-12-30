{{-- Pytania przed rozpoczęciem: strona główna i przebieg audytu. --}}
@php
    $questions = [
        ['Czy badanie zakłóci pracę sieci?', 'Priorytetem jest ciągłość pracy. Badanie przebiega w uzgodnionym zakresie i profilu intensywności, testy bardziej inwazyjne wymagają osobnej zgody, a segmenty z automatyką są traktowane szczególnie ostrożnie.'],
        ['Ile trwa badanie?', 'Czas zależy od liczby aktywnych hostów, segmentów i usług. Badanie biegnie lokalnie, bez udziału personelu klienta, a przybliżony harmonogram jest ustalany razem z zakresem.'],
        ['Kto zobaczy wyniki?', 'Wyniki trafiają wyłącznie do osób wskazanych przez klienta. Przed rozpoczęciem prac zawierana jest umowa o zachowaniu poufności (NDA).'],
        ['Od czego zależy cena?', 'Największy wpływ ma skala sieci oraz obecność baz danych, usług katalogowych i automatyki przemysłowej. Do wyceny zwykle wystarcza krótki opis środowiska.'],
    ];
@endphp
@foreach ($questions as [$question, $reply])
    <details class="faq" @if ($loop->first) open @endif>
        <summary>{{ $question }}<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 3v14M3 10h14"/></svg></summary>
        <p>{{ $reply }}</p>
    </details>
@endforeach
