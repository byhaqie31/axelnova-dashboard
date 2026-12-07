<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\SearchConsoleStat;
use App\Services\Analytics\MonthlyReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The month-by-month analytics page (docs/global/ANALYTICS.md):
 *
 *   GET /v1/admin/analytics/report?month=2026-12   one month, our counter + Google
 *   GET /v1/admin/analytics/history?months=12       the monthly history table
 *   GET /v1/admin/analytics/search?month=&type=web|discover&dimension=query|page|country|device&page=
 *
 * `month` defaults to the current month; a future month is refused.
 */
class AnalyticsReportController extends Controller
{
    public function __construct(private readonly MonthlyReport $report) {}

    public function report(Request $request): JsonResponse
    {
        $month = $this->month($request);

        return response()->json($this->report->month($month) + [
            'months' => $this->report->months(),
            'search_status' => MonthlyReport::searchStatus(),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $data = $request->validate(['months' => ['nullable', 'integer', 'min:3', 'max:24']]);

        return response()->json(['months' => $this->report->history((int) ($data['months'] ?? 12))]);
    }

    public function search(Request $request): JsonResponse
    {
        $type = (string) $request->query('type', 'web');
        $data = $request->validate([
            'type' => ['nullable', Rule::in(SearchConsoleStat::TYPES)],
            'dimension' => ['nullable', Rule::in(array_diff(SearchConsoleStat::DIMENSIONS[in_array($type, SearchConsoleStat::TYPES, true) ? $type : 'web'], ['total']))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $default = $type === 'discover' ? 'page' : 'query';

        return response()->json($this->report->search(
            $this->month($request),
            $data['type'] ?? 'web',
            $data['dimension'] ?? $default,
            (int) ($data['page'] ?? 1),
        ) + ['status' => MonthlyReport::searchStatus()]);
    }

    private function month(Request $request): CarbonImmutable
    {
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
        ]);

        return isset($data['month'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay()
            : CarbonImmutable::now()->startOfMonth();
    }
}
