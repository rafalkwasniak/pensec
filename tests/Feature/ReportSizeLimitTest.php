<?php

namespace Tests\Feature;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Enums\ReportStatus;
use App\Jobs\GenerateReportNarrative;
use App\Jobs\ParseReport;
use App\Models\Client;
use App\Models\Device;
use App\Models\Report;
use App\Models\ReportNarrative;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\EnablesAi;
use Tests\TestCase;

/** A report above the size limit is kept, but nothing is derived from it. */
class ReportSizeLimitTest extends TestCase
{
    use EnablesAi, RefreshDatabase;

    private const NOTICE = 'jest zbyt duży, aby wygenerować automatyczne podsumowanie i dokumenty';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.deepseek.key' => 'test-key']);
        $this->enableAi();
        Http::fake();
    }

    /** @param array<string, mixed> $attributes */
    private function report(array $attributes = []): Report
    {
        return Report::factory()->create($attributes + ['payload_bytes' => 21 * 1024 * 1024]);
    }

    /** Analysed before the limit existed, documents included. */
    private function analysedEarlier(array $attributes = []): Report
    {
        $report = $this->report($attributes + ['status' => ReportStatus::Parsed, 'summary' => ['plan' => 'maintain']]);
        $report->findings()->create([
            'level' => 'high', 'title' => 'Dawne ustalenie', 'source' => 'test', 'cves' => [],
            'confirmed' => true, 'fingerprint' => str_repeat('a', 64),
        ]);
        ReportNarrative::create([
            'report_id' => $report->id, 'variant' => NarrativeVariant::Expert, 'status' => NarrativeStatus::Ready,
            'content' => 'Opis.', 'facts' => ['x' => 1], 'generated_at' => now(),
        ]);

        return $report;
    }

    public function test_the_job_says_why_and_leaves_the_document_alone(): void
    {
        $report = $this->report();
        $before = Storage::disk('local')->get($report->payload_path);

        (new ParseReport($report->id))->handle();

        $report->refresh();
        $this->assertSame(ReportStatus::Failed, $report->status);
        $this->assertStringContainsString(self::NOTICE, $report->parse_failure_reason);
        $this->assertSame('Zbyt duży do analizy', $report->statusLabel());
        $this->assertSame(0, $report->findings()->count());
        $this->assertSame($before, Storage::disk('local')->get($report->payload_path));
    }

    public function test_a_report_exactly_at_the_limit_is_analysed(): void
    {
        $report = $this->report(['payload_bytes' => 20 * 1024 * 1024]);

        (new ParseReport($report->id))->handle();

        $this->assertSame(ReportStatus::Parsed, $report->refresh()->status);
    }

    public function test_no_document_is_paid_for_even_when_one_is_queued(): void
    {
        $report = $this->report();

        foreach (NarrativeVariant::cases() as $variant) {
            GenerateReportNarrative::dispatchSync($report->id, $variant);

            $narrative = $report->narratives()->where('variant', $variant)->sole();
            $this->assertSame(NarrativeStatus::Failed, $narrative->status);
            $this->assertStringContainsString(self::NOTICE, $narrative->failure_reason);
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_calls', 0);
    }

    public function test_the_panel_refuses_and_keeps_what_was_made_earlier(): void
    {
        $this->actingAs(User::factory()->create());
        Queue::fake();
        $report = $this->analysedEarlier();

        $this->post(route('panel.reports.parse.reparse', $report))->assertSessionHas('status', $report->tooLargeNotice());
        $this->post(route('panel.reports.narrative.regenerate', [$report, 'expert']))->assertSessionHas('status', $report->tooLargeNotice());
        $this->post(route('panel.reports.narrative.store', [$report, 'client']))->assertSessionHas('status', $report->tooLargeNotice());

        $failed = $this->report(['status' => ReportStatus::Failed]);
        $this->post(route('panel.reports.parse.store', $failed))->assertSessionHas('status', $failed->tooLargeNotice());

        Queue::assertNothingPushed();
        $this->assertSame(1, $report->findings()->count());
        $this->assertSame('Opis.', $report->narratives()->sole()->content);
    }

    public function test_the_panel_explains_and_offers_no_way_to_start(): void
    {
        $this->actingAs(User::factory()->create());
        $fresh = $this->report();
        (new ParseReport($fresh->id))->handle();

        $this->get(route('panel.reports.show', $fresh))->assertOk()
            ->assertSee(self::NOTICE)
            ->assertSee('Pobierz plik JSON')
            ->assertDontSee('action="'.route('panel.reports.parse.store', $fresh).'"', false)
            ->assertDontSee('action="'.route('panel.reports.narrative.store', [$fresh, 'expert']).'"', false)
            ->assertDontSee('Dokumenty utworzone wcześniej');

        $this->get(route('panel.reports.index'))->assertOk()->assertSee('Zbyt duży do analizy');

        $this->get(route('panel.reports.show', $this->analysedEarlier()))->assertOk()
            ->assertSee(self::NOTICE)
            ->assertSee('Dawne ustalenie')
            ->assertSee('Dokumenty utworzone wcześniej')
            ->assertDontSee('Przeanalizuj od nowa')
            ->assertDontSee('Wygeneruj od nowa');
    }

    public function test_the_client_is_told_instead_of_being_kept_waiting(): void
    {
        $client = Client::factory()->create();
        $device = Device::factory()->create(['client_id' => $client->id]);
        $report = $this->report(['device_id' => $device->id]);
        (new ParseReport($report->id))->handle();

        $this->actingAs($client, 'client')->get(route('client.reports.show', $report))->assertOk()
            ->assertSee(self::NOTICE)
            ->assertDontSee('w przygotowaniu');
    }

    public function test_reparsing_everything_leaves_large_reports_out(): void
    {
        Queue::fake();
        $large = $this->analysedEarlier();
        $normal = Report::factory()->create(['status' => ReportStatus::Parsed]);

        $this->artisan('pensec:parse-reports', ['--all' => true])->assertSuccessful();

        Queue::assertPushed(ParseReport::class, 1);
        $this->assertSame(1, $large->findings()->count());
        $this->assertSame(ReportStatus::Parsed, $large->refresh()->status);
        $this->assertSame(ReportStatus::Received, $normal->refresh()->status);
    }
}
