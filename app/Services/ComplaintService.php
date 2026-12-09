<?php

namespace App\Services;

use App\Models\MealAttendance;
use App\Models\MealComplaint;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ComplaintService
{
    public function create(User $user, array $data): void
    {
        $checkedIn = MealAttendance::where('user_id', $user->id)
            ->whereDate('meal_date', $data['meal_date'])
            ->where('status', 'checked_in')
            ->exists();

        if (! $checkedIn) {
            throw ValidationException::withMessages([
                'meal_date' => 'Chỉ có thể khiếu nại cho ngày đã check-in.',
            ]);
        }

        $complaint = new MealComplaint;
        $complaint->user_id = $user->id;
        $complaint->meal_date = $data['meal_date'];
        $complaint->complaint_type = $data['complaint_type'];
        $complaint->status = 'new';
        $complaint->created_date = now();

        if (Schema::hasColumn('meal_complaints', 'content')) {
            $complaint->content = $data['content'];
        }
        if (Schema::hasColumn('meal_complaints', 'description')) {
            $complaint->description = $data['content'];
        }
        if (Schema::hasColumn('meal_complaints', 'evidence_images')) {
            $complaint->evidence_images = collect($data['evidence_images'] ?? [])
                ->map(fn ($image) => $image->store('complaint-evidence', 'public'))
                ->all();
        }
        $complaint->save();
    }

    public function all()
    {
        return MealComplaint::with('user.employeeProfile')->latest('created_date')->paginate(30);
    }

    public function update(MealComplaint $complaint, array $data): void
    {
        $complaint->status = $data['status'];
        $note = $data['response_note'] ?? $data['admin_note'] ?? null;
        $complaint->admin_note = $note;
        if (Schema::hasColumn('meal_complaints', 'response_note')) {
            $complaint->response_note = $note;
        }
        if (Schema::hasColumn('meal_complaints', 'response_seen')) {
            $complaint->response_seen = false;
        }
        $complaint->resolved_date = $data['status'] === 'resolved' ? now() : null;
        $complaint->save();
    }

    public function markResponseSeen(User $user, MealComplaint $complaint): void
    {
        abort_unless($complaint->user_id === $user->id, 403);
        $complaint->response_seen = true;
        $complaint->save();
    }
}
