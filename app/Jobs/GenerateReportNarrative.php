<?php

namespace App\Jobs;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Models\Report;
use App\Models\ReportNarrative;
use App\Models\ReportNarrativePart;
use App\Services\AiBudget;
use App\Services\DeepSeek;
use App\Services\NarrativePrompt;
use App\Services\RemediationPrompt;
use App\Services\RepairPlan;
use App\Services\ReportFacts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes one variant of one report.
 *
 * Runs on the queue because a call to DeepSeek takes far longer than a browser
 * will wait. The row it fills already exists as `pending` before this is
 * dispatched, so the panel has something to poll from the first moment.
 *
 * Only a `pending` narrative is written, and exactly one job can take it: a
 * second copy of the same job, or one for a row that is ready, failed or being
 * worked on, ends without a request. Trying again is always a person's click,
 * which sets the row back to pending.
 *
 * The two reports are one request. The repair guide is as many as its problems
 * need, one per job: each run answers one part, keeps it, and queues the next.
 */
class GenerateReportNarrative implements ShouldQueue
{
    use Queueable;

    /** One attempt: a retry would bill a second full report for the same click. */
    public int $tries = 1;

    /** Comfortably above the HTTP timeout, so the client fails before the job does. */
    public int $timeout = 300;

    public function __construct(
        public readonly int $reportId,
        public readonly NarrativeVariant $variant,
        public readonly bool $continues = false,
    ) {}

    public function handle(DeepSeek $deepSeek, AiBudget $budget): void
    {
        $report = Report::with('device')->find($this->reportId);

        if ($report === null) {
            Log::warning('Narrative job for a report that is gone', ['report_id' => $this->reportId]);

            return;
        }

        $narrative = ReportNarrative::firstOrCreate(
            ['report_id' => $report->id, 'variant' => $this->variant],
            ['status' => NarrativeStatus::Pending],
        );

        // One statement, so two workers cannot both take the row and pay twice.
        $taken = ReportNarrative::whereKey($narrative->id)
            ->where('status', NarrativeStatus::Pending->value)
            ->update(['status' => NarrativeStatus::Processing, 'failure_reason' => null]);

        if ($taken === 0) {
            return;
        }

        $narrative->refresh();

        // The panel does not offer it; this stops one queued any other way.
        if ($report->isTooLargeToAnalyse()) {
            $this->fail($narrative, $report->tooLargeNotice());

            return;
        }

        if ($this->variant->isRemediation()) {
            $this->writeGuide($report, $narrative, $deepSeek, $budget);
        } else {
            $this->writeReport($report, $narrative, $deepSeek, $budget);
        }
    }

    private function writeReport(Report $report, ReportNarrative $narrative, DeepSeek $deepSeek, AiBudget $budget): void
    {
        $facts = ReportFacts::forReport($report);

        // Kept before the model is asked: whatever happens next, the document
        // can be made without it.
        $narrative->fill(['facts' => $facts])->save();

        $result = $deepSeek->write(
            NarrativePrompt::system($this->variant),
            NarrativePrompt::user($facts, $report),
            $report->id,
            $this->variant->value,
        );

        if (! $result['ok']) {
            $this->fail($narrative, $result['error'] ?? 'Nieznany błąd.');

            return;
        }

        // A well-formed answer carries the labelled blocks the template renders.
        // Anything else would leave a document with facts but no commentary, so
        // it counts as a failure rather than a half-finished success.
        if (NarrativePrompt::split($result['content']) === []) {
            $budget->reject($result['call_id'], 'no_sections');
            $this->fail($narrative, 'Model nie zwrócił żadnej rozpoznawalnej sekcji.');

            return;
        }

        $narrative->fill([
            'status' => NarrativeStatus::Ready,
            'content' => $result['content'],
            'model' => $result['model'] ?? null,
            'input_tokens' => $result['input_tokens'] ?? null,
            'output_tokens' => $result['output_tokens'] ?? null,
            'failure_reason' => null,
            'generated_at' => now(),
        ])->save();
    }

