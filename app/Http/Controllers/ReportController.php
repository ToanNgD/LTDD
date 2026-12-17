<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Services\AuditLogService;
use App\Services\MealReportService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(ReportFiltersRequest $request, MealReportService $service): View
    {
        $isAdmin = $request->routeIs('admin.*');
        $report = $service->summary($request->validated(), $isAdmin);
        $report['routePrefix'] = $isAdmin ? 'admin' : 'kitchen';
        $report['canExport'] = $isAdmin;
        $report['dayStats'] = $report['period'] === 'daily' ? $service->dayStats(Carbon::parse($report['startDate'])) : null;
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

    public function export(ReportFiltersRequest $request, MealReportService $service, AuditLogService $auditLog): StreamedResponse
    {
        $report = $service->summary($request->validated(), false);
        $auditLog->log('report', null, 'export_report', $request->user()->id, 'Xuất báo cáo suất ăn '.$report['startDate'].' – '.$report['endDate'].'.', null, $report['filters']);

        return response()->streamDownload(function () use ($report) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Nhân viên', 'Mã nhân viên', 'Phòng ban', 'Số chốt (đang chờ + đã nhận + No-show + hủy sau chốt)', 'Đã nhận', 'No-show', 'Hủy trước chốt', 'Hủy sau chốt', 'Đã nhượng', 'Lượt ghi đè']);
            foreach ($report['rows'] as $row) {
                fputcsv($output, [
                    $row['name'],
                    $row['employee_id'],
                    $row['department'],
                    $row['registered'],
                    $row['checked_in'],
                    $row['no_show'],
                    $row['cancelled_before'],
                    $row['cancelled_after_count'],
                    $row['transferred'],
                    $row['overrides'],
                ]);
            }
            fclose($output);
        }, 'bao-cao-suat-an-'.$report['startDate'].'-'.$report['endDate'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
