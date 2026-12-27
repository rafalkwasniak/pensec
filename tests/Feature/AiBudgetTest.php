<?php

namespace Tests\Feature;

use App\Enums\AiCallStatus;
use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Jobs\GenerateReportNarrative;
use App\Models\AiCall;
use App\Models\Report;
use App\Models\ReportNarrative;
use App\Models\User;
use App\Services\AiBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\EnablesAi;
use Tests\TestCase;

/**
 * The fuse between the application and a paid model. What matters most here is
 * what is NOT sent: any doubt has to end in a refusal.
 */
class AiBudgetTest extends TestCase
{
    use EnablesAi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.deepseek.key' => 'test-key']);
        Sleep::fake();
    }

    protected function tearDown(): void
    {
        @unlink((string) config('ai.stop_file'));

        parent::tearDown();
    }

    private function fakeAnswer(string $finish = 'stop'): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response([
            'model' => 'deepseek-flash',
            'choices' => [['message' => ['content' => "### SEKCJA: podsumowanie\nOpis."], 'finish_reason' => $finish]],
            'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 500],
        ])]);
    }

    private function generate(?Report $report = null): ReportNarrative
    {
        $report ??= Report::factory()->create();
        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Expert);

        return $report->fresh()->narrative(NarrativeVariant::Expert);
    }

    public function test_out_of_the_box_nothing_is_sent_and_the_facts_are_still_kept(): void
    {
        $this->fakeAnswer();

        $narrative = $this->generate();

        Http::assertNothingSent();
        $this->assertSame(0, AiCall::count());
        $this->assertSame(NarrativeStatus::Failed, $narrative->status);
        $this->assertTrue($narrative->isFactsOnly());
    }

    #[DataProvider('missingSettings')]
    public function test_a_missing_limit_or_price_is_a_refusal(string $setting, mixed $value): void
    {
        $this->enableAi([$setting => $value]);
        $this->fakeAnswer();

        $this->generate();

        Http::assertNothingSent();
    }

    /** @return array<string, array{string, mixed}> */
    public static function missingSettings(): array
    {
        return [
            'no monthly limit' => ['monthly_usd', null],
            'no daily limit' => ['daily_usd', null],
            'no report limit' => ['report_usd', ''],
            'zero input price' => ['price_input', 0],
            'price that is not a number' => ['price_output', 'abc'],
            'enabled as a string' => ['enabled', 'true'],
        ];
    }

    public function test_the_stop_file_holds_everything_until_it_is_lifted(): void
    {
        $this->enableAi();
        $this->fakeAnswer();
        $report = Report::factory()->create();

        $this->artisan('pensec:ai stop')->assertSuccessful();
        $this->generate($report);
        Http::assertNothingSent();

        $this->artisan('pensec:ai start')->assertSuccessful();
        $report->narratives()->update(['status' => NarrativeStatus::Pending]);
        $this->assertSame(NarrativeStatus::Ready, $this->generate($report)->status);
    }

    public function test_the_booking_drops_to_the_real_cost_after_an_answer(): void
    {
        $this->enableAi();
        $this->fakeAnswer();

        $this->generate();

        $call = AiCall::sole();
        $this->assertSame(AiCallStatus::Ok, $call->status);
        $this->assertSame(900, $call->cost_micro, '1000 x 0.30 + 500 x 1.20 millionths of a dollar');
        $this->assertGreaterThan($call->cost_micro, $call->reserved_micro);
    }

    public function test_a_request_nobody_heard_back_from_stays_booked_in_full(): void
    {
        $this->enableAi();
        Http::fake(['api.deepseek.com/*' => Http::failedConnection()]);

        $this->generate();

        $call = AiCall::sole();
        $this->assertSame(AiCallStatus::Failed, $call->status);
        $this->assertSame($call->reserved_micro, $call->cost_micro);
    }

    public function test_a_limit_is_checked_against_the_worst_case_before_sending(): void
    {
        // 32 000 output tokens at 1.20 is 0.0384 USD, so this limit cannot cover it.
        $this->enableAi(['daily_usd' => 0.03]);
        $this->fakeAnswer();

        $narrative = $this->generate();

        Http::assertNothingSent();
        $this->assertStringContainsString('Dzienny limit AI', $narrative->failure_reason);
    }

    public function test_an_answer_cut_at_the_ceiling_is_a_failure(): void
    {
        $this->enableAi();
        $this->fakeAnswer('length');

        $this->assertSame(NarrativeStatus::Failed, $this->generate()->status);
        $this->assertSame('cut_short', AiCall::sole()->error_code);
    }

    public function test_a_series_of_failures_pauses_the_whole_thing(): void
    {
        $this->enableAi(['failures_in_a_row' => 2]);
        Http::fake(['api.deepseek.com/*' => Http::response('nope', 500)]);

        $this->generate();
        $this->generate();
        $narrative = $this->generate();

        Http::assertSentCount(2);
        $this->assertStringContainsString('wstrzymana po serii błędów', $narrative->failure_reason);
    }

    public function test_regenerating_keeps_the_old_text_when_the_budget_would_refuse(): void
    {
        $this->actingAs(User::factory()->create());
        $report = Report::factory()->create();
        ReportNarrative::create([
            'report_id' => $report->id, 'variant' => NarrativeVariant::Expert,
            'status' => NarrativeStatus::Ready, 'content' => "### SEKCJA: podsumowanie\nZapłacony tekst.", 'generated_at' => now(),
        ]);

        $this->post("/panel/reports/{$report->id}/narrative/expert/regenerate")->assertRedirect();

        $this->assertStringContainsString('Zapłacony tekst.', $report->narratives()->sole()->content);
    }

    public function test_the_panel_offers_a_document_without_ai_and_the_status_command_reads(): void
    {
        $this->actingAs(User::factory()->create());
        $report = Report::factory()->create();
        $this->generate($report);

        $this->get("/panel/reports/{$report->id}")->assertOk()->assertSee('Pobierz bez opisów AI');

        $pdf = $this->get("/panel/reports/{$report->id}/narrative/expert/pdf")->assertOk();
        $this->assertStringContainsString('-bez-ai.pdf', $pdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->artisan('pensec:ai')->expectsOutputToContain('Włączone w konfiguracji: nie')->assertSuccessful();
    }

    /** The limit exists so that two workers cannot both spend the last dollar. */
    public function test_bookings_still_open_count_against_the_limit(): void
    {
        $this->enableAi(['daily_usd' => 0.05]);
        $report = Report::factory()->create();
        $budget = app(AiBudget::class);

        $budget->reserve($report->id, 'expert', 'deepseek-flash', 1000);

        $this->assertStringContainsString('Dzienny limit AI', (string) $budget->refusal($report->id));
    }
}
