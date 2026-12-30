<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Support\ApiDocumentation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ApiDocumentationController extends Controller
{
    public function show(): View
    {
        return view('panel.api.show', ['documentation' => ApiDocumentation::load()]);
    }

    public function pdf(): Response
    {
        return Pdf::loadView('pdf.api', ['documentation' => ApiDocumentation::load()])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->download('pensec-dokumentacja-api.pdf');
    }
}
