<?php

namespace App\Services;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportNarrative;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * How far one report has got, as told to the probe that sent it: received,
 * read, analysed, documents ready. Four separate answers, because each can stop
 * on its own.
 *
 * States and short reason codes only. Findings, texts, failure messages and
 * anything about money stay in the panel.
 */
class ReportProgress
{
    /** The longest a job lives, with a wide margin; silence after that is a dead job. */
    private const ABANDONED_MINUTES = 15;

    /** @return array<string, mixed> */
    public static function of(Report $report): array
    {
        $processing = self::processing($report);

        // Facts can weigh megabytes and a probe asks repeatedly: only whether
        // they are there matters.
        $narratives = $report->narratives()
            ->select(['id', 'report_id', 'variant', 'status', 'content', 'plan', 'generated_at', 'updated_at'])
            ->selectRaw('facts is not null as has_facts')
            ->withCount(['parts', 'parts as parts_done_count' => fn ($query) => $query->whereNotNull('content')])
            ->get();

        return [
            'report_id' => $report->report_uid,
            'payload_sha256' => $report->payload_sha256,
            'schema_version' => $report->summary['metadata']['version'] ?? null,
            'report_partial' => self::partial($report->summary['scan'] ?? []),
            'delivery' => self::state('received', $report->received_at),
            'processing' => $processing,
            'analysis' => self::analysis($report, $narratives, $processing),
            'documents' => self::documents($report, $narratives, $processing),
        ];
    }

    /**
     * As the probe itself put it; null until read, or if it never said. A report
     * read before `partial` was stored is judged by its outcome, the same way.
     *
     * @param  array<string, mixed>  $scan
     */
    private static function partial(array $scan): ?bool
    {
        return isset($scan['outcome']) ? (bool) ($scan['partial'] ?? $scan['outcome'] !== 'completed') : null;
    }

    /** @return array<string, mixed>|null null while nobody has started reading it */
    private static function processing(Report $report): ?array
    {
        return match ($report->status) {
            ReportStatus::Received => null,
            ReportStatus::Parsed => self::state('parsed', $report->parsed_at ?? $report->updated_at),
            ReportStatus::Failed => self::state(
                'failed', $report->updated_at, $report->isTooLargeToAnalyse() ? 'report_too_large' : 'parse_failed',
            ),
            ReportStatus::Parsing => self::abandoned($report->updated_at)
                ? self::state('failed', $report->updated_at, 'parse_interrupted')
                : self::state('parsing', $report->updated_at),
        };
    }

    /**
     * @param  Collection<int, ReportNarrative>  $narratives
     * @param  array<string, mixed>|null  $processing
     * @return array<string, mixed>
     */
    private static function analysis(Report $report, Collection $narratives, ?array $processing): array
    {
        $chunks = $narratives->map(self::chunks(...));
        $done = (int) $chunks->sum(0);

        // Known only once all three documents are ordered and planned.
        $total = $narratives->count() === count(NarrativeVariant::cases()) && ! $chunks->contains(fn (array $c): bool => $c[1] === null)
            ? (int) $chunks->sum(1)
            : null;

        [$state, $reason] = match (true) {
            $narratives->isEmpty() => ['pending', self::whyNothingYet($processing)],
            $narratives->contains(self::working(...)) => [
                $done > 0 || $narratives->contains('status', NarrativeStatus::Processing) ? 'running' : 'pending', null,
            ],
            $narratives->contains(fn (ReportNarrative $n): bool => ! $n->isReady()) => $done > 0
                ? ['partial', 'analysis_incomplete']
                : ['failed', 'analysis_failed'],
            $narratives->contains(fn (ReportNarrative $n): bool => $n->isPartial()) => ['partial', 'analysis_incomplete'],
            $narratives->count() < count(NarrativeVariant::cases()) => ['partial', 'not_requested'],
            default => ['done', null],
        };

        return self::state($state, self::lastChange($report, $narratives), $reason) + [
            'chunks_done' => $done,
            'chunks_total' => $total,
        ];
    }

    /**
     * Ready means the panel can hand out the file, a document made without the
     * model's text included: `analysis` says what it lacks.
     *
     * @param  Collection<int, ReportNarrative>  $narratives
     * @param  array<string, mixed>|null  $processing
     * @return array<string, mixed>
     */
    private static function documents(Report $report, Collection $narratives, ?array $processing): array
    {
        $available = $narratives->filter(self::available(...));

        [$state, $reason] = match (true) {
            $narratives->isEmpty() => ['pending', self::whyNothingYet($processing)],
            $available->count() === count(NarrativeVariant::cases()) => ['generated', null],
            $narratives->contains(self::working(...)) => ['pending', null],
            $available->count() < $narratives->count() => ['failed', 'document_failed'],
            default => ['pending', 'not_requested'],
        };

        return self::state($state, self::lastChange($report, $narratives), $reason) + [
            'document_ids' => $available->map(self::documentId(...))->sort()->values()->all(),
        ];
    }

    /**
     * Requests answered and requests needed; the second is null until planned.
     *
     * @return array{int, int|null}
     */
    private static function chunks(ReportNarrative $narrative): array
    {
        // The two reports are one request, and so was a guide before it had parts.
        if (! $narrative->variant->isRemediation() || ($narrative->plan === null && $narrative->isReady())) {
            return [$narrative->isReady() ? 1 : 0, 1];
        }

        // A ready guide with no parts had nothing to repair and asked nobody.
        return $narrative->parts_count > 0 || $narrative->isReady()
            ? [(int) $narrative->parts_done_count, (int) $narrative->parts_count]
            : [0, null];
    }

    private static function available(ReportNarrative $narrative): bool
    {
        return $narrative->isReady()
            || ($narrative->status === NarrativeStatus::Failed && blank($narrative->content) && $narrative->has_facts);
    }

    private static function working(ReportNarrative $narrative): bool
    {
        return $narrative->status->inProgress() && ! self::abandoned($narrative->updated_at);
    }

    /** Changes with every new version of the document, and says nothing else. */
    private static function documentId(ReportNarrative $narrative): string
    {
        $name = $narrative->variant->isRemediation() ? 'remediation' : $narrative->variant->value;

        return $name.'-'.($narrative->generated_at ?? $narrative->updated_at)->utc()->format('Ymd\THis\Z');
    }

    /** Documents are ordered by a person, so without this a wait would look endless. */
    private static function whyNothingYet(?array $processing): ?string
    {
        return match ($processing['state'] ?? null) {
            'parsed' => 'not_requested',
            'failed' => 'not_started',
            default => null,
        };
    }

    /** @param  Collection<int, ReportNarrative>  $narratives */
    private static function lastChange(Report $report, Collection $narratives): CarbonInterface
    {
        return $narratives->max('updated_at') ?? $report->received_at;
    }

    private static function abandoned(?CarbonInterface $since): bool
    {
        return $since === null || $since->lte(now()->subMinutes(self::ABANDONED_MINUTES));
    }

    /** @return array{state: string, changed_at: string, reason: string|null} */
    private static function state(string $state, CarbonInterface $changedAt, ?string $reason = null): array
    {
        return ['state' => $state, 'changed_at' => $changedAt->toIso8601ZuluString(), 'reason' => $reason];
    }
}
