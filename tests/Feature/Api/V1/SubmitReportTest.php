<?php

namespace Tests\Feature\Api\V1;

use App\Enums\PayloadFormat;
use App\Enums\ReportStatus;
use App\Jobs\ParseReport;
use App\Models\Device;
use App\Models\Report;
use App\Services\ReportFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spectator\Spectator;
use Tests\TestCase;

class SubmitReportTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    private const REPORT_ID = '0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4';

    protected function setUp(): void
    {
        parent::setUp();

        Spectator::using('openapi.yaml');

        // Intake dispatches ParseReport. Under the sync queue a test uses, it
        // would otherwise run inline and flip a just-stored report to `parsed`
        // before these tests read it. Faked here so storage stays observable;
        // the parse itself is exercised in ParseReportTest and the one test
        // below that runs the job by hand.
        Queue::fake();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $reportId = self::REPORT_ID): array
    {
        return [
            'report_id' => $reportId,
            'report' => [
                'scan_time' => '2026-08-16 13:38:12',
                'orchestrator_ip' => '192.168.0.107',
                'discovered_hosts_count' => 1,
                'hosts' => ['192.168.0.1'],
                'nuclei_results' => [],
            ],
        ];
    }

    private function activeDevice(): Device
    {
        return Device::factory()->withToken(self::TOKEN)->create();
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function submit(?array $payload = null, ?string $token = self::TOKEN): TestResponse
    {
        return $this->send(json_encode($payload ?? $this->payload()), token: $token);
    }

    /**
     * Sends a body exactly as given, the way a probe does - bytes, not an array
     * a test client re-encodes on its way out.
     */
    private function send(string $body, ?string $encoding = null, ?string $token = self::TOKEN): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        if ($encoding !== null) {
            $server['HTTP_CONTENT_ENCODING'] = $encoding;
        }

        return $this->call('POST', '/api/v1/reports', [], [], [], $server, $body);
    }

    private function storedDocument(?Report $report = null): string
    {
        return gzdecode(Storage::disk('local')->get(($report ?? Report::sole())->payload_path));
    }

    public function test_it_stores_a_submitted_report(): void
    {
        $device = $this->activeDevice();

        $response = $this->submit();

        $response->assertValidRequest()
            ->assertValidResponse(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.report_id', self::REPORT_ID)
            ->assertJsonPath('data.status', ReportStatus::Received->value);

        $report = Report::sole();

        $this->assertSame($device->id, $report->device_id);
        $this->assertSame(self::REPORT_ID, $report->report_uid);
        $this->assertSame(ReportStatus::Received, $report->status);

        // A newly stored report is queued for analysis exactly once.
        Queue::assertPushed(ParseReport::class, 1);
    }

    public function test_a_parsed_report_still_satisfies_the_contract(): void
    {
        $this->activeDevice();

        $this->submit()->assertValidResponse(201);

        // Run the parse by hand (the queue is faked) so the report reaches the
        // `parsed` status, then prove the idempotent re-submit still returns a
        // card the contract accepts - the grown ReportStatus enum in use.
        (new ParseReport(Report::sole()->id))->handle();

        $this->assertSame(ReportStatus::Parsed, Report::sole()->status);

        $this->submit()
            ->assertValidResponse(200)
            ->assertJsonPath('data.status', ReportStatus::Parsed->value);
    }

    public function test_it_stores_the_body_exactly_as_sent_alongside_its_checksum(): void
    {
        $this->activeDevice();

        // Whitespace and escaping a re-encoding would normalise away.
        $body = "{\n  \"report_id\": \"".self::REPORT_ID."\",\n  \"report\": {\"scan_time\": \"2026-08-16 13:38:12\", \"path\": \"\\/opt\\/rpi\"}\n}\n";

        $this->send($body)->assertValidResponse(201)
            ->assertJsonPath('data.payload_bytes', strlen($body))
            ->assertJsonPath('data.payload_sha256', hash('sha256', $body));

        $report = Report::sole();

        $this->assertSame($body, $this->storedDocument());
        $this->assertSame(PayloadFormat::Submission, $report->payload_format);
        $this->assertSame(['scan_time' => '2026-08-16 13:38:12', 'path' => '/opt/rpi'], $report->document());
    }

    public function test_it_accepts_a_gzip_compressed_body(): void
    {
        $this->activeDevice();

        $body = json_encode($this->payload());

        $this->send(gzencode($body), 'gzip')
            ->assertValidResponse(201)
            ->assertJsonPath('data.payload_bytes', strlen($body))
            ->assertJsonPath('data.payload_sha256', hash('sha256', $body));

        // Compression is transport only: what is kept is the uncompressed body.
        $this->assertSame($body, $this->storedDocument());
        $this->assertSame('2026-08-16 11:38:12', Report::sole()->scanned_at->toDateTimeString());
    }

    public function test_an_identity_encoding_is_a_plain_body(): void
    {
        $this->activeDevice();

        $this->send(json_encode($this->payload()), 'identity')->assertValidResponse(201);
    }

    public function test_it_refuses_an_encoding_other_than_gzip(): void
    {
        $this->activeDevice();

        $this->send(json_encode($this->payload()), 'br')
            ->assertValidResponse(415)
            ->assertJsonPath('code', 'unsupported_encoding');

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_body_that_does_not_decompress(): void
    {
        $this->activeDevice();

        $this->send('this is not gzip', 'gzip')
            ->assertValidResponse(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['body']]);

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_gzip_stream_cut_off_mid_way(): void
    {
        $this->activeDevice();

        $whole = gzencode(json_encode($this->payload()).str_repeat(' ', 4096));

        $this->send(substr($whole, 0, intdiv(strlen($whole), 2)), 'gzip')
            ->assertValidResponse(422)
            ->assertJsonStructure(['errors' => ['body']]);

        $this->assertSame(0, Report::count());
    }

    public function test_a_gzip_body_of_several_members_is_read_whole(): void
    {
        $this->activeDevice();

        $body = json_encode($this->payload());
        [$head, $tail] = [substr($body, 0, 40), substr($body, 40)];

        $this->send(gzencode($head).gzencode($tail), 'gzip')
            ->assertValidResponse(201)
            ->assertJsonPath('data.payload_bytes', strlen($body));

        $this->assertSame($body, $this->storedDocument());
    }

    public function test_bytes_after_the_end_of_the_gzip_stream_are_refused(): void
    {
        $this->activeDevice();

        $this->send(gzencode(json_encode($this->payload())).'garbage', 'gzip')
            ->assertValidResponse(422)
            ->assertJsonStructure(['errors' => ['body']]);

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_body_that_is_not_json(): void
    {
        $this->activeDevice();

        $this->send('{"report_id": "'.self::REPORT_ID.'", "report": {')
            ->assertValidResponse(422)
            ->assertJsonStructure(['errors' => ['body']]);

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_body_that_is_a_json_list(): void
    {
        $this->activeDevice();

        $this->send('[{"report_id": "'.self::REPORT_ID.'"}]')
            ->assertValidResponse(422)
            ->assertJsonStructure(['errors' => ['body']]);

        $this->assertSame(0, Report::count());
    }

    public function test_it_records_when_the_scan_ran(): void
    {
        $this->activeDevice();

        $this->submit()->assertValidResponse(201);

        // 13:38:12 on the probe's own clock, kept as UTC so it can be compared
        // with received_at without anyone having to remember the offset.
        $this->assertSame('2026-08-16 11:38:12', Report::sole()->scanned_at->toDateTimeString());
    }

    public function test_a_report_without_a_readable_scan_time_is_still_stored(): void
    {
        $this->activeDevice();

        $payload = $this->payload();
        $payload['report']['scan_time'] = 'kiedys';

        $this->submit($payload)->assertValidRequest()->assertValidResponse(201);

        $report = Report::sole();

        $this->assertNull($report->scanned_at);
        $this->assertNull($report->deliverySeconds());
        $this->assertSame($payload['report'], $report->document());
    }

    public function test_it_records_when_the_device_last_reported(): void
    {
        $device = $this->activeDevice();

        $this->assertNull($device->last_seen_at);

        $this->submit()->assertValidResponse(201);

        $this->assertNotNull($device->fresh()->last_seen_at);
    }

    public function test_a_repeated_report_id_is_accepted_without_storing_it_twice(): void
    {
        $this->activeDevice();

        $this->submit()->assertValidResponse(201);

        $second = $this->submit();

        $second->assertValidRequest()
            ->assertValidResponse(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.report_id', self::REPORT_ID);

        $this->assertSame(1, Report::count());
        $this->assertSame([Report::sole()->payload_path], Storage::disk('local')->allFiles());
    }

    public function test_a_repeated_report_id_keeps_the_document_stored_first(): void
    {
        $this->activeDevice();

        $this->submit()->assertValidResponse(201);
        $stored = $this->storedDocument();

        $changed = $this->payload();
        $changed['report']['discovered_hosts_count'] = 99;

        // An id names one document. A 200 here would tell the probe its later
        // document was delivered, when it is stored nowhere.
        $this->submit($changed)
            ->assertValidRequest()
            ->assertValidResponse(409)
            ->assertExactJson([
                'success' => false,
                'code' => 'report_content_conflict',
                'message' => 'A different document is already stored under this report id.',
            ]);

        $this->assertSame($stored, $this->storedDocument());
    }

    public function test_different_content_under_a_used_id_is_noted_for_the_administrator(): void
    {
        $this->activeDevice();
        $this->submit()->assertValidResponse(201);
        $this->submit()->assertValidResponse(200);

        $this->assertSame(0, Report::sole()->conflict_count, 'the same bytes again are a plain retry');

        $changed = $this->payload();
        $changed['report']['discovered_hosts_count'] = 99;
        $this->submit($changed)->assertValidResponse(409);
        $this->submit($changed)->assertValidResponse(409);

        $report = Report::sole();
        $this->assertSame(2, $report->conflict_count);
        $this->assertSame(hash('sha256', json_encode($changed)), $report->conflict_sha256);
        $this->assertSame(strlen(json_encode($changed)), $report->conflict_bytes);
        $this->assertNotNull($report->conflict_at);
    }

    public function test_a_retry_after_a_conflict_still_finds_the_stored_document(): void
    {
        $this->activeDevice();
        $first = $this->submit()->assertValidResponse(201)->json('data');

        $changed = $this->payload();
        $changed['report']['discovered_hosts_count'] = 99;
        $this->submit($changed)->assertValidResponse(409);

        $this->submit()->assertValidResponse(200)
            ->assertJsonPath('data.payload_sha256', $first['payload_sha256']);
    }

    public function test_a_report_in_the_older_format_is_not_refused_on_a_retry(): void
    {
        // Its checksum is of the re-encoded document, so even the same bytes
        // sent again look different.
        $device = $this->activeDevice();
        Report::factory()->for($device)->create(['report_uid' => self::REPORT_ID]);

        $this->submit()->assertValidResponse(200);
    }

    public function test_a_report_id_used_by_another_device_is_refused_and_discloses_nothing(): void
    {
        $this->activeDevice();
        $first = $this->submit()->assertValidResponse(201)->json('data');
        $stored = $this->storedDocument();

        $otherToken = str_repeat('b', 64);
        Device::factory()->withToken($otherToken)->create();

        $response = $this->submit(token: $otherToken)
            ->assertValidRequest()
            ->assertValidResponse(409)
            ->assertExactJson([
                'success' => false,
                'code' => 'report_id_conflict',
                'message' => 'This report id is already in use.',
            ]);

        $this->assertStringNotContainsString($first['payload_sha256'], $response->getContent());
        $this->assertSame(0, Report::sole()->conflict_count);
        $this->assertSame($stored, $this->storedDocument());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    /**
     * A report whose file could not be put in place must not be acknowledged:
     * the probe deletes what it was told is stored.
     */
    public function test_a_document_that_cannot_be_stored_is_not_acknowledged(): void
    {
        $this->activeDevice();

        // A directory where the file has to go makes the move fail.
        Storage::disk('local')->makeDirectory(Report::payloadPathFor(self::REPORT_ID).'/blocked');

        $this->submit()
            ->assertValidResponse(500)
            ->assertJsonPath('code', 'server_error');

        $this->assertSame(0, Report::count());
        $this->assertSame([], Storage::disk('local')->files('reports/incoming'));
    }

    public function test_a_second_run_of_the_same_device_is_a_separate_report(): void
    {
        $this->activeDevice();

        $this->submit()->assertValidResponse(201);
        $this->submit($this->payload('7c9e6679-7425-40de-944b-e07fc1f90ae7'))->assertValidResponse(201);

        $this->assertSame(2, Report::count());
    }

    public function test_it_rejects_a_request_without_a_token(): void
    {
        $this->activeDevice();

        $this->submit(token: null)
            ->assertValidResponse(401)
            ->assertJsonPath('code', 'device_token_missing');

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_an_unknown_token(): void
    {
        $this->activeDevice();

        $this->submit(token: str_repeat('f', 64))
            ->assertValidResponse(401)
            ->assertJsonPath('code', 'device_token_invalid');

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_disabled_device(): void
    {
        Device::factory()->withToken(self::TOKEN)->disabled()->create();

        $this->submit()
            ->assertValidResponse(403)
            ->assertJsonPath('code', 'device_disabled');

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_report_id_that_is_not_a_uuid(): void
    {
        $this->activeDevice();

        $this->submit($this->payload('not-a-uuid'))
            ->assertValidResponse(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['report_id']]);

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_missing_report(): void
    {
        $this->activeDevice();

        $this->submit(['report_id' => self::REPORT_ID])
            ->assertValidResponse(422)
            ->assertJsonPath('code', 'validation_failed');

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_report_that_is_a_json_list(): void
    {
        $this->activeDevice();

        $this->submit(['report_id' => self::REPORT_ID, 'report' => ['first', 'second']])
            ->assertValidResponse(422)
            ->assertJsonPath('code', 'validation_failed');

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_report_id_that_is_not_a_string(): void
    {
        $this->activeDevice();

        $this->send('{"report_id": 12345, "report": {}}')
            ->assertValidResponse(422)
            ->assertJsonStructure(['errors' => ['report_id']]);

        $this->assertSame(0, Report::count());
    }

    public function test_it_rejects_a_report_larger_than_the_configured_limit(): void
    {
        config(['pensec.reports.max_payload_bytes' => 1024]);

        $this->activeDevice();

        $oversized = $this->payload();
        $oversized['report']['filler'] = str_repeat('x', 2048);

        $this->submit($oversized)
            ->assertValidResponse(413)
            ->assertJsonPath('code', 'payload_too_large');

        $this->assertSame(0, Report::count());
    }

    public function test_a_body_beyond_what_php_accepts_still_answers_in_the_envelope(): void
    {
        $this->activeDevice();

        $this->call('POST', '/api/v1/reports', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => (string) (2 * 1024 * 1024 * 1024),
            'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN,
            'HTTP_ACCEPT' => 'application/json',
        ], '{}')
            ->assertValidResponse(413)
            ->assertJsonPath('code', 'payload_too_large');
    }

    public function test_the_limit_applies_to_the_uncompressed_document(): void
    {
        config(['pensec.reports.max_payload_bytes' => 64 * 1024]);

        $this->activeDevice();

        // A megabyte of one character gzips to about a kilobyte: small on the
        // wire, sixteen times the limit once inflated.
        $bomb = $this->payload();
        $bomb['report']['filler'] = str_repeat('x', 1024 * 1024);
        $compressed = gzencode(json_encode($bomb), 9);

        $this->assertLessThan(64 * 1024, strlen($compressed));

        $this->send($compressed, 'gzip')
            ->assertValidResponse(413)
            ->assertJsonPath('code', 'payload_too_large');

        $this->assertSame(0, Report::count());
    }

    /**
     * The reason this endpoint was rebuilt. A whole json_decode costs about 5.6
     * times the document, and the old path decoded it twice: a 40 MB report
     * needed well over 500 MB and died at memory_limit. Read as a stream and
     * never decoded, it costs the body plus a small, fixed overhead.
     */
    public function test_a_large_report_is_stored_without_decoding_it(): void
    {
        $this->activeDevice();

        $finding = ['template-id' => 'http-missing-security-headers', 'host' => '192.168.0.1', 'matched-at' => 'http://192.168.0.1:80', 'info' => ['severity' => 'info', 'name' => 'HTTP Missing Security Headers']];
        $findings = '['.implode(',', array_fill(0, 240_000, json_encode($finding))).']';
        $body = '{"report_id":"'.self::REPORT_ID.'","report":{"scan_time":"2026-08-16 13:38:12","nuclei_results":{"findings":'.$findings.'}}}';
        unset($findings);

        $this->assertGreaterThan(35 * 1024 * 1024, strlen($body));

        $compressed = gzencode($body, 1);
        $sha256 = hash('sha256', $body);
        $bytes = strlen($body);
        unset($body);

        $before = memory_get_usage();
        memory_reset_peak_usage();

        $this->send($compressed, 'gzip')
            ->assertValidResponse(201)
            ->assertJsonPath('data.payload_bytes', $bytes)
            ->assertJsonPath('data.payload_sha256', $sha256);

        $this->assertLessThan(2 * $bytes, memory_get_peak_usage() - $before);
        $this->assertSame('2026-08-16 11:38:12', Report::sole()->scanned_at->toDateTimeString());
    }

    /**
     * The probe ships a schema-3 handoff fixture (docs/report-contract-v3.md)
     * and asks the backend to keep it in its own tests. Submitted under a fresh
     * run id, it must be accepted, stored byte-for-byte, and read back into
     * facts without error - the whole v3 report shape exercised end to end.
     */
    public function test_it_accepts_and_reads_the_probe_schema_v3_fixture(): void
    {
        $device = $this->activeDevice();

        $fixture = json_decode((string) file_get_contents(base_path('tests/fixtures/schema-v3-backend-request.json')), true);
        $body = json_encode(['report_id' => self::REPORT_ID, 'report' => $fixture['report']]);

        // The body goes up gzip-compressed, so Spectator cannot read it as the
        // request JSON schema; the response is what the contract is asserted on.
        $this->send(gzencode($body), 'gzip')
            ->assertValidResponse(201)
            ->assertJsonPath('data.payload_sha256', hash('sha256', $body));

        $report = Report::sole();

        $this->assertSame($body, $this->storedDocument());
        $this->assertSame(PayloadFormat::Submission, $report->payload_format);

        // Facts derive from the stored v3 document without decoding it whole.
        $facts = ReportFacts::forReport($report);
        $this->assertSame('3.0', $report->document()['schema_version']);
        $this->assertIsArray($facts['findings']);
        $this->assertArrayHasKey('nuclei_results', $facts['exposure']);
    }

    public function test_it_throttles_a_device_that_submits_too_often(): void
    {
        config(['pensec.reports.rate_limit_per_minute' => 2]);

        $this->activeDevice();

        $this->submit($this->payload('11111111-1111-4111-8111-111111111111'))->assertValidResponse(201);
        $this->submit($this->payload('22222222-2222-4222-8222-222222222222'))->assertValidResponse(201);

        $this->submit($this->payload('33333333-3333-4333-8333-333333333333'))
            ->assertValidResponse(429)
            ->assertJsonPath('code', 'rate_limit_exceeded');

        $this->assertSame(2, Report::count());
    }
}
