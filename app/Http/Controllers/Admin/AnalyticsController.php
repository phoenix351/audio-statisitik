<?php

namespace App\Http\Controllers\Admin;

use App\Services\AnalyticsExporter;
use App\Services\VisitorAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AnalyticsController extends Controller
{
    public function __construct(
        private VisitorAnalyticsService $analytics,
        private AnalyticsExporter $exporter,
    ) {
        $this->middleware('auth');
        $this->middleware('admin');
    }

    public function index(Request $request)
    {
        $filters = $this->analytics->filtersFromRequest($request);
        $report = $this->analytics->report($filters);

        return view('admin.analytics.index', [
            'report' => $report,
            'filters' => $filters,
            'service' => $this->analytics,
            'query' => $this->analytics->queryParams($filters),
        ]);
    }

    public function export(Request $request)
    {
        $filters = $this->analytics->filtersFromRequest($request);
        $report = $this->analytics->report($filters, 50);
        $name = 'statistik-pengunjung-' . $filters['start']->format('Ymd') . '-' . $filters['end']->format('Ymd');

        if ($request->input('format') === 'csv') {
            return response($this->exporter->csv($report), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $name . '.csv"',
            ]);
        }

        return response($this->exporter->xlsx($report), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $name . '.xlsx"',
        ]);
    }
}
