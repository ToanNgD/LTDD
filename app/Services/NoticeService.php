<?php

namespace App\Services;

use App\Models\Notice;
use App\Models\User;

class NoticeService
{
    public function all()
    {
        return Notice::latest('created_at')->paginate(30);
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
