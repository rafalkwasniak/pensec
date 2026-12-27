<?php

namespace Tests\Feature;

use App\Enums\NarrativeStatus;
use App\Enums\NarrativeVariant;
use App\Jobs\GenerateReportNarrative;
use App\Models\Report;
use App\Models\ReportNarrative;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EnablesAi;
use Tests\TestCase;

/** A guide too long for one answer is written in parts, each paid for once. */
class RepairGuideTest extends TestCase
{
    use EnablesAi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.deepseek.key' => 'test-key']);
        $this->enableAi();
    }

    private function reportWithProblems(int $count): Report
    {
        return Report::factory()->withDocument([
            'hosts' => ['192.0.2.20'],
            'device_security_posture' => ['192.0.2.20' => ['findings' => array_map(
                fn (int $n): array => ['severity' => 'high', 'title' => "Problem numer {$n}"],
                range(1, $count),
            )]],
        ])->create();
    }

    /** @param list<int> $skip numbers the model leaves out */
    private function fakeSteps(array $skip = []): void
    {
        Http::fake(['api.deepseek.com/*' => function (Request $request) use ($skip) {
            preg_match_all('/^USTERKA (\d+)/m', $request['messages'][1]['content'], $asked);
            $blocks = array_map(fn (string $n): string => "### KROK: {$n}\nNaprawa {$n}.", array_diff($asked[1], array_map(strval(...), $skip)));

            return Http::response([
                'model' => 'deepseek-flash',
                'choices' => [['message' => ['content' => implode("\n\n", $blocks)], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100],
            ]);
        }]);
    }

    private function guide(Report $report): ReportNarrative
    {
        GenerateReportNarrative::dispatchSync($report->id, NarrativeVariant::Technician);

        return $report->fresh()->narrative(NarrativeVariant::Technician);
    }

    public function test_a_long_guide_is_written_in_parts_and_put_together(): void
    {
        $this->fakeSteps();

        $guide = $this->guide($this->reportWithProblems(20));

        Http::assertSentCount(2);
        $this->assertSame(NarrativeStatus::Ready, $guide->status);
        $this->assertFalse($guide->isPartial());
        $this->assertStringContainsString('Naprawa 1.', $guide->content);
        $this->assertStringContainsString('Naprawa 20.', $guide->content);
        $this->assertSame(200, $guide->input_tokens);
    }

    public function test_filling_in_a_partial_guide_asks_only_for_what_is_missing(): void
    {
        $this->actingAs(User::factory()->create());
        $this->fakeSteps(skip: [3]);
        $report = $this->reportWithProblems(20);

        $guide = $this->guide($report);
        $this->assertTrue($guide->isPartial());
        $this->get("/panel/reports/{$report->id}")->assertSee('Uzupełnij brakujące');

        $asked = [];
        Http::swap(new Factory);
        Http::fake(['api.deepseek.com/*' => function (Request $request) use (&$asked) {
            preg_match_all('/^USTERKA (\d+)/m', $request['messages'][1]['content'], $found);
            $asked = $found[1];

            return Http::response([
                'choices' => [['message' => ['content' => "### KROK: 3\nNaprawa 3."], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 10],
            ]);
        }]);

        $this->post("/panel/reports/{$report->id}/narrative/technician")->assertRedirect();

        $guide = $report->fresh()->narrative(NarrativeVariant::Technician);
        $this->assertSame(['3'], $asked);
        $this->assertFalse($guide->isPartial());
        $this->assertStringContainsString('Naprawa 3.', $guide->content);
        $this->assertStringContainsString('Naprawa 20.', $guide->content);
    }

    public function test_nothing_to_repair_costs_nothing(): void
    {
        Http::fake();

        $guide = $this->guide(Report::factory()->create());

        Http::assertNothingSent();
        $this->assertSame(NarrativeStatus::Ready, $guide->status);
    }
}
