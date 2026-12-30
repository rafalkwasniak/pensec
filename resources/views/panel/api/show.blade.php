@extends('panel.layout')

@section('title', 'Dokumentacja API')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold chrome-text">Dokumentacja API</h1>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
                Przesyłanie raportów przez sondy i odczyt ich stanu. Wersja kontraktu {{ $documentation->contractVersion }},
                stan na {{ $documentation->updatedAt }}.
            </p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('panel.api.pdf') }}"
               class="rounded-lg bg-brand px-4 py-2.5 text-sm font-semibold text-ink transition hover:bg-brand/90">
                Pobierz PDF
            </a>
            <a href="{{ route('api.contract') }}" download="pensec-openapi.yaml"
               class="rounded-lg border border-ink-line px-4 py-2.5 text-sm font-medium text-chrome transition hover:border-brand">
                Pobierz kontrakt OpenAPI
            </a>
            <a href="/docs/api.html" target="_blank" rel="noopener"
               class="rounded-lg border border-ink-line px-4 py-2.5 text-sm font-medium text-chrome transition hover:border-brand">
                Interaktywny podgląd
            </a>
        </div>
    </div>

    <div class="documentation-layout mt-8">
        <nav aria-label="Spis treści" class="documentation-contents text-sm">
            <ol>
                @foreach ($documentation->sections as $section)
                    <li><a href="#{{ $section['id'] }}">{{ $loop->iteration }}. {{ $section['title'] }}</a></li>
                @endforeach
            </ol>
        </nav>
        <article class="documentation">
            {!! $documentation->html !!}
        </article>
    </div>
@endsection
