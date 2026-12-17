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
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MenuBatchController extends Controller
{
    public function store(StoreMenuBatchRequest $request, MenuService $service): RedirectResponse
    {
        $menus = $service->saveBatch($request->user(), $request->validated('menus'), $request->boolean('submit_now'));

        return redirect()->route('kitchen.screens.show', 'recent-menus')->with('success', 'Đã lưu '.$menus->count().' thực đơn'.($request->boolean('submit_now') ? ' và gửi duyệt.' : ' ở trạng thái Nháp.'));
    }

    public function preview(PreviewMenuImportRequest $request, MenuFileImportService $importer, MenuService $menus): View
    {
        $rows = $importer->parse($request->file('file'));
        Validator::make(['menus' => $rows], StoreMenuBatchRequest::menuRules(), (new StoreMenuBatchRequest)->messages())->validate();
        foreach ($rows as $index => $row) {
            try {
                $menus->assertServiceDate($row['menu_date']);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(['menus.'.$index.'.menu_date' => 'Dòng '.($index + 1).': '.collect($exception->errors())->flatten()->first()]);
            }
        }

        return view('menus.import-preview', ['batchRows' => $rows]);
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
                    $writer->addRow(Row::fromValues(['ngay', 'mon_an', 'ghi_chu', 'chi_phi']));
                    foreach ($dates as $date) {
                        $writer->addRow(Row::fromValues([$date, 'Cơm; món mặn; rau; canh', '', 30000]));
                    }
                } finally {
                    $writer->close();
                }
            }, 'mau-thuc-don.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($dates): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ngay', 'mon_an', 'ghi_chu', 'chi_phi'], ',', '"', '');
            foreach ($dates as $date) {
                fputcsv($handle, [$date, 'Cơm; món mặn; rau; canh', '', '30000'], ',', '"', '');
            }
            fclose($handle);
        }, 'mau-thuc-don.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
