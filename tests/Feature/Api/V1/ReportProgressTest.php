<?php

namespace Tests\Feature\Api\V1;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Jobs\ParseReport;
use App\Models\Device;
use App\Models\Report;
use App\Models\ReportNarrative;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Spectator\Spectator;
use Tests\TestCase;

/** GET /reports/{id}: how far a report has got, true to the contract. */
class ReportProgressTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    protected function setUp(): void
    {
        parent::setUp();

        Spectator::using('openapi.yaml');
    }

    private function read(string $id, ?string $token = self::TOKEN): TestResponse
    {
        return $this->getJson("/api/v1/reports/{$id}", $token === null ? [] : ['Authorization' => "Bearer {$token}"]);
    }

    public function test_the_emergency_switch_removes_the_route(): void
    {
        // Routes are registered while booting, so the switch has to be set
        // before; phpunit.xml keeps .env from overwriting it.
        $before = [$_ENV['PENSEC_REPORT_PROGRESS'], $_SERVER['PENSEC_REPORT_PROGRESS'] ?? null];
        $_ENV['PENSEC_REPORT_PROGRESS'] = $_SERVER['PENSEC_REPORT_PROGRESS'] = 'false';

        try {
            $this->refreshApplication();

            $this->assertFalse(Route::has('api.v1.reports.progress'));
            $this->assertTrue(Route::has('api.v1.reports.store'));
        } finally {
            [$_ENV['PENSEC_REPORT_PROGRESS'], $_SERVER['PENSEC_REPORT_PROGRESS']] = $before;
        }
    }

    public function test_it_follows_a_report_from_receipt_to_documents(): void
    {
        $report = Report::factory()->for(Device::factory()->withToken(self::TOKEN))->create();

        $this->read($report->report_uid)->assertValidRequest()->assertValidResponse(200)
            ->assertJsonPath('delivery.state', 'received')
            ->assertJsonPath('processing', null);

        (new ParseReport($report->id))->handle();
        $this->read($report->report_uid)->assertValidResponse(200)
            ->assertJsonPath('processing.state', 'parsed')
            ->assertJsonPath('documents.reason', 'not_requested');

        foreach (NarrativeVariant::cases() as $variant) {
            ReportNarrative::create([
                'report_id' => $report->id, 'variant' => $variant, 'status' => NarrativeStatus::Ready,
                'content' => 'Tekst tylko dla panelu.', 'generated_at' => now(),
            ]);
        }

        $done = $this->read($report->report_uid)->assertValidResponse(200)
            ->assertJsonPath('analysis.state', 'done')
            ->assertJsonPath('documents.state', 'generated');

        $this->assertStringNotContainsString('Tekst tylko dla panelu', $done->getContent());
    }

    public function test_another_devices_report_looks_like_one_that_does_not_exist(): void
    {
        Device::factory()->withToken(self::TOKEN)->create();
        $foreign = Report::factory()->create();

        $theirs = $this->read($foreign->report_uid)->assertValidResponse(404);
        $none = $this->read('0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4')->assertValidResponse(404);
        $this->read('nie-uuid')->assertNotFound();

        $this->assertSame($none->getContent(), $theirs->getContent());
    }

    public function test_it_needs_a_token(): void
    {
        $this->read('0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4', null)->assertValidResponse(401);
    }

    public function test_it_says_that_a_report_is_too_large_to_analyse(): void
    {
        config(['pensec.reports.max_analysis_bytes' => 10]);
        $report = Report::factory()->for(Device::factory()->withToken(self::TOKEN))->create();
        (new ParseReport($report->id))->handle();

        $this->read($report->report_uid)->assertValidResponse(200)
            ->assertJsonPath('processing.state', 'failed')
            ->assertJsonPath('processing.reason', 'report_too_large')
            ->assertJsonPath('documents.reason', 'not_started');
    }
}
