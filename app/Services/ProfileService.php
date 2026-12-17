<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** UC-2.8 / TKH15: người dùng tự sửa họ tên, số điện thoại, ảnh; các trường do Admin quản lý giữ chỉ đọc. Ghi nhật ký. */
class ProfileService
{
    public function __construct(protected AuditLogService $auditLog) {}

    public function update(User $user, array $data): void
    {
        $before = $user->only(['full_name', 'phone', 'avatar_path']);
        if (array_key_exists('full_name', $data) && trim((string) $data['full_name']) !== '') {
            $user->full_name = trim($data['full_name']);
        }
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
        $after = $user->only(['full_name', 'phone', 'avatar_path']);
        $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));
        if ($changed !== []) {
            $this->auditLog->log('user', $user->id, 'update_profile', $user->id, 'Cập nhật thông tin cá nhân: '.implode(', ', $changed).'.',
                array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)));
        }
    }
}
