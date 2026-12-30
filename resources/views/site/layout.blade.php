{{--
    Szablon stron publicznych. Strona podaje: title, description, content oraz
    opcjonalnie head (np. dane strukturalne) i og_type. Adres kanoniczny bierze się z trasy.
--}}
<!DOCTYPE html>
<html lang="pl" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <meta name="description" content="@yield('description')">
    @include('partials.og', [
        'title' => html_entity_decode(View::yieldContent('title'), ENT_QUOTES),
        'description' => html_entity_decode(View::yieldContent('description'), ENT_QUOTES),
        'type' => View::yieldContent('og_type', 'website'),
    ])
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    @yield('head')
    @include('partials.theme-boot')
    @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body>
    <a class="skip" href="#tresc">Przejdź do treści</a>
    @include('site.nav')
    <main id="tresc">
        @yield('content')
    </main>
    @include('site.footer')
    @include('partials.cookie-consent')
</body>
</html>
