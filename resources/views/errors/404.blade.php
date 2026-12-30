@extends('site.layout')

@section('title', 'Nie ma takiej strony | Pensec')
@section('description', 'Pod tym adresem nie ma strony.')

@section('content')
    <header class="page-head not-found">
        <div class="wrap">
            <h1>Nie ma takiej strony</h1>
            <p>Adres mógł się zmienić albo zawiera literówkę.</p>
            <div class="actions">
                <a class="button" href="/">Strona główna</a>
                <a class="button glass" href="/tests">Zakres badania</a>
                <a class="button glass" href="/course">Kurs</a>
                <a class="button glass" href="/contact">Kontakt</a>
            </div>
        </div>
    </header>
@endsection
