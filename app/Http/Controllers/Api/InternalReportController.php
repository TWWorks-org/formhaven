<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiIndex;
use App\Support\BusinessReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/internal/hq-report/business?start=<ms>&end=<ms>: the operator's read-only business numbers
 * (App\Support\BusinessReport). Bearer token from HQ_REPORT_TOKEN. With no token set, or a wrong one,
 * it answers exactly like an unknown /api path, so it does not announce itself. Reads only.
 */
class InternalReportController extends Controller
{
    /** The longest range one request may ask for. */
    public const MAX_DAYS = 400;

    public function business(Request $request, BusinessReport $report): JsonResponse
    {
        $token = (string) config('services.internal_report.token');

        if ($token === '' || ! hash_equals($token, (string) $request->bearerToken())) {
            // The same response, headers included, as the /api fallback.
            return ApiIndex::notFound();
        }

        $end = $this->millis($request->query('end'));
        $start = $this->millis($request->query('start'));

        if ($end === false || $start === false) {
            return $this->invalid('start and end must be Unix times in milliseconds.');
        }

        $end ??= (int) now()->getTimestampMs();
        $start ??= $end - 30 * 86_400_000;

        if ($start >= $end) {
            return $this->invalid('start must be before end.');
        }

        if ($end - $start > self::MAX_DAYS * 86_400_000) {
            return $this->invalid('The range may be at most '.self::MAX_DAYS.' days.');
        }

        return $this->noStore(response()->json($report->build(
            CarbonImmutable::createFromTimestampMs($start, 'UTC'),
            CarbonImmutable::createFromTimestampMs($end, 'UTC'),
        )));
    }

    /** Null when absent, false when not a whole number of milliseconds. */
    private function millis(mixed $value): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) && preg_match('/^\d{1,15}$/', $value) ? (int) $value : false;
    }

    private function invalid(string $message): JsonResponse
    {
        return $this->noStore(response()->json(['message' => $message, 'code' => 'INVALID_RANGE'], 422));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'no-store');
    }
}
