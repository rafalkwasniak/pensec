<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateDevice;
use App\Models\Report;
use App\Services\ReportProgress;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Switched off unless `pensec.reports.progress_enabled` is set. */
class ReportProgressController extends Controller
{
    public function show(Request $request, string $reportUid): JsonResponse
    {
        $report = Report::where('report_uid', $reportUid)
            ->where('device_id', AuthenticateDevice::device($request)->id)
            ->first();

        // Unknown, malformed and somebody else's id all look the same.
        if ($report === null) {
            return ApiResponse::error(ApiErrorCode::ReportNotFound, __('api.errors.report_not_found'), 404);
        }

        // Without the envelope, as agreed for this operation.
        return response()->json(ReportProgress::of($report));
    }
}
