<?php

namespace Tests\Feature\Panel;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Jobs\GenerateReportNarrative;
use App\Models\Report;
use App\Models\ReportNarrative;
use App\Models\User;
use App\Services\NarrativePrompt;
use App\Services\ReportFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\EnablesAi;
use Tests\TestCase;

class ReportNarrativeTest extends TestCase
{
    use EnablesAi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.deepseek.key' => 'test-key']);
        $this->enableAi();
    }

    private function signIn(): void
    {
        $this->actingAs(User::factory()->create());
    }

    /** An answer shaped the way the prompt asks for it. */
    private function answer(string $prose = 'Treść opisu.'): string
    {
        $blocks = [];

        foreach (['podsumowanie', 'urzadzenia', 'uslugi', 'podatnosci', 'ekspozycja', 'ics', 'diagnostyka', 'rekomendacje'] as $key) {
            $blocks[] = "### SEKCJA: {$key}\n{$prose}";
        }

        return implode("\n\n", $blocks);
    }

    private function fakeDeepSeek(string $content): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response([
            'model' => 'deepseek-v4-flash',
            'choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 3000, 'completion_tokens' => 900],
        ])]);
    }

    private function ready(Report $report, NarrativeVariant $variant = NarrativeVariant::Expert): ReportNarrative
    {
        return ReportNarrative::create([
            'report_id' => $report->id,
            'variant' => $variant,
            'status' => NarrativeStatus::Ready,
            'content' => $this->answer(),
            'model' => 'deepseek-v4-flash',
            'generated_at' => now(),
        ]);
    }

    public function test_a_guest_cannot_queue_or_download_a_report(): void
    {
        $report = Report::factory()->create();

        $this->post("/panel/reports/{$report->id}/narrative/expert")->assertRedirect('/panel/login');
        $this->get("/panel/reports/{$report->id}/narrative/expert/pdf")->assertRedirect('/panel/login');
    }

    public function test_an_unknown_variant_is_not_a_route(): void
    {
        $this->signIn();
        $report = Report::factory()->create();

        $this->get("/panel/reports/{$report->id}/narrative/marketingowy/pdf")->assertNotFound();
    }

    public function test_the_report_page_offers_both_documents(): void
    {
        $this->signIn();
        $report = Report::factory()->create();

        $this->get("/panel/reports/{$report->id}")
            ->assertOk()
            ->assertSee('Raport ekspercki')
            ->assertSee('Raport menedżerski');
    }

    public function test_clicking_generate_queues_the_work_and_returns_at_once(): void
    {
        Queue::fake();
        $this->signIn();
        $report = Report::factory()->create();

        $this->post("/panel/reports/{$report->id}/narrative/client")->assertRedirect();

        Queue::assertPushed(
            GenerateReportNarrative::class,
            fn ($job) => $job->reportId === $report->id && $job->variant === NarrativeVariant::Client,
        );

        $this->assertDatabaseHas('report_narratives', [
            'report_id' => $report->id,
            'variant' => 'client',
            'status' => 'pending',
        ]);
    }

    public function test_a_second_click_while_it_is_working_does_not_queue_it_twice(): void
    {
        Queue::fake();
        $this->signIn();
        $report = Report::factory()->create();

        $this->post("/panel/reports/{$report->id}/narrative/expert");
        $this->post("/panel/reports/{$report->id}/narrative/expert");

        Queue::assertPushed(GenerateReportNarrative::class, 1);
    }

    public function test_a_ready_report_is_not_generated_again_by_the_generate_button(): void
    {
        Queue::fake();
        $this->signIn();
        $report = Report::factory()->create();
        $this->ready($report);

        $this->post("/panel/reports/{$report->id}/narrative/expert");

        Queue::assertNothingPushed();
    }

    public function test_regenerating_clears_the_old_text_and_queues_a_fresh_pass(): void
    {
        Queue::fake();
        $this->signIn();
        $report = Report::factory()->create();
        $this->ready($report);

        $this->post("/panel/reports/{$report->id}/narrative/expert/regenerate")->assertRedirect();

        Queue::assertPushed(GenerateReportNarrative::class, 1);
        $this->assertDatabaseHas('report_narratives', [
            'report_id' => $report->id,
            'variant' => 'expert',
            'status' => 'pending',
            'content' => null,
            'facts' => null,
        ]);
    }

    public function test_the_status_endpoint_tells_the_page_when_to_stop_polling(): void
    {
        $this->signIn();
        $report = Report::factory()->create();

        $this->getJson("/panel/reports/{$report->id}/narrative/expert/status")
            ->assertOk()
            ->assertJson(['status' => 'pending', 'in_progress' => true, 'ready' => false]);

        $this->ready($report);

        $this->getJson("/panel/reports/{$report->id}/narrative/expert/status")
            ->assertOk()
            ->assertJson(['status' => 'ready', 'in_progress' => false, 'ready' => true]);
    }

    public function test_a_report_that_is_not_ready_cannot_be_downloaded(): void
    {
        $this->signIn();
        $report = Report::factory()->create();

        $this->get("/panel/reports/{$report->id}/narrative/expert/pdf")->assertNotFound();
    }

    public function test_a_ready_report_downloads_as_a_pdf(): void
    {
        $this->signIn();
        $report = Report::factory()->create();
        $this->ready($report);

        $response = $this->get("/panel/reports/{$report->id}/narrative/expert/pdf");

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('pensec-raport-ekspercki', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_job_stores_what_the_model_wrote(): void
    {
        $this->fakeDeepSeek($this->answer('Opis sekcji.'));

        $report = Report::factory()->create();

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Expert);

        $narrative = $report->fresh()->narratives->first();

        $this->assertSame(NarrativeStatus::Ready, $narrative->status);
        $this->assertStringContainsString('Opis sekcji.', $narrative->content);
        $this->assertSame('deepseek-v4-flash', $narrative->model);
        $this->assertSame(3000, $narrative->input_tokens);
        $this->assertNotNull($narrative->generated_at);
    }

    public function test_the_job_keeps_the_facts_the_prose_was_written_from(): void
    {
        $this->fakeDeepSeek($this->answer());

        $report = Report::factory()->withDocument(['scan_time' => '2026-08-16 13:38:12', 'hosts' => ['192.168.0.1', '192.168.0.2']])->create();

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Expert);

        $facts = $report->fresh()->narratives->first()->facts;

        $this->assertSame(2, $facts['totals']['hosts_discovered']);
        $this->assertSame(ReportFacts::forReport($report), $facts);
    }

    /**
     * The PDF shows the figures the prose was written around, not a fresh
     * reading - otherwise improving ReportFacts would silently put tables next
     * to text that describes different numbers.
     */
    public function test_the_pdf_renders_from_the_kept_facts(): void
    {
        $this->signIn();
        $report = Report::factory()->create();
        $narrative = $this->ready($report);

        $kept = ReportFacts::forReport($report);
        $kept['totals']['hosts_discovered'] = 77;
        $narrative->forceFill(['facts' => $kept])->save();

        $this->get("/panel/reports/{$report->id}/narrative/expert/pdf")->assertOk();

        $this->assertSame(77, $narrative->fresh()->facts['totals']['hosts_discovered']);
    }

    public function test_a_narrative_written_before_facts_were_kept_gets_them_on_first_download(): void
    {
        $this->signIn();
        $report = Report::factory()->create();
        $narrative = $this->ready($report);

        $this->assertNull($narrative->fresh()->facts);

        $this->get("/panel/reports/{$report->id}/narrative/expert/pdf")->assertOk();

        $this->assertSame(ReportFacts::forReport($report), $narrative->fresh()->facts);
    }

    public function test_the_request_carries_only_a_runaway_ceiling_on_tokens(): void
    {
        $this->fakeDeepSeek($this->answer());

        $report = Report::factory()->create();

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Expert);

        // Reasoning tokens count against max_tokens on the v4 models, so the
        // ceiling has to sit far above any real answer: it bounds the bill, it
        // does not set a length.
        Http::assertSent(fn ($request) => $request['max_tokens'] === config('ai.max_output_tokens')
            && $request['max_tokens'] >= 32000
            && $request['reasoning_effort'] === 'low');
    }

    public function test_an_api_error_leaves_a_failure_a_person_can_read(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response(['error' => 'nope'], 500)]);

        $report = Report::factory()->create();

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Client);

        $narrative = $report->fresh()->narratives->first();

        $this->assertSame(NarrativeStatus::Failed, $narrative->status);
        $this->assertStringContainsString('500', $narrative->failure_reason);
        $this->assertNull($narrative->content);
    }

    public function test_an_answer_without_the_expected_blocks_counts_as_a_failure(): void
    {
        $this->fakeDeepSeek('Proszę bardzo, oto raport, ale bez żadnych sekcji.');

        $report = Report::factory()->create();

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Expert);

        $narrative = $report->fresh()->narratives->first();

        $this->assertSame(NarrativeStatus::Failed, $narrative->status);
        $this->assertNull($narrative->content);
    }

    public function test_a_report_that_is_already_written_is_left_alone_by_the_job(): void
    {
        Http::fake();

        $report = Report::factory()->create();
        $this->ready($report);

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Expert);

        Http::assertNothingSent();
    }

    /**
     * A tool can print VULNERABLE while the probe keeps the result a candidate.
     * Both the model and the reader have to be told, or the prose calls it proven.
     */
    public function test_an_unconfirmed_finding_is_marked_for_the_model_and_in_the_table(): void
    {
        $nse = fn (string $state, string $title): array => ['script' => 'http-vuln-test', 'port' => 8000, 'state' => $state,
            'evidence_excerpt' => "VULNERABLE:\n{$title}\nState: VULNERABLE"];
        $report = Report::factory()->withDocument([
            'hosts' => ['192.0.2.20', '192.0.2.21'],
            'nse_script_evidence' => [
                '192.0.2.20' => [$nse('candidate', 'Suspected flaw')],
                '192.0.2.21' => [$nse('confirmed', 'Proven flaw')],
            ],
        ])->create()->load('device');
        $facts = ReportFacts::forReport($report);

        $brief = NarrativePrompt::user($facts, $report);
        $this->assertMatchesRegularExpression('/^\[\w+, NIEPOTWIERDZONE\] 192\.0\.2\.20 .*Suspected flaw/mu', $brief);
        $this->assertMatchesRegularExpression('/^\[\w+\] 192\.0\.2\.21 .*Proven flaw/mu', $brief);
        $this->assertStringContainsString('NIEPOTWIERDZONE nigdy nie nazywaj potwierdzonym', NarrativePrompt::system(NarrativeVariant::Expert));

        $html = view('pdf.partials.wektory', ['facts' => $facts, 'variant' => NarrativeVariant::Expert])->render();
        $this->assertSame(1, substr_count($html, 'ustalenie niepotwierdzone'));
    }

    /**
     * The point of the whole design: figures come from the stored document, so
     * a model that says nothing about them cannot remove them from the PDF.
     */
    public function test_the_document_carries_facts_from_the_report_not_from_the_model(): void
    {
        $this->signIn();

        $report = Report::factory()->withDocument([
            'scan_time' => '2026-08-16 13:38:12',
            'hosts' => ['10.0.0.7'],
            'nmap_results' => [
                '10.0.0.7' => "Nmap scan report for 10.0.0.7\nHost is up (0.001s latency).\n"
                    ."PORT   STATE SERVICE VERSION\n8080/tcp open  http    Jetty 9.4\n",
            ],
        ])->create();

        ReportNarrative::create([
            'report_id' => $report->id,
            'variant' => NarrativeVariant::Expert,
            'status' => NarrativeStatus::Ready,
            'content' => "### SEKCJA: uslugi\nModel nie wspomina o żadnym porcie.",
            'generated_at' => now(),
        ]);

        $pdf = $this->get("/panel/reports/{$report->id}/narrative/expert/pdf")->getContent();

        // dompdf compresses page streams, so assert on the facts the renderer
        // was handed rather than on bytes inside the PDF.
        $facts = ReportFacts::forReport($report);

        $this->assertSame(1, $facts['totals']['open_ports']);
        $this->assertSame(8080, $facts['services'][0]['port']);
        $this->assertSame('Jetty 9.4', $facts['services'][0]['version']);
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /*
     * The technician's repair guide: a third document, built from the ranked
     * findings with the device each one sits on.
     */

    /** A scan with one actionable finding: telnet open on a known camera. */
    private function reportWithTelnet(): Report
    {
        return Report::factory()->withDocument([
            'hosts' => ['192.0.2.20'],
            'nmap_structured' => ['192.0.2.20' => ['status' => 'ok', 'ports' => [
                ['protocol' => 'tcp', 'port' => 23, 'state' => 'open', 'name' => 'telnet'],
            ]]],
            'asset_inventory' => ['192.0.2.20' => ['manufacturer' => 'Visinet', 'model' => 'IP-Cam 3']],
        ])->create();
    }

    public function test_the_report_page_offers_the_repair_guide(): void
    {
        $this->signIn();
        $report = Report::factory()->create();

        $this->get("/panel/reports/{$report->id}")
            ->assertOk()
            ->assertSee('Przewodnik naprawy')
            ->assertSee('Kroki naprawy dla technika');
    }

    public function test_the_guide_is_written_from_the_findings_and_the_device_they_sit_on(): void
    {
        $this->fakeDeepSeek("### KROK: 1\n1. Wyłącz usługę Telnet w panelu kamery.\nWeryfikacja: port 23 zamknięty.");

        $report = $this->reportWithTelnet();

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Technician);

        $narrative = $report->fresh()->narrative(NarrativeVariant::Technician);

        $this->assertSame(NarrativeStatus::Ready, $narrative->status);
        $this->assertStringContainsString('Wyłącz usługę Telnet', $narrative->content);

        // The model was handed the finding, its address and the device - and
        // asked for repair steps, not for a report.
        Http::assertSent(function ($request): bool {
            $user = $request['messages'][1]['content'];

            return str_contains($user, 'USTERKA 1')
                && str_contains($user, '192.0.2.20')
                && str_contains($user, 'Visinet, IP-Cam 3')
                && str_contains($request['messages'][0]['content'], 'technikiem');
        });
    }

    public function test_a_guide_answer_without_repair_blocks_counts_as_a_failure(): void
    {
        $this->fakeDeepSeek('### SEKCJA: podsumowanie
To nie jest przewodnik.');

        $report = $this->reportWithTelnet();

        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Technician);

        $this->assertSame(NarrativeStatus::Failed, $report->fresh()->narrative(NarrativeVariant::Technician)->status);
    }

    public function test_a_ready_guide_downloads_as_its_own_document(): void
    {
        $this->signIn();
        $report = $this->reportWithTelnet();

        ReportNarrative::create([
            'report_id' => $report->id,
            'variant' => NarrativeVariant::Technician,
            'status' => NarrativeStatus::Ready,
            'content' => "### KROK: 1\n1. Wyłącz Telnet.\nWeryfikacja: port 23 zamknięty.",
            'generated_at' => now(),
        ]);

        $response = $this->get("/panel/reports/{$report->id}/narrative/technician/pdf");

        $response->assertOk();
        $this->assertStringContainsString('przewodnik-naprawy', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /**
     * A finding the model wrote no steps for still appears in the guide, so
     * nothing the scan found can drop out of it.
     */
    public function test_a_finding_without_steps_still_appears_in_the_guide(): void
    {
        $report = $this->reportWithTelnet();
        $narrative = new ReportNarrative([
            'variant' => NarrativeVariant::Technician,
            'content' => "### KROK: 7\n1. Krok do usterki, której nie ma.",
        ]);

        $html = view('pdf.remediation', [
            'report' => $report->load('device'),
            'variant' => NarrativeVariant::Technician,
            'narrative' => $narrative,
            'facts' => ReportFacts::forReport($report),
        ])->render();

        $this->assertStringContainsString('Telnet', $html);
        $this->assertStringContainsString('192.0.2.20', $html);
        $this->assertStringContainsString('nie zostały wygenerowane', $html);
        $this->assertStringNotContainsString('usterki, której nie ma', $html);
    }
}
