<?php

namespace App\Models;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Services\RemediationPrompt;
use App\Services\RepairPlan;
use App\Services\ReportFacts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The prose half of a PDF, together with the facts it was written from.
 *
 * The facts are derived from the stored document by ReportFacts when the prose
 * is generated and kept beside it. The document never changes, so they can only
 * hold numbers that are in it; keeping them means the tables in a PDF always
 * match the prose next to them, even after ReportFacts learns to read a report
 * differently, and rendering never re-reads a document of hundreds of megabytes.
 */
class ReportNarrative extends Model
{
    protected $fillable = [
        'report_id',
        'variant',
        'status',
        'content',
        'facts',
        'plan',
        'model',
        'input_tokens',
        'output_tokens',
        'failure_reason',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'variant' => NarrativeVariant::class,
            'status' => NarrativeStatus::class,
            'facts' => 'array',
            'plan' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /** Requests a repair guide is made of; empty for the other documents. */
    public function parts(): HasMany
    {
        return $this->hasMany(ReportNarrativePart::class)->orderBy('sequence');
    }

    /** A guide that can be downloaded but lacks steps it was meant to have. */
    public function isPartial(): bool
    {
        return $this->isReady() && $this->plan !== null
            && RepairPlan::missing($this->plan, RemediationPrompt::split($this->content)) !== [];
    }

    /**
     * True when the model gave nothing but the figures are on file, so the
     * document can still be made from what the probe found.
     */
    public function isFactsOnly(): bool
    {
        return $this->status === NarrativeStatus::Failed && blank($this->content) && $this->facts !== null;
    }

    public function isReady(): bool
    {
        return $this->status === NarrativeStatus::Ready && filled($this->content);
    }

    /**
     * True while a job can still be expected to finish this. No job lives for
     * fifteen minutes, so an older row was abandoned and may be queued again.
     */
    public function isBeingWritten(): bool
    {
        return $this->status->inProgress() && $this->updated_at?->gt(now()->subMinutes(15));
    }

    /**
     * The facts this narrative was written from. A narrative generated before
     * facts were kept gets them derived now and stored, so every later
     * download shows the same thing.
     *
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        if ($this->facts === null) {
            $this->forceFill(['facts' => ReportFacts::forReport($this->report)])->save();
        }

        return $this->facts;
    }
}
