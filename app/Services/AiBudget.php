<?php

namespace App\Services;

use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Decides whether a paid request may be sent, and remembers what it cost.
 *
 * The full price a request could reach is booked before it is sent and lowered
 * to the real one afterwards. A request nobody heard back from - a timeout, a
 * killed worker - therefore stays booked in full: it may well have been billed.
 *
 * Any doubt is a refusal: a missing limit, a ledger that cannot be written, a
 * lock that cannot be had.
 */
class AiBudget
{
    /** A reservation this old belongs to a worker that is gone. */
    private const STALE_MINUTES = 10;

    /** Room for the role markers a provider adds around the messages. */
    private const ENVELOPE_TOKENS = 256;

    /**
     * Books the worst case of one request.
     *
     * @throws AiRefused
     */
    public function reserve(int $reportId, string $purpose, string $model, int $inputBytes): AiCall
    {
        $this->ensureSwitchedOn();
        $worst = $this->worstCase($inputBytes);

        try {
            // Checking and booking must be one step, or two workers would both
            // see the last free dollar.
            return Cache::lock('ai-budget', 15)->block(5, function () use ($reportId, $purpose, $model, $worst): AiCall {
                $this->ensureWithinLimits($reportId, $worst);

                return AiCall::create([
                    'report_id' => $reportId,
                    'purpose' => $purpose,
                    'model' => $model,
                    'status' => AiCallStatus::Reserved,
                    'reserved_micro' => $worst,
                    'cost_micro' => $worst,
                ]);
            });
        } catch (LockTimeoutException) {
            throw new AiRefused('Nie udało się sprawdzić limitu AI (rejestr zajęty). Nic nie wysłano, spróbuj ponownie.');
        } catch (QueryException $exception) {
            Log::error('AI ledger is not available', ['error' => $exception->getMessage()]);

            throw new AiRefused('Rejestr zużycia AI jest niedostępny. Nic nie wysłano.');
        }
    }

    /**
     * Why a request for this report would be refused right now, or null. Asked
     * by the panel before it throws away a text that has already been paid for.
     */
    public function refusal(int $reportId): ?string
    {
        try {
            $this->ensureSwitchedOn();
            $this->ensureWithinLimits($reportId, $this->worstCase(0));
        } catch (AiRefused $refused) {
            return $refused->getMessage();
        } catch (QueryException $exception) {
            Log::error('AI ledger is not available', ['error' => $exception->getMessage()]);

            return 'Rejestr zużycia AI jest niedostępny.';
        }

        return null;
    }

    /**
     * Closes a booking with what is known about it. Never throws: the answer
     * has been paid for, and a booking left open only counts as more expensive.
     *
     * @param  array{input?: ?int, output?: ?int, reasoning?: ?int}  $usage
     * @param  bool  $billed  false only when the provider turned the request away
     */
    public function close(AiCall $call, AiCallStatus $status, array $usage = [], ?string $errorCode = null, bool $billed = true, int $attempts = 1, ?int $durationMs = null): void
    {
        $input = $usage['input'] ?? null;
        $output = $usage['output'] ?? null;

        $cost = match (true) {
            ! $billed => 0,
            $input > 0 && $output !== null => $this->cost($input, $output),
            default => $call->reserved_micro,
        };

        try {
            $call->fill([
                'status' => $status,
                'cost_micro' => $cost,
                'input_tokens' => $input,
                'output_tokens' => $output,
                'reasoning_tokens' => $usage['reasoning'] ?? null,
                'error_code' => $errorCode,
                'attempts' => $attempts,
                'duration_ms' => $durationMs,
            ])->save();
        } catch (Throwable $exception) {
            Log::error('AI call could not be closed', ['ai_call' => $call->id, 'error' => $exception->getMessage()]);
        }
    }

    /** A complete answer that turned out to be useless: paid for, still a failure. */
    public function reject(int $callId, string $errorCode): void
    {
        AiCall::whereKey($callId)->update(['status' => AiCallStatus::Failed, 'error_code' => $errorCode]);
    }

    /**
     * @return array{month: int, day: int, calls_today: int} money in micro-USD
     */
    public function usage(): array
    {
        $today = AiCall::where('created_at', '>=', now()->startOfDay());

        return [
            'month' => (int) AiCall::where('created_at', '>=', now()->startOfMonth())->sum('cost_micro'),
            'day' => (int) $today->clone()->sum('cost_micro'),
            'calls_today' => $today->clone()->count(),
        ];
    }

