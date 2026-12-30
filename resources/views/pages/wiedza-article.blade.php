@extends('site.layout')

@section('title', $article['title'].' | Pensec')
@section('description', $article['description'])
@section('og_type', 'article')

@section('head')
    @php
        $ld = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article['title'],
            'description' => $article['description'],
            'datePublished' => $article['date'] ?? null,
            'inLanguage' => 'pl',
            'author' => ['@type' => 'Organization', 'name' => 'Pensec'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Pensec', 'url' => url('/')],
            'mainEntityOfPage' => url('/wiedza/'.$article['slug']),
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('content')
    <header class="page-head">
        <div class="wrap">
            <p class="crumb"><a href="/wiedza">Baza wiedzy</a></p>
            <h1>{{ $article['title'] }}</h1>
            <p>{{ $article['description'] }}</p>
        </div>
    </header>

    <div class="wrap reading">
        <article class="prose">
            {!! $html !!}
            <p class="after"><a class="button" href="/contact">Zamów wycenę</a></p>
        </article>
        <nav class="reading-list" aria-label="Artykuły">
            <ul>
                @foreach ($articles as $other)
                    <li><a href="/wiedza/{{ $other['slug'] }}" @if ($other['slug'] === $article['slug']) aria-current="page" @endif><b>{{ $other['title'] }}</b><span>{{ $other['description'] }}</span></a></li>
                @endforeach
            </ul>
        </nav>
    </div>
@endsection
