<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certyfikat | Pensec</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    @vite('resources/css/certificate.css')
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }

        body {
            min-height: 100vh;
            min-height: 100dvh;
            background: #0b0f19;
            font-family: 'Inter', sans-serif;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 12px;
        }

        /* Action bar, never printed. It stands above the sheet, so it can never cover it. */
        .actions { display: flex; justify-content: flex-end; gap: 8px; }
        .actions a {
            font-size: 14px; text-decoration: none; border-radius: 8px; padding: 8px 16px;
            border: 1px solid rgba(255, 255, 255, 0.12); background: #141a28; color: #e7ecf5;
        }
        .actions a.secondary { color: #8a97ab; }

        /* Fits both axes of the viewport beside the action bar; the height follows from the A4 ratio. */
        .actions, .cert-fit {
            width: min(94vw, calc((100vh - 88px) * 1123 / 794));
            width: min(94vw, calc((100dvh - 88px) * 1123 / 794));
        }
        .cert-fit .cert-frame { box-shadow: 0 0 80px rgba(0, 0, 0, 0.8); }

        @media print {
            @page { size: A4 landscape; margin: 0; }
            body { display: block; background: #fff; padding: 0; }
            .actions { display: none; }
            .cert-fit { width: 100%; height: 100vh; }
            .cert-fit .cert-frame { box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('course.certificate.pdf', $certificate) }}">Pobierz PDF</a>
        <a class="secondary" href="/course">Wróć do kursu</a>
    </div>

    @include('course.certificate-sheet', ['nameTag' => 'h1'])
</body>
</html>
