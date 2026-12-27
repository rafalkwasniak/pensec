<?php

namespace App\Console\Commands;

use App\Models\AiCall;
use App\Services\AiBudget;
use Illuminate\Console\Command;

/** Shows what AI has cost and holds the emergency stop. Sends nothing. */
class AiControl extends Command
{
    protected $signature = 'pensec:ai {action=status : status, stop or start}';

    protected $description = 'AI usage and emergency stop';

    public function handle(AiBudget $budget): int
    {
        $file = (string) config('ai.stop_file');

        switch ($this->argument('action')) {
            case 'stop':
                if (file_put_contents($file, now()->toIso8601String()."\n") === false) {
                    $this->error("Nie udało się utworzyć {$file}. AI NIE jest zatrzymane.");

                    return self::FAILURE;
                }
                $this->info('AI zatrzymane. Zapytanie będące już w drodze dokończy się.');

                return self::SUCCESS;

            case 'start':
                if ($budget->stopped() && ! unlink($file)) {
                    $this->error("Nie udało się usunąć {$file}. AI nadal zatrzymane.");

                    return self::FAILURE;
                }
                $this->info('Wyłącznik zdjęty. O wysyłce decydują dalej AI_ENABLED i limity.');

                return self::SUCCESS;

            case 'status':
                $this->status($budget);

                return self::SUCCESS;
        }

        $this->error('Dozwolone: status, stop, start.');

        return self::INVALID;
    }

    private function status(AiBudget $budget): void
    {
        $usage = $budget->usage();
        $limit = fn (string $name): string => is_numeric(config("ai.{$name}")) ? config("ai.{$name}").' USD' : 'BRAK (AI nie ruszy)';

        $this->line('Włączone w konfiguracji: '.(config('ai.enabled') === true ? 'tak' : 'nie'));
        $this->line('Wyłącznik awaryjny: '.($budget->stopped() ? 'ZATRZYMANE' : 'nieużyty'));
        $this->line('Miesiąc: '.AiBudget::usd($usage['month']).' / '.$limit('monthly_usd'));
        $this->line('Dzień: '.AiBudget::usd($usage['day']).' / '.$limit('daily_usd'));
        $this->line('Na raport: limit '.$limit('report_usd'));
        $this->line("Zapytania dziś: {$usage['calls_today']} / ".config('ai.calls_per_day'));

        $this->table(
            ['Czas (UTC)', 'Raport', 'Cel', 'Stan', 'Wejście', 'Wyjście', 'Koszt', 'Błąd'],
            AiCall::orderByDesc('id')->limit(10)->get()->map(fn (AiCall $call): array => [
                $call->created_at->format('Y-m-d H:i'),
                $call->report_id ?? '-',
                $call->purpose,
                $call->status->value,
                $call->input_tokens ?? '-',
                $call->output_tokens ?? '-',
                AiBudget::usd($call->cost_micro),
                $call->error_code ?? '',
            ])->all(),
        );
    }
}