    public function stopped(): bool
    {
        // A worker lives for hours and PHP remembers that a file existed.
        clearstatcache();

        return file_exists((string) config('ai.stop_file'));
    }

    public static function usd(int $micro): string
    {
        return number_format($micro / 1_000_000, 4, ',', ' ').' USD';
    }

    /** @throws AiRefused */
    private function ensureSwitchedOn(): void
    {
        if (config('ai.enabled') !== true) {
            throw new AiRefused('Analiza AI jest wyłączona w konfiguracji.');
        }

        if ($this->stopped()) {
            throw new AiRefused('Analiza AI jest zatrzymana wyłącznikiem awaryjnym.');
        }

        $required = [
            'monthly_usd', 'daily_usd', 'report_usd', 'price_input', 'price_output',
            'calls_per_day', 'calls_per_report_per_day', 'max_output_tokens',
            'failures_in_a_row', 'cooldown_minutes',
        ];

        foreach ($required as $name) {
            $value = config("ai.{$name}");

            if (! is_numeric($value) || $value <= 0) {
                throw new AiRefused("Analiza AI nie ma ustawionego limitu lub ceny ({$name}). Nic nie wysłano.");
            }
        }
    }

    /** @throws AiRefused */
    private function ensureWithinLimits(int $reportId, int $worst): void
    {
        $this->ensureNotFailing();

        $usage = $this->usage();
        $report = AiCall::where('report_id', $reportId);

        if ($usage['calls_today'] >= (int) config('ai.calls_per_day')) {
            throw new AiRefused('Wyczerpany dzienny limit liczby zapytań AI.');
        }

        if ($report->clone()->where('created_at', '>=', now()->startOfDay())->count() >= (int) config('ai.calls_per_report_per_day')) {
            throw new AiRefused('Wyczerpany dzienny limit zapytań AI dla tego raportu.');
        }

        $this->ensureAffordable('Miesięczny limit AI', $usage['month'], 'monthly_usd', $worst);
        $this->ensureAffordable('Dzienny limit AI', $usage['day'], 'daily_usd', $worst);
        $this->ensureAffordable('Limit AI dla tego raportu', (int) $report->clone()->sum('cost_micro'), 'report_usd', $worst);
    }

    /** @throws AiRefused */
    private function ensureAffordable(string $label, int $spent, string $limit, int $worst): void
    {
        $allowed = (int) floor((float) config("ai.{$limit}") * 1_000_000);

        if ($spent + $worst > $allowed) {
            throw new AiRefused(sprintf(
                '%s nie pozwala na to zapytanie: zużyto %s z %s, a może ono kosztować do %s.',
                $label,
                self::usd($spent),
                self::usd($allowed),
                self::usd($worst),
            ));
        }
    }

    /** @throws AiRefused */
    private function ensureNotFailing(): void
    {
        $series = (int) config('ai.failures_in_a_row');
        $staleBefore = now()->subMinutes(self::STALE_MINUTES);

        $finished = AiCall::where(fn ($q) => $q
            ->where('status', '!=', AiCallStatus::Reserved->value)
            ->orWhere('created_at', '<', $staleBefore))
            ->orderByDesc('id')
            ->limit($series)
            ->get();

        if ($finished->count() < $series || $finished->contains('status', AiCallStatus::Ok)) {
            return;
        }

        $resumesAt = $finished->max('updated_at')->copy()->addMinutes((int) config('ai.cooldown_minutes'));

        if ($resumesAt->isFuture()) {
            throw new AiRefused("Analiza AI wstrzymana po serii błędów ({$series} z rzędu). Kolejna próba możliwa po {$resumesAt->format('Y-m-d H:i')} UTC.");
        }

        $trialRunning = AiCall::where('status', AiCallStatus::Reserved->value)
            ->where('created_at', '>=', $staleBefore)
            ->exists();

        if ($trialRunning) {
            throw new AiRefused('Trwa zapytanie próbne po serii błędów AI. Spróbuj ponownie za kilka minut.');
        }
    }

    /**
     * The most a request can cost. A token is never shorter than a byte, so the
     * byte count is a ceiling on input tokens whatever the tokenizer does.
     */
    private function worstCase(int $inputBytes): int
    {
        return $this->cost($inputBytes + self::ENVELOPE_TOKENS, (int) config('ai.max_output_tokens'));
    }

    /** USD per million tokens is the same number as micro-USD per token. */
    private function cost(int $input, int $output): int
    {
        return (int) ceil($input * (float) config('ai.price_input') + $output * (float) config('ai.price_output'));
    }
}
