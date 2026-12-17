<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Services\MealReportService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(ReportFiltersRequest $request, MealReportService $service): View
    {
        $report = $service->summary($request->validated());
        $allRows = $report['rows'];
        $perPage = 15;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $report['employeeCount'] = $allRows->count();
        $report['rows'] = new LengthAwarePaginator(
            $allRows->forPage($currentPage, $perPage)->values(),
            $allRows->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ],
        );

        return view('reports.index', $report);
    }

    public function export(ReportFiltersRequest $request, MealReportService $service): StreamedResponse
    {
        $report = $service->summary($request->validated());

        return response()->streamDownload(function () use ($report) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Nhân viên', 'Mã nhân viên', 'Phòng ban', 'Đăng ký hiệu lực', 'Check-in', 'No-show', 'Đã hủy', 'Đã chuyển nhượng', 'Hủy sau chốt']);
            foreach ($report['rows'] as $row) {
                fputcsv($output, [
                    $row['name'],
                    $row['employee_id'],
                    $row['department'],
                    $row['registered'],
                    $row['checked_in'],
                    $row['no_show'],
                    $row['cancelled'],
                    $row['transferred'],
                    $row['cancelled_after_count'],
                ]);
            }
            fclose($output);
        }, 'bao-cao-suat-an-'.$report['startDate'].'-'.$report['endDate'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
