<?php

namespace App\Http\Controllers;

use App\Http\Requests\Menus\PreviewMenuImportRequest;
use App\Http\Requests\Menus\StoreMenuBatchRequest;
use App\Services\MenuFileImportService;
use App\Services\MenuService;
use App\Services\ServiceCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MenuBatchController extends Controller
{
    /**
     * UC-3.2 bước 7–9: lưu Nháp từng ngày hợp lệ, báo kết quả từng ngày. "Lưu và gửi duyệt" (Luồng con 2) không gửi ngay
     * mà mở hộp thoại xác nhận gửi duyệt (UC-3.4 bước 3) cho các ngày vừa lưu thành công.
     */
    public function store(StoreMenuBatchRequest $request, MenuService $service): RedirectResponse
    {
        $rows = $request->validated('menus');
        $result = $service->saveBatch($request->user(), $rows);
        $results = collect($result['saved'])->map(fn ($menu) => ['date' => $menu->serve_date->toDateString(), 'ok' => true, 'message' => 'Đã lưu ở trạng thái Nháp'])
            ->concat(collect($result['failed'])->map(fn (array $failure) => ['date' => $failure['date'], 'ok' => false, 'message' => $failure['message']]))
            ->sortBy(fn (array $row) => $row['date'] ?? '')->values()->all();

        if ($result['saved']->isEmpty()) {
            $errors = collect($result['failed'])->mapWithKeys(fn (array $failure) => ['menus.'.$failure['index'].'.menu_date' => $failure['message']])->all();

            return back()->withInput()->withErrors($errors)->with('menu_results', $results)
                ->with('warning', 'Không lưu được ngày nào. Vui lòng xem lý do tại từng ngày.');
        }

        $savedDates = $result['saved']->map(fn ($menu) => $menu->serve_date->toDateString())->values()->all();
        $summary = 'Đã lưu nháp '.count($savedDates).' ngày'.($result['failed'] !== [] ? '; không lưu '.count($result['failed']).' ngày (xem lý do từng ngày).' : '.');
        $redirect = redirect()->route('kitchen.screens.show', 'menu')->with('menu_results', $results)
            ->with($result['failed'] === [] ? 'success' : 'warning', $summary);

        return $request->boolean('submit_now')
            ? $redirect->with('menu_confirm_dates', $savedDates)
            : $redirect;
    }

    public function preview(PreviewMenuImportRequest $request, MenuFileImportService $importer, MenuService $menus): View
    {
        $rows = $importer->parse($request->file('file'));
        Validator::make(['menus' => $rows], StoreMenuBatchRequest::menuRules(), (new StoreMenuBatchRequest)->messages())->validate();
        // Xem trước: báo lý do theo từng ngày; khi lưu, hệ thống chỉ lưu các ngày hợp lệ.
        $rowErrors = collect($rows)->map(fn (array $row) => $menus->newMenuDateError($row['menu_date'] ?? null))->filter()->all();

        return view('menus.import-preview', ['batchRows' => $rows, 'rowErrors' => $rowErrors, 'creationWindow' => $menus->creationWindow()]);
    }

    public function template(Request $request): StreamedResponse
    {
        $request->validate(['format' => ['nullable', 'in:csv,xlsx']]);
        // Mẫu chỉ gồm các ngày phục vụ của tuần kế tiếp (mặc định Thứ Hai – Thứ Bảy).
        $calendar = app(ServiceCalendarService::class);
        $dates = collect(range(0, 6))->map(fn (int $offset) => now()->next('Monday')->addDays($offset))
            ->filter(fn ($date) => $calendar->isOpen($date))->map(fn ($date) => $date->toDateString())->values()->all();
        if ($request->query('format') === 'xlsx') {
            return response()->streamDownload(function () use ($dates): void {
                $writer = new Writer;
                $writer->openToFile('php://output');
                try {
                    $writer->addRow(Row::fromValues(['ngay', 'mon_an', 'ghi_chu']));
                    foreach ($dates as $date) {
                        $writer->addRow(Row::fromValues([$date, 'Cơm; món mặn; rau; canh', '']));
                    }
                } finally {
                    $writer->close();
                }
            }, 'mau-thuc-don.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($dates): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ngay', 'mon_an', 'ghi_chu'], ',', '"', '');
            foreach ($dates as $date) {
                fputcsv($handle, [$date, 'Cơm; món mặn; rau; canh', ''], ',', '"', '');
            }
            fclose($handle);
        }, 'mau-thuc-don.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
