<?php

namespace App\Services;

use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * The one place a request reaches DeepSeek, and only with a booking from
 * AiBudget in hand.
 *
 * Two settings here are not preferences, they are scars:
 *
 * - **`max_tokens` is a ceiling, not a length.** The v4 models think before
 *   they answer and those thinking tokens count against the same limit, so a
 *   cap sized for the prose comes back empty or cut in half. It is set far
 *   above any real answer, only to bound what one request can cost, and an
 *   answer that reaches it is a failure.
 * - **`reasoning_effort`.** Left alone, the flash model reasons at full tilt:
 *   far slower, and thousands of thinking tokens billed per report for no gain
 *   on a writing task.
 */
class DeepSeek
{
    /** The job is killed at 300 s; everything here has to end before that. */
    private const DEADLINE_SECONDS = 280;

    private const LONGEST_WAIT_SECONDS = 30;

    public function __construct(private readonly AiBudget $budget) {}

    /**
     * @return array{ok: bool, refused?: bool, call_id?: int, content?: string, model?: string, input_tokens?: int, output_tokens?: int, error?: string}
     */
    public function write(string $system, string $prompt, int $reportId, string $purpose): array
    {
        if (blank(config('services.deepseek.key'))) {
            return ['ok' => false, 'refused' => true, 'error' => 'Brak klucza API DeepSeek.'];
        }

        try {
            $call = $this->budget->reserve(
                $reportId,
                $purpose,
                (string) config('services.deepseek.model'),
                strlen($system) + strlen($prompt),
            );
        } catch (AiRefused $refused) {
            return ['ok' => false, 'refused' => true, 'error' => $refused->getMessage()];
        }

        $started = microtime(true);
        $attempts = 1;

        try {
            $response = $this->send($system, $prompt, $started);

            // Turned away before any work was done, so asking once more is free.
            if ($this->isBusy($response) && ($wait = $this->waitFor($response)) !== null) {
                Sleep::for($wait)->seconds();
                $attempts = 2;
                $response = $this->send($system, $prompt, $started);
            }
        } catch (Throwable $exception) {
            // It may have been answered and billed: the booking stays in full.
            Log::error('DeepSeek request failed', ['error' => $exception->getMessage()]);
            $this->close($call, $started, $attempts, AiCallStatus::Failed, errorCode: 'no_response');

            return ['ok' => false, 'error' => 'Nie udało się połączyć z DeepSeek.'];
        }

        if (! $response->successful()) {
            Log::error('DeepSeek returned an error', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 1000),
            ]);

            // A gateway error can hide an answer that was billed.
            $this->close($call, $started, $attempts, AiCallStatus::Failed,
                errorCode: 'http_'.$response->status(),
                billed: ! $response->clientError() && ! $this->isBusy($response));

            return ['ok' => false, 'error' => "DeepSeek odpowiedział błędem HTTP {$response->status()}."];
        }

        $usage = [
            'input' => $this->tokens($response, 'usage.prompt_tokens'),
            'output' => $this->tokens($response, 'usage.completion_tokens'),
            'reasoning' => $this->tokens($response, 'usage.completion_tokens_details.reasoning_tokens'),
        ];
        $content = $response->json('choices.0.message.content');
        $finishReason = $response->json('choices.0.finish_reason');

        Log::info('DeepSeek response', [
            'ai_call' => $call->id,
            'model' => $response->json('model'),
            'usage' => $usage,
            'finish_reason' => $finishReason,
        ]);

        [$errorCode, $error] = match (true) {
            $finishReason === 'length' => ['cut_short', 'Odpowiedź modelu została ucięta na limicie długości.'],
            $finishReason !== 'stop' => ['incomplete', 'Model nie dokończył odpowiedzi.'],
            ! is_string($content) || trim($content) === '' => ['empty', 'DeepSeek zwrócił pustą odpowiedź.'],
            default => [null, null],
        };

        $this->close($call, $started, $attempts, $error === null ? AiCallStatus::Ok : AiCallStatus::Failed, $usage, $errorCode);

        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        return [
            'ok' => true,
            'call_id' => $call->id,
            'content' => trim($content),
            'model' => (string) ($response->json('model') ?? config('services.deepseek.model')),
            'input_tokens' => $usage['input'] ?? 0,
            'output_tokens' => $usage['output'] ?? 0,
        ];
    }

    private function send(string $system, string $prompt, float $started): Response
    {
        $left = self::DEADLINE_SECONDS - (int) ceil(microtime(true) - $started);

        return Http::withToken((string) config('services.deepseek.key'))
            ->acceptJson()
            ->timeout(max(1, min((int) config('services.deepseek.timeout'), $left)))
            ->post(rtrim((string) config('services.deepseek.base_url'), '/').'/chat/completions', [
                'model' => config('services.deepseek.model'),
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature' => (float) config('services.deepseek.temperature'),
                'reasoning_effort' => config('services.deepseek.reasoning_effort'),
                'max_tokens' => (int) config('ai.max_output_tokens'),
            ]);
    }

    private function isBusy(Response $response): bool
    {
        return in_array($response->status(), [429, 503], true);
    }

    /** Seconds the provider asks for, or null when that is longer than a job can wait. */
    private function waitFor(Response $response): ?int
    {
        $asked = $response->header('Retry-After');

        if ($asked === '') {
            return 2;
        }

        return ctype_digit($asked) && (int) $asked <= self::LONGEST_WAIT_SECONDS ? (int) $asked : null;
    }

    private function tokens(Response $response, string $path): ?int
    {
        $value = $response->json($path);

        return is_int($value) && $value >= 0 ? $value : null;
    }

    /** @param array{input?: ?int, output?: ?int, reasoning?: ?int} $usage */
    private function close(AiCall $call, float $started, int $attempts, AiCallStatus $status, array $usage = [], ?string $errorCode = null, bool $billed = true): void
    {
        $this->budget->close($call, $status, $usage, $errorCode, $billed, $attempts, (int) round((microtime(true) - $started) * 1000));
    }
}
