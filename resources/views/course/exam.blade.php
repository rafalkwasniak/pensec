@extends('site.layout')

@section('title', $title.' | Kurs Pensec')
@section('description', 'Test końcowy kursu audytu infrastruktury wewnętrznej: jeden scenariusz badania, decyzje podejmowane krok po kroku i imienny certyfikat.')

@section('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite('resources/js/course.js')
@endsection

@section('content')
    <header class="page-head lesson-head">
        <div class="wrap">
            <p class="crumb"><a href="/course">Program kursu</a></p>
            <h1>{{ $title }}</h1>
            <p>{{ $intro }}</p>
        </div>
    </header>

    <div class="wrap exam" id="exam" data-url="{{ route('course.exam.submit') }}">
        <noscript><p class="notice">Egzamin wymaga włączonej obsługi JavaScript.</p></noscript>

        <form id="exam-step" hidden>
            <p class="exam-count" id="exam-count"></p>
            <progress id="exam-progress" max="{{ count($steps) }}" value="0" aria-label="Postęp egzaminu"></progress>
            <fieldset class="question">
                <legend tabindex="-1" id="exam-prompt"></legend>
                <pre class="output" id="exam-context" tabindex="0" aria-label="Wynik do odczytania" hidden></pre>
                <div id="exam-options"></div>
            </fieldset>
            <button class="button" type="submit" id="exam-next" disabled>Potwierdź odpowiedź</button>
            <p class="result" role="status" id="exam-status"></p>
        </form>

        <section class="exam-result" id="exam-result" aria-labelledby="exam-score" hidden>
            <h2 id="exam-score" tabindex="-1"></h2>
            <div id="exam-passed" hidden>
                <p>Wymagany próg {{ $passThreshold }}% został osiągnięty. Certyfikat jest wystawiany na podane imię i nazwisko.</p>
                <form class="form" id="exam-certificate">
                    <div class="full">
                        <label for="student-name">Imię i nazwisko</label>
                        <input class="field" id="student-name" maxlength="120" autocomplete="name" required>
                    </div>
                    <div class="full"><button class="button" type="submit">Odbierz certyfikat</button></div>
                    <p class="full result" role="status"></p>
                </form>
            </div>
            <div id="exam-failed" hidden>
                <p>Wymagany próg {{ $passThreshold }}% nie został osiągnięty. Test można rozwiązywać wielokrotnie, a przed kolejnym podejściem warto wrócić do lekcji.</p>
                <div class="actions">
                    <a class="button" href="/course/exam">Ponów test</a>
                    <a class="button quiet" href="/course">Program kursu</a>
                </div>
            </div>
        </section>

        {{-- Kroki bez poprawnych odpowiedzi: ocenia wyłącznie serwer. --}}
        <script type="application/json" id="exam-steps">@json($steps)</script>
    </div>
@endsection
