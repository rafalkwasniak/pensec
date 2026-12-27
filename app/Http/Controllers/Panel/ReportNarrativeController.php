<?php

namespace App\Http\Controllers\Panel;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportNarrative;
use App\Models\Report;
use App\Models\ReportNarrative;
use App\Services\AiBudget;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two report buttons, end to end.
 *
 * Writing and rendering are separate on purpose. `store` only queues the work
 * and returns immediately; `show` renders a PDF from what is already on file
 * and never waits on a model. That split is why a click cannot hang the panel,
 * and why a second download costs nothing.
 */
class ReportNarrativeController extends Controller
{
    /** Queues generation, or does nothing if the text is already on file. */
    public function store(Report $report, NarrativeVariant $variant): RedirectResponse
    {
        $narrative = ReportNarrative::where('report_id', $report->id)->where('variant', $variant)->first();

        if ($narrative?->isReady() && ! $narrative->isPartial()) {
            return back()->with('status', 'Ten raport jest już gotowy do pobrania.');
        }

        if ($narrative?->isBeingWritten()) {
            return back()->with('status', 'Ten raport już się generuje.');
        }

        if ($report->isTooLargeToAnalyse()) {
            return back()->with('status', $report->tooLargeNotice());
        }

        // Not stopped here when the budget would refuse: the job sends nothing
        // then, but prepares the document without the model's text.
        // Keeps the finished parts of a guide: only what is missing is paid for.
        $this->queue($report, $variant, $narrative?->plan === null);

        return back()->with('status', 'Raport trafił do kolejki. Damy znać, gdy będzie gotowy.');
    }

    /**
     * Throws away what is on file and queues a fresh pass - but not while one is
     * already being paid for, nor when the budget would refuse the new one.
     */
    public function regenerate(Report $report, NarrativeVariant $variant, AiBudget $budget): RedirectResponse
    {
        if ($report->narratives()->where('variant', $variant)->first()?->isBeingWritten()) {
            return back()->with('status', 'Ten raport już się generuje.');
        }

        if ($report->isTooLargeToAnalyse()) {
            return back()->with('status', $report->tooLargeNotice());
        }

        if (($refusal = $budget->refusal($report->id)) !== null) {
            return back()->with('status', $refusal);
        }

        $this->queue($report, $variant, true);

        return back()->with('status', 'Raport zostanie wygenerowany od nowa.');
    }

    private function queue(Report $report, NarrativeVariant $variant, bool $fromScratch): void
    {
        $narrative = ReportNarrative::updateOrCreate(
            ['report_id' => $report->id, 'variant' => $variant],
            ['status' => NarrativeStatus::Pending, 'failure_reason' => null]
                + ($fromScratch ? ['content' => null, 'facts' => null, 'plan' => null, 'generated_at' => null] : []),
        );
        $narrative->touch();

        if ($fromScratch) {
            $narrative->parts()->delete();
        }

        GenerateReportNarrative::dispatch($report->id, $variant);
    }

    /** What the page polls while a job runs. */
    public function status(Report $report, NarrativeVariant $variant): JsonResponse
    {
        $narrative = $report->narrative($variant);

        return response()->json([
            'status' => $narrative->status->value,
            'label' => $narrative->status->label(),
            'in_progress' => $narrative->status->inProgress(),
            'ready' => $narrative->isReady(),
            'failure_reason' => $narrative->failure_reason,
        ]);
    }

    public function show(Report $report, NarrativeVariant $variant): Response
    {
        $narrative = $report->narrative($variant);

        abort_unless($narrative->isReady() || $narrative->isFactsOnly(), 404);

        $report->loadMissing('device');
        $narrative->setRelation('report', $report);

        // The repair guide is its own document: the actionable findings, each
        // with the steps written for it, rather than the report's sections.
        $pdf = Pdf::loadView($variant->isRemediation() ? 'pdf.remediation' : 'pdf.report', [
            'report' => $report,
            'variant' => $variant,
            'narrative' => $narrative,
            'facts' => $narrative->facts(),
        ])->setPaper('a4')
            // Embeds only the glyphs used: about 160 KB instead of 1.2 MB of
            // DejaVu, at the same rendering time.
            ->setOption('isFontSubsettingEnabled', true);

        return $pdf->download(sprintf(
            'pensec-raport-%s-%s%s.pdf',
            $variant->slug(),
            substr($report->report_uid, 0, 8),
            $narrative->isFactsOnly() ? '-bez-ai' : '',
        ));
    }
}
