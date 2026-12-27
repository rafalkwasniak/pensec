<?php

namespace Tests\Feature\Api\V1;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Jobs\ParseReport;
use App\Models\Device;
use App\Models\Report;
use App\Models\ReportNarrative;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spectator\Spectator;
use Tests\TestCase;

/** GET /reports/{id}: absent unless switched on, and then true to its own contract. */
class ReportProgressTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    protected function tearDown(): void
    {
        unset($_ENV['PENSEC_REPORT_PROGRESS'], $_SERVER['PENSEC_REPORT_PROGRESS']);

        parent::tearDown();
    }

    /** Routes are registered while booting, so the switch has to be set before. */
    private function switchOn(): void
    {
        $_ENV['PENSEC_REPORT_PROGRESS'] = $_SERVER['PENSEC_REPORT_PROGRESS'] = 'true';
        $this->refreshApplication();
        $this->artisan('migrate');
        Spectator::using('openapi-odczyt-stanu.yaml');
    }

    private function read(string $id, ?string $token = self::TOKEN): TestResponse
    {
        return $this->getJson("/api/v1/reports/{$id}", $token === null ? [] : ['Authorization' => "Bearer {$token}"]);
    }

    public function test_the_route_does_not_exist_by_default(): void
    {
        $device = Device::factory()->withToken(self::TOKEN)->create();
        $report = Report::factory()->for($device)->create();

        $this->read($report->report_uid)->assertNotFound()->assertJsonMissing(['code' => 'report_not_found']);
    }

    public function test_it_follows_a_report_from_receipt_to_documents(): void
    {
        $this->switchOn();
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
        $this->switchOn();
        Device::factory()->withToken(self::TOKEN)->create();
        $foreign = Report::factory()->create();

        $theirs = $this->read($foreign->report_uid)->assertValidResponse(404);
        $none = $this->read('0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4')->assertValidResponse(404);
        $this->read('nie-uuid')->assertNotFound();

        $this->assertSame($none->getContent(), $theirs->getContent());
    }

    public function test_it_needs_a_token(): void
    {
        $this->switchOn();

        $this->read('0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4', null)->assertValidResponse(401);
    }
}
