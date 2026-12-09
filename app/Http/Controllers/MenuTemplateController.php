<?php

namespace App\Http\Controllers;

use App\Http\Requests\Menus\AddTemplateMealRequest;
use App\Http\Requests\Menus\ApplyMenuTemplateRequest;
use App\Http\Requests\Menus\StoreMenuTemplateRequest;
use App\Models\MenuTemplate;
use App\Services\MenuTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class MenuTemplateController extends Controller
{
    public function index(MenuTemplateService $service): View
    {
        return view('menus.templates', ['templates' => $service->all()]);
    }

    public function store(StoreMenuTemplateRequest $request, MenuTemplateService $service): RedirectResponse
    {
        $service->create($request->user(), $request->validated());

        return back()->with('success', 'Đã tạo mẫu thực đơn.');
    }

    public function addMeal(AddTemplateMealRequest $request, MenuTemplate $template, MenuTemplateService $service): RedirectResponse
    {
        $service->addMeal($template, $request->validated());

        return back()->with('success', 'Đã thêm món vào mẫu thực đơn.');
    }

    public function apply(ApplyMenuTemplateRequest $request, MenuTemplate $template, MenuTemplateService $service): RedirectResponse
    {
        $count = $service->apply($template, $request->validated('start_date'), $request->user());

        return back()->with('success', "Đã áp dụng {$count} món từ ngày bắt đầu.");
    }

    public function destroy(MenuTemplate $template, MenuTemplateService $service): RedirectResponse
    {
        $service->delete($template);

        return back()->with('success', 'Đã xóa mẫu thực đơn.');
    }
}
