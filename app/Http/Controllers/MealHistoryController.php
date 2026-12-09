<?php

namespace App\Http\Controllers;

use App\Models\MealRegistrationHistory;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MealHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $history = MealRegistrationHistory::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(30);

        return view('meals.history', ['history' => $history]);
    }
}
