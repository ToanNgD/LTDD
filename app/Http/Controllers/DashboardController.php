<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function redirectByRole(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRole('admin')) {
            return redirect()->route('admin.dashboard');
        }
        if ($user->hasRole('kitchen_staff')) {
            return redirect()->route('kitchen.dashboard');
        }

        return redirect()->route('employee.dashboard');
    }

    public function employee(Request $request, DashboardService $service): View
    {
        return view('dashboard.employee', $service->employee($request->user()));
    }

    public function kitchen(DashboardService $service): View
    {
        return view('dashboard.kitchen', $service->kitchen());
    }

    public function admin(DashboardService $service): View
    {
        return view('dashboard.admin', $service->admin());
    }
}
