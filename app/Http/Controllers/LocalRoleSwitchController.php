<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class LocalRoleSwitchController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        abort_unless(app()->isLocal(), 404);

        $originId = $request->session()->get('local_role_switch_origin_id', $request->session()->get('local_role_switch_admin_id'));
        $originUser = $originId ? User::find($originId) : $request->user();
        abort_unless($originUser && ! $originUser->isLocked(), 403);

        $data = $request->validate(['user_id' => ['required', 'integer', Rule::exists('users', 'id')]]);
        $target = User::whereKey($data['user_id'])->where('status', User::STATUS_ACTIVE)->firstOrFail();
        abort_if($target->isLocked(), 403, 'Tài khoản này đang bị khóa.');

        $request->session()->put('local_role_switch_origin_id', $originUser->id);
        $request->session()->forget('local_role_switch_admin_id');
        Auth::login($target);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', 'Đang xem hệ thống với tài khoản '.($target->full_name ?: $target->email).'.');
    }

    public function returnToAdmin(Request $request): RedirectResponse
    {
        abort_unless(app()->isLocal(), 404);
        $originId = $request->session()->get('local_role_switch_origin_id', $request->session()->get('local_role_switch_admin_id'));
        abort_unless($originId, 403);

        $originUser = User::findOrFail($originId);
        abort_unless(! $originUser->isLocked(), 403);

        Auth::login($originUser);
        $request->session()->forget('local_role_switch_origin_id');
        $request->session()->forget('local_role_switch_admin_id');
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', 'Đã quay lại tài khoản ban đầu.');
    }
}
