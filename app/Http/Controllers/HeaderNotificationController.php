<?php

namespace App\Http\Controllers;

use App\Services\HeaderNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HeaderNotificationController extends Controller
{
    public function open(Request $request, HeaderNotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'notification_id' => ['required', 'integer', 'min:1'],
        ]);

        $destination = $notifications->markReadAndGetDestination(
            $request->user(),
            (int) $data['notification_id'],
        );

        return redirect()->to($destination);
    }
}
