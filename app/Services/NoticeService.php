<?php

namespace App\Services;

use App\Models\Notice;
use App\Models\User;

class NoticeService
{
    public function all(array $filters = [])
    {
        $query = Notice::query();
        $search = trim((string) ($filters['search'] ?? ''));
        $target = $filters['target'] ?? 'all';

        if ($search !== '') {
            $query->where(function ($noticeQuery) use ($search) {
                $noticeQuery->where('title', 'like', '%'.$search.'%')
                    ->orWhere('content', 'like', '%'.$search.'%');
            });
        }

        if ($target !== '' && $target !== 'all') {
            $query->where('target_role', $target);
        }

        return $query->latest('created_at')->paginate(15)->withQueryString();
    }

    public function create(User $user, array $data): void
    {
        $data['created_by'] = $user->id;
        $data['created_at'] = now();

        Notice::create($data);
    }

    public function update(Notice $notice, array $data): void
    {
        $notice->update($data);
    }

    public function delete(Notice $notice): void
    {
        $notice->delete();
    }
}
