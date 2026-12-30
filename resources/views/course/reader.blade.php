@extends('site.layout')

@section('title', $topicTitle.' | Kurs Pensec')
@section('description', 'Kurs audytu infrastruktury wewnętrznej, '.$chapterTitle.': '.$topicTitle.'.')

@section('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite('resources/js/course.js')
@endsection

@section('content')
    <header class="page-head lesson-head">
        <div class="wrap">
            <p class="crumb"><a href="/course">Program kursu</a>, {{ $chapterTitle }}</p>
            <h1>{{ $topicTitle }}</h1>
            @if ($readingTime)
                <p class="reading-time">Czas czytania: około {{ $readingTime * 2 }} min</p>
            @endif
        </div>
    </header>

    <div class="wrap lesson" data-lesson-open="{{ $slug }}">
        <aside class="lesson-list" aria-label="Lekcje w rozdziale">
            <details class="faq" open data-lesson-list>
                <summary>Lekcje w rozdziale @include('site.plus')</summary>
                <ol>
                    @foreach ($lessons as $lessonSlug => $lessonTitle)
                        <li><a href="/course/{{ $lessonSlug }}" data-lesson="{{ $lessonSlug }}" @if ($lessonSlug === $slug) aria-current="page" @endif>{{ $lessonTitle }}</a></li>
                    @endforeach
                </ol>
            </details>
        </aside>

        <div class="lesson-body">
            @if ($checkpoint)
                {{-- Odpowiedzi ocenia serwer; poprawnych nie ma w stronie. --}}
                <form class="questions" id="checkpoint" data-url="{{ route('course.checkpoint', $checkpointChapter) }}">
                    <p class="questions-lead">Kilka pytań podsumowujących rozdział.</p>
                    @foreach ($checkpoint as $index => $question)
                        <fieldset class="question">
                            <legend>{{ $loop->iteration }}. {{ $question['prompt'] }}</legend>
                            @foreach ($question['options'] as $value => $option)
                                <label class="option"><input type="radio" name="q{{ $index }}" value="{{ $value }}" required><span>{{ $option }}</span></label>
                            @endforeach
                            <p class="verdict" hidden></p>
                        </fieldset>
                    @endforeach
                    <button class="button" type="submit">Sprawdź odpowiedzi</button>
                    <p class="result" role="status"></p>
                </form>
            @else
                <article class="prose" data-lesson-text>
                    {!! $html !!}
                </article>
            @endif

            <nav class="lesson-nav" aria-label="Kolejne tematy">
                @if ($prev)
                    <a class="button quiet" href="/course/{{ $prev }}">Poprzedni temat</a>
                @else
                    <a class="button quiet" href="/course">Program kursu</a>
                @endif
                @if ($next)
                    <a class="button" href="/course/{{ $next }}">{{ $nextText }}</a>
                @else
                    <a class="button" href="/course/exam">Rozpocznij egzamin</a>
                @endif
            </nav>
        </div>
    </div>
@endsection
