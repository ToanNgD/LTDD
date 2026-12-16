<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Services\MealReportService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(ReportFiltersRequest $request, MealReportService $service): View
    {
        $month = $request->validated('month') ?? now()->format('Y-m');

        return view('reports.index', $service->monthlySummary($month));
    }

    public function export(ReportFiltersRequest $request, MealReportService $service): StreamedResponse
    {
        $month = $request->validated('month') ?? now()->format('Y-m');
        $report = $service->monthlySummary($month);

        return response()->streamDownload(function () use ($report) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Nhân viên', 'Mã nhân viên', 'Phòng ban', 'Đăng ký hiệu lực', 'Check-in', 'No-show', 'Đã hủy', 'Hủy sau chốt']);
            foreach ($report['rows'] as $row) {
                fputcsv($output, [
                    $row['name'],
                    $row['employee_id'],
                    $row['department'],
                    $row['registered'],
                    $row['checked_in'],
                    $row['no_show'],
                    $row['cancelled'],
                    $row['cancelled_after_count'],
                ]);
            }
            fclose($output);
        }, "bao-cao-suat-an-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
