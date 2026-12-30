@extends('site.layout')

@section('title', 'Baza wiedzy o bezpieczeństwie sieci | Pensec')
@section('description', 'Artykuły o audycie i bezpieczeństwie sieci wewnętrznej: koszt audytu, obowiązki NIS2, wewnętrzny test penetracyjny, bezpieczeństwo sieci przemysłowej OT, bezpieczeństwo i poufność badania.')

@section('content')
    <header class="page-head">
        <div class="wrap">
            <h1>Baza wiedzy</h1>
            <p>Koszt, przebieg i wymagania badania bezpieczeństwa sieci wewnętrznej oraz jego związek z dyrektywą NIS2.</p>
        </div>
    </header>

    <section class="wrap section" aria-label="Artykuły">
        @if ($articles === [])
            <p>Wkrótce pojawią się tu pierwsze artykuły.</p>
        @else
            <ul class="article-cards">
                @foreach ($articles as $article)
                    <li>
                        <h2><a href="/wiedza/{{ $article['slug'] }}">{{ $article['title'] }}</a></h2>
                        <p>{{ $article['description'] }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
