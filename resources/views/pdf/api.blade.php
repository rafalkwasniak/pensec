{{-- Dokumentacja API do pobrania z panelu. Treść: resources/docs/api.md, ta sama co na ekranie. --}}
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <title>Dokumentacja API Pensec</title>
    <style>
        @page { margin: 44px 48px 62px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; line-height: 1.55; color: #1f2733; }
        h1, h2, h3 { margin: 0; color: #0b1426; page-break-after: avoid; }
        h1 { font-size: 27px; line-height: 1.2; }
        h2 { margin: 26px 0 9px; padding-bottom: 5px; border-bottom: 1px solid #d5dfe9; font-size: 16px; line-height: 1.3; }
        h3 { margin: 16px 0 6px; font-size: 12px; }
        p { margin: 0 0 8px; }
        ul, ol { margin: 0 0 9px 18px; padding: 0; }
        li { margin-bottom: 3px; }
        a { color: #0a4fd6; text-decoration: none; }
        code { font-family: 'DejaVu Sans Mono', monospace; font-size: 8.8px; color: #0a3fa8; }
        pre { margin: 0 0 10px; padding: 10px 12px; background: #f1f5fa; border-left: 3px solid #0a5cff; white-space: pre-wrap; line-height: 1.45; }
        pre code { font-size: 8px; color: #1f2733; }
        table { width: 100%; margin: 0 0 11px; border-collapse: collapse; }
        th, td { padding: 5px 7px; border-bottom: 1px solid #d5dfe9; text-align: left; vertical-align: top; }
        th { background: #eaf1f9; color: #0b1426; font-size: 9px; }
        tr { page-break-inside: avoid; }
        /* The listing fills most of a page; started lower it leaves two lines behind. */
        #przyklad-w-pythonie { page-break-before: always; margin-top: 0; }
        .cover { page-break-after: always; }
        .cover .logo { width: 190px; margin: 90px 0 70px -8px; }
        .cover .lead { margin: 14px 0 34px; font-size: 12px; color: #42526b; }
        .cover .facts { width: auto; }
        .cover .facts td { padding: 5px 26px 5px 0; }
        .cover .facts td:first-child { color: #42526b; }
        .cover h3 { margin: 40px 0 8px; font-size: 13px; }
        .contents { margin: 0; list-style: none; }
        .contents li { padding: 3px 0; margin: 0; }
        .footer { position: fixed; bottom: -36px; left: 0; right: 0; border-top: 1px solid #d5dfe9; padding-top: 6px; font-size: 8px; color: #5b6b82; }
        .footer .page { float: right; }
        .footer .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="footer"><span class="page">Strona </span>Pensec | Dokumentacja API {{ $documentation->contractVersion }} | {{ $documentation->updatedAt }}</div>

    <div class="cover">
        <img class="logo" src="{{ public_path('images/pensec-logo-print.png') }}" alt="Pensec">
        <h1>Dokumentacja API</h1>
        <p class="lead">Przesyłanie raportów z badań przez sondy i odczyt stanu ich przetwarzania.</p>
        <table class="facts">
            <tr><td>Wersja kontraktu</td><td>{{ $documentation->contractVersion }}</td></tr>
            <tr><td>Stan na</td><td>{{ $documentation->updatedAt }}</td></tr>
            <tr><td>Adres bazowy</td><td>{{ url('/') }}</td></tr>
            <tr><td>Kontrakt OpenAPI</td><td>{{ route('api.contract') }}</td></tr>
        </table>
        <h3>Spis treści</h3>
        <ul class="contents">
            @foreach ($documentation->sections as $section)
                <li><a href="#{{ $section['id'] }}">{{ $loop->iteration }}. {{ $section['title'] }}</a></li>
            @endforeach
        </ul>
    </div>

    {!! $documentation->html !!}
</body>
</html>
