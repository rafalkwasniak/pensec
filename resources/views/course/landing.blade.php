@extends('site.layout')

@section('title', 'Kurs: audyt ekspozycji infrastruktury wewnętrznej | Pensec')
@section('description', 'Kurs oceny ekspozycji infrastruktury wewnętrznej: mechanika protokołów, identyfikacja luk konfiguracyjnych i mechanizmy obronne, w ujęciu audytora.')

@php
    // 1 lekcja, 2 lekcje, 5 lekcji, 12 lekcji, 22 lekcje.
    $plural = fn (int $count, string $one, string $few, string $many): string => $count.' '.match (true) {
        $count === 1 => $one,
        in_array($count % 10, [2, 3, 4], true) && ! in_array($count % 100, [12, 13, 14], true) => $few,
        default => $many,
    };
    $lessonCount = collect($chapters)->sum(fn (array $chapter): int => count($chapter['lessons']));
@endphp

@section('head')
    @php
        $ld = [
            '@context' => 'https://schema.org',
            '@type' => 'Course',
            'name' => 'Kurs manualnego audytu ekspozycji infrastruktury wewnętrznej',
            'description' => 'Kurs prowadzi przez ręczną ocenę ekspozycji infrastruktury wewnętrznej, od fundamentów sieciowych, przez rozpoznanie i enumerację usług, aż po bazy danych i raport.',
            'inLanguage' => 'pl',
            'provider' => ['@type' => 'Organization', 'name' => 'Pensec', 'url' => url('/')],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @vite(['resources/css/certificate.css', 'resources/js/course.js'])
@endsection

@section('content')
    <header class="page-head">
        <div class="wrap">
            <h1>Kurs audytu infrastruktury wewnętrznej</h1>
            <p>Ręczna ocena ekspozycji sieci, od fundamentów, przez rozpoznanie i enumerację usług, aż po bazy danych i raport. Praca w terminalu i ostrożna interpretacja wyników.</p>
            <div class="course-start">
                <a class="button" href="/course/start">Rozpocznij kurs</a>
                <span>{{ $plural(count($chapters), 'rozdział', 'rozdziały', 'rozdziałów') }}, {{ $plural($lessonCount, 'lekcja', 'lekcje', 'lekcji') }}, test końcowy</span>
            </div>
        </div>
    </header>

    <section class="wrap programme" aria-labelledby="h-program">
        <h2 id="h-program">Program kursu</h2>
        @foreach ($chapters as $chapter)
            <details class="faq" @if ($loop->first) open @endif>
                <summary><span>{{ $chapter['title'] }}</span><small>{{ $plural(count($chapter['lessons']), 'lekcja', 'lekcje', 'lekcji') }}</small>@include('site.plus')</summary>
                <ul>
                    @foreach ($chapter['lessons'] as $lessonSlug => $lessonTitle)
                        <li><a href="/course/{{ $lessonSlug }}" data-lesson="{{ $lessonSlug }}">{{ $lessonTitle }}</a></li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </section>

    <section class="section brand" aria-labelledby="h-certyfikat">
        <div class="wrap split">
            <div>
                <h2 id="h-certyfikat">Certyfikat, którego autentyczność można sprawdzić</h2>
                <p class="lead-in">Test końcowy polega na podejmowaniu decyzji w scenariuszu badania. Certyfikat jest imienny i ma własny adres, pod którym można go zweryfikować.</p>
                <a class="button on-colour" href="/course/exam">Przejdź do testu</a>
            </div>
            <div class="certificate-example" role="img" aria-label="Przykładowy certyfikat ukończenia kursu, wystawiony na Imię Nazwisko">
                @include('course.certificate-sheet', ['nameTag' => 'p', 'certificate' => $example])
            </div>
        </div>
    </section>
@endsection
