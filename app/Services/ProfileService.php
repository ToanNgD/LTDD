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
        $oldPhoto = $user->avatar_path;
        if (($data['photo'] ?? null) instanceof UploadedFile) {
            $user->avatar_path = $data['photo']->store('profile-photos', 'public');
        }
        try {
            $user->save();
        } catch (\Throwable $exception) {
            if ($user->avatar_path && $user->avatar_path !== $oldPhoto) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            throw $exception;
        }
        if ($oldPhoto && $oldPhoto !== $user->avatar_path) {
            Storage::disk('public')->delete($oldPhoto);
        }
    }
}
