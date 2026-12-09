<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ProfileService
{
    public function update(User $user, array $data): void
    {
        if (array_key_exists('phone', $data)) {
            $user->phone = $data['phone'];
        }
        $user->save();

        if ($user->hasRole('employee')) {
            $profile = $user->employeeProfile()->firstOrNew();
            $oldPhoto = $profile->photo_path;
            if (array_key_exists('phone', $data)) {
                $profile->phone = $data['phone'];
            }
            if (array_key_exists('present_address', $data)) {
                $profile->present_address = $data['present_address'];
            }
            if (($data['photo'] ?? null) instanceof UploadedFile) {
                $profile->photo_path = $data['photo']->store('profile-photos', 'public');
            }
            if ($profile->isDirty()) {
                $profile->user_id = $user->id;
                $profile->save();
            }
            if ($oldPhoto && $oldPhoto !== $profile->photo_path) {
                Storage::disk('public')->delete($oldPhoto);
            }
        }
    }
}