    /** One request of the guide; the last one puts the document together. */
    private function writeGuide(Report $report, ReportNarrative $narrative, DeepSeek $deepSeek, AiBudget $budget): void
    {
        // Facts and plan are fixed once: every part, a later resumption
        // included, has to number the same problems the same way.
        if ($narrative->plan === null) {
            $facts = ReportFacts::forReport($report);
            $narrative->fill(['facts' => $facts, 'plan' => RepairPlan::of($facts)])->save();
        }

        $facts = $narrative->facts;
        $plan = $narrative->plan;

        // Unset, not false, on a job queued before this property existed.
        if (! ($this->continues ?? false)) {
            $narrative->parts()->whereNull('content')->delete();
            $sequence = (int) $narrative->parts()->max('sequence');

            foreach (RepairPlan::requests($facts, $plan, RepairPlan::missing($plan, $this->steps($narrative))) as $numbers) {
                $narrative->parts()->create(['sequence' => ++$sequence, 'numbers' => $numbers, 'status' => NarrativeStatus::Pending]);
            }
        }

        $part = $narrative->parts()->where('status', NarrativeStatus::Pending->value)->first();
        $error = null;
        $goOn = false;

        if ($part !== null) {
            [$error, $goOn] = $this->writePart($part, $report, $facts, $plan, $deepSeek, $budget);
        }

        if ($goOn && $narrative->parts()->where('status', NarrativeStatus::Pending->value)->exists()) {
            // Every run uses up one waiting part, so this chain has an end.
            $narrative->fill(['status' => NarrativeStatus::Pending, 'failure_reason' => $error ?? $narrative->failure_reason])->save();
            $narrative->touch();
            self::dispatch($this->reportId, $this->variant, true);

            return;
        }

        $this->finishGuide($narrative, $plan, $error ?? $narrative->failure_reason);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array{kinds: list<list<int>>, asked: int}  $plan
     * @return array{?string, bool} what went wrong, and whether asking further makes sense
     */
    private function writePart(ReportNarrativePart $part, Report $report, array $facts, array $plan, DeepSeek $deepSeek, AiBudget $budget): array
    {
        $part->fill(['status' => NarrativeStatus::Processing])->save();

        $result = $deepSeek->write(
            RemediationPrompt::system(),
            RemediationPrompt::user($facts, $report, $plan, $part->numbers),
            $report->id,
            $this->variant->value,
        );

        if (! $result['ok']) {
            $part->fill(['status' => NarrativeStatus::Failed])->save();

            return [$result['error'] ?? 'Nieznany błąd.', ! ($result['refused'] ?? false)];
        }

        // Steps for a problem this part did not ask about have nowhere to go.
        $steps = array_intersect_key(RemediationPrompt::split($result['content']), array_flip($part->numbers));

        if ($steps === []) {
            $budget->reject($result['call_id'], 'no_sections');
            $part->fill(['status' => NarrativeStatus::Failed])->save();

            return ['Model nie zwrócił żadnej rozpoznawalnej sekcji.', true];
        }

        $part->fill([
            'status' => NarrativeStatus::Ready,
            'content' => RemediationPrompt::join($steps),
            'model' => $result['model'] ?? null,
            'input_tokens' => $result['input_tokens'] ?? null,
            'output_tokens' => $result['output_tokens'] ?? null,
        ])->save();

        return [null, true];
    }

    /** @param array{kinds: list<list<int>>, asked: int} $plan */
    private function finishGuide(ReportNarrative $narrative, array $plan, ?string $error): void
    {
        $steps = $this->steps($narrative);
        $missing = count(RepairPlan::missing($plan, $steps));

        if ($steps === [] && $missing > 0) {
            $this->fail($narrative, $error ?? 'Model nie zwrócił żadnej rozpoznawalnej sekcji.');

            return;
        }

        $written = $narrative->parts()->whereNotNull('content')->get();

        $narrative->fill([
            'status' => NarrativeStatus::Ready,
            // Nothing to repair is known without asking anyone.
            'content' => $steps !== [] ? RemediationPrompt::join($steps) : RemediationPrompt::NOTHING_TO_REPAIR,
            'model' => $written->last()?->model,
            'input_tokens' => $written->isEmpty() ? null : (int) $written->sum('input_tokens'),
            'output_tokens' => $written->isEmpty() ? null : (int) $written->sum('output_tokens'),
            'failure_reason' => $missing > 0
                ? mb_substr("Przewodnik niepełny: brak kroków dla {$missing} z {$plan['asked']} rodzajów usterek. ".$error, 0, 255)
                : null,
            'generated_at' => now(),
        ])->save();
    }

    /** @return array<int, string> steps already written, by problem number */
    private function steps(ReportNarrative $narrative): array
    {
        $steps = [];

        foreach ($narrative->parts()->whereNotNull('content')->pluck('content') as $content) {
            $steps += RemediationPrompt::split($content);
        }

        ksort($steps);

        return $steps;
    }

    /** Unhandled throw still has to leave a status a person can read. */
    public function failed(?Throwable $exception): void
    {
        ReportNarrative::where('report_id', $this->reportId)
            ->where('variant', $this->variant)
            ->update([
                'status' => NarrativeStatus::Failed,
                // MySQL refuses a value wider than the column, and the row would
                // then stay "in progress".
                'failure_reason' => mb_substr('Zadanie przerwane: '.($exception?->getMessage() ?? 'nieznany powód'), 0, 255),
            ]);
    }

    private function fail(ReportNarrative $narrative, string $reason): void
    {
        Log::warning('Narrative generation failed', [
            'report_id' => $this->reportId,
            'variant' => $this->variant->value,
            'reason' => $reason,
        ]);

        $narrative->fill([
            'status' => NarrativeStatus::Failed,
            'failure_reason' => mb_substr($reason, 0, 255),
        ])->save();
    }
}
