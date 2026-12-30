<?php

namespace Tests\Feature\Panel;

use App\Enums\ApiErrorCode;
use App\Enums\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    use RefreshDatabase;

    private function guide(): string
    {
        return File::get(resource_path('docs/api.md'));
    }

    public function test_only_an_administrator_reads_and_downloads_it(): void
    {
        $this->get('/panel/api')->assertRedirect('/panel/login');
        $this->get('/panel/api/pdf')->assertRedirect('/panel/login');
    }

    public function test_the_panel_shows_the_guide_with_its_contents_and_downloads(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/panel/api')
            ->assertOk()
            ->assertSee('Dokumentacja API')
            ->assertSee('href="#wyslanie-raportu"', false)
            ->assertSee('id="wyslanie-raportu"', false)
            ->assertSee('href="'.route('panel.api.show').'"', false)
            ->assertSee(route('panel.api.pdf'))
            ->assertSee(route('api.contract'));
    }

    public function test_it_downloads_as_pdf(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get('/panel/api/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('pensec-dokumentacja-api.pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /** The guide is written by hand, so what it promises is held to the code here. */
    public function test_it_names_every_code_status_and_reason(): void
    {
        $guide = $this->guide();

        foreach ([...ApiErrorCode::cases(), ...ReportStatus::cases()] as $case) {
            $this->assertStringContainsString('`'.$case->value.'`', $guide);
        }

        preg_match('/ {4}Reason:.*?example:/s', File::get(base_path('docs/OpenAPI/openapi.yaml')), $reason);
        preg_match_all('/`([a-z]+_[a-z_]+)`/', $reason[0], $codes);
        $this->assertNotEmpty($codes[1]);

        foreach ($codes[1] as $code) {
            $this->assertStringContainsString('| `'.$code.'` |', $guide);
        }
    }

    public function test_its_limits_are_the_configured_ones(): void
    {
        $limits = config('pensec.reports');

        foreach ([
            '| Wysyłanie raportów | '.$limits['rate_limit_per_minute'].' na minutę',
            '| Odczyt stanu | '.$limits['progress_rate_limit_per_minute'].' na minutę',
            '| Największy przyjmowany dokument | '.$limits['max_payload_bytes'] / 1024 / 1024 .' MB',
            '| Największy analizowany dokument | '.$limits['max_analysis_bytes'] / 1024 / 1024 .' MB',
        ] as $line) {
            $this->assertStringContainsString($line, $this->guide());
        }
    }

    public function test_its_json_examples_are_valid(): void
    {
        preg_match_all('/```json\n(.*?)```/s', $this->guide(), $examples);

        $this->assertCount(4, $examples[1]);
        foreach ($examples[1] as $example) {
            $this->assertTrue(json_validate($example), $example);
        }
    }
}
