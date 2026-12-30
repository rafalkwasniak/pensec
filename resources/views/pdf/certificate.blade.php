{{--
    Certyfikat renderowany przez dompdf: ma wyglądać tak samo jak strona
    course/certificate.blade.php. Zmiana jednego szablonu wymaga zmiany drugiego.

    Tło (ramka z gradientem, kropki, logo) jest obrazem zrobionym z tamtej strony,
    bo dompdf nie rysuje gradientów. Rozmiary to jej wartości cqw przeliczone na
    punkty: A4 poziomo ma 841.89 pt szerokości, więc 1cqw = 8.419 pt. Wysokości
    linii są mniejsze niż tam, bo dompdf mnoży je przez wysokość kroju.
--}}
@php
    $fonts = resource_path('fonts');
    // Inter zawiera alfabety łacińskie; nazwisko w innym piśmie dostaje DejaVu Sans.
    $latin = ! preg_match('/[^\x{0020}-\x{024F}\x{1E00}-\x{1EFF}\x{2010}-\x{2019}]/u', $certificate->holder_name);
@endphp
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <style>
        @font-face { font-family: 'Inter'; font-weight: 300; src: url('{{ $fonts }}/Inter-Light.ttf') format('truetype'); }
        @font-face { font-family: 'Inter'; font-weight: 500; src: url('{{ $fonts }}/Inter-Medium.ttf') format('truetype'); }
        @font-face { font-family: 'Inter'; font-weight: 700; src: url('{{ $fonts }}/Inter-Bold.ttf') format('truetype'); }
        @font-face { font-family: 'JetBrains Mono'; font-weight: 400; src: url('{{ $fonts }}/JetBrainsMono-Regular.ttf') format('truetype'); }

        @page { margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; font-weight: 300; }
        .background { position: absolute; top: 0; left: 0; width: 841.89pt; height: 595.28pt; }
        .body { position: absolute; top: 110.3pt; left: 59.8pt; width: 722.3pt; border-collapse: collapse; }
        .body td { height: 393.2pt; padding: 0; vertical-align: middle; text-align: center; }
        .title { font-size: 12.63pt; line-height: 0.91; font-weight: 500; color: #6b7280; letter-spacing: 3.79pt; text-transform: uppercase; }
        .rule { width: 46.3pt; height: 3.37pt; margin: 25.26pt auto; background: #2aaeff; }
        .name { font-size: 38.73pt; line-height: 0.827; font-weight: 700; color: #111827; letter-spacing: -0.39pt; text-transform: uppercase; word-wrap: break-word; position: relative; top: -0.8pt; }
        .name-other { font-family: 'DejaVu Sans', sans-serif; }
        .desc { font-size: 14.73pt; line-height: 1.353; letter-spacing: 0.11pt; color: #374151; margin: 0 24.4pt; position: relative; top: -2.7pt; }
        .foot { position: absolute; top: 503.5pt; left: 59.8pt; width: 722.3pt; border-collapse: collapse; border-top: 0.6pt solid #e5e7eb; }
        .foot td { width: 33.33%; padding: 21.05pt 0 0; font-family: 'JetBrains Mono', monospace; font-weight: 400; font-size: 10.94pt; line-height: 0.91; letter-spacing: 1.8pt; color: #9ca3af; }
        .foot .mid { text-align: center; color: #111827; letter-spacing: 2.35pt; padding-left: 32.8pt; }
    </style>
</head>
<body>
    <img class="background" src="{{ resource_path('images/certificate-background.png') }}" alt="">

    <table class="body">
        <tr>
            <td>
                <div class="title">Certyfikat ukończenia kursu</div>
                <div class="rule"></div>
                <div @class(['name', 'name-other' => ! $latin])>{{ $certificate->holder_name }}</div>
                <div class="rule"></div>
                <div class="desc">
                    Ukończył z wynikiem pozytywnym szkolenie z oceny ekspozycji infrastruktury
                    wewnętrznej, obejmujące rozpoznanie, enumerację usług oraz analizę baz danych
                    i raportowanie.
                </div>
            </td>
        </tr>
    </table>

    <table class="foot">
        <tr>
            <td style="text-align: left;">{{ $certificate->formattedId() }}</td>
            <td class="mid">pensec.top</td>
            <td style="text-align: right;">{{ $certificate->created_at->format('d.m.Y') }}</td>
        </tr>
    </table>
</body>
</html>
