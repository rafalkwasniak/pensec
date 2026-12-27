<?php

namespace App\Services;

use App\Enums\PayloadFormat;
use App\Enums\ReportStatus;
use App\Exceptions\ReportBelongsToAnotherDevice;
use App\Exceptions\ReportContentDiffers;
use App\Jobs\ParseReport;
use App\Models\Device;
use App\Models\Report;
use App\Support\ScanTime;
use App\Support\UploadedReport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ReportIntake
{
    /**
     * Stores one scan run. Idempotent on the report id: the first submission
     * wins and the same document sent again returns what is already stored. An
     * id taken by another device, or by a different document, is refused.
     *
     * The document is written as gzip to a scratch name first and renamed into
     * place only once its row exists, so a file under a report's name always
     * belongs to that report.
     *
     * @return array{report: Report, stored: bool}
     *
     * @throws ReportBelongsToAnotherDevice
     * @throws ReportContentDiffers
     */
    public function store(Device $device, string $reportUid, UploadedReport $upload, ?string $sourceIp): array
    {
        $existing = Report::where('report_uid', $reportUid)->first();

        if ($existing !== null) {
            return $this->repeated($existing, $device, $upload);
        }

        $disk = Storage::disk('local');
        $scratch = 'reports/incoming/'.Str::uuid().'.json.gz';
        $disk->makeDirectory('reports/incoming');

        // Through the zlib wrapper rather than gzencode(), which would hold a
        // compressed copy of the whole document in memory as well. A short
        // write - a full disk - would otherwise store a truncated file under a
        // checksum that describes the whole one.
        $written = file_put_contents('compress.zlib://'.$disk->path($scratch), $upload->document);

        if ($written !== $upload->bytes()) {
            $disk->delete($scratch);

            throw new RuntimeException("Could not write the document of report {$reportUid} to {$scratch}.");
        }

        try {
            $report = DB::transaction(function () use ($device, $reportUid, $upload, $sourceIp, $disk, $scratch): Report {
                $report = Report::create([
                    'device_id' => $device->id,
                    'report_uid' => $reportUid,
                    'status' => ReportStatus::Received,
                    'received_at' => now(),
                    'scanned_at' => ScanTime::parse($upload->scanTime),
                    'payload_bytes' => $upload->bytes(),
                    'payload_sha256' => $upload->sha256,
                    'payload_path' => Report::payloadPathFor($reportUid),
                    'payload_format' => PayloadFormat::Submission,
                    'source_ip' => $sourceIp,
                ]);

                // The local disk does not throw; a failed move must, or the row
                // commits pointing at nothing and the probe is told "stored".
                if (! $disk->move($scratch, $report->payload_path)) {
                    throw new RuntimeException("Could not move the document of report {$reportUid} into {$report->payload_path}.");
                }

                return $report;
            });
        } catch (QueryException $exception) {
            // Two submissions of the same run raced past the lookup above. The
            // unique index settled it; whoever lost reads the winner's row.
            $winner = Report::where('report_uid', $reportUid)->first();

            if ($winner === null) {
                throw $exception;
            }

            return $this->repeated($winner, $device, $upload);
        } finally {
            // Gone already when the report was stored; left behind otherwise.
            $disk->delete($scratch);
        }

        // Only the genuinely new row gets a parse. Duplicates and the loser of a
        // race returned earlier, so a report is never parsed twice from intake.
        // Dispatched after the transaction has committed, so the row and its
        // moved file are durable before the job can run.
        ParseReport::dispatch($report->id);

        return ['report' => $report, 'stored' => true];
    }

    /**
     * An id that is already taken. The same device sending the same document
     * gets its stored report back; different content is noted for the
     * administrator and refused.
     *
     * @return array{report: Report, stored: false}
     */
    private function repeated(Report $report, Device $device, UploadedReport $upload): array
    {
        if ($report->device_id !== $device->id) {
            Log::warning('Report id already used by another device', [
                'report_id' => $report->id,
                'sent_by_device_id' => $device->id,
            ]);

            throw new ReportBelongsToAnotherDevice;
        }

        if ($report->payload_sha256 !== $upload->sha256) {
            // The note is ours alone: failing to write it must not turn a
            // clear refusal into a 500 the probe would retry.
            // Past the model, so updated_at keeps saying when processing moved.
            rescue(fn () => Report::whereKey($report->id)->toBase()->update([
                'conflict_count' => DB::raw('conflict_count + 1'),
                'conflict_at' => now(),
                'conflict_bytes' => $upload->bytes(),
                'conflict_sha256' => $upload->sha256,
            ]));

            // The older format was re-encoded before it was hashed, so there a
            // faithful retry looks different too and must not be refused.
            if ($report->payload_format === PayloadFormat::Submission) {
                throw new ReportContentDiffers;
            }
        }

        return ['report' => $report, 'stored' => false];
    }
}
