<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\User;
use App\Models\Waitlist;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MealTransferService
{
    public function __construct(
        protected TimeSyncService $timeSync,
        protected NotificationService $notifications,
        protected AuditLogService $auditLog,
        protected SettingsService $settings,
        protected ServiceCalendarService $calendar,
    ) {}

    protected function assertTransferWindow(MealRegistration $meal, User $fromUser, Carbon $now): Carbon
    {
        if ($fromUser->isLocked() || $fromUser->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['user' => 'Tài khoản đã bị khóa.']);
        }
        if ($meal->user_id !== $fromUser->id) {
            throw ValidationException::withMessages(['meal' => 'Bạn không sở hữu suất ăn này.']);
        }
        if ($meal->status !== MealRegistration::STATUS_REGISTERED) {
            throw ValidationException::withMessages(['meal' => 'Chỉ có thể nhượng suất ở trạng thái Đã đăng ký.']);
        }
        // NH01: suất nhận từ nhượng không được nhượng lại.
        if ($meal->source === MealRegistration::SOURCE_TRANSFER) {
            throw ValidationException::withMessages(['meal' => 'Suất nhận từ nhượng suất không được nhượng lại.']);
        }
        $this->calendar->assertOpen($meal->serve_date->toDateString(), 'meal');
        $afterCutoff = $this->settings->cutoffAt($meal->serve_date);
        $shiftStart = $this->settings->shiftStartAt($meal->serve_date);
        $closeMinutes = (int) $this->settings->forServeDate('transfer_close_minutes', $meal->serve_date);
        $transferClose = $this->settings->transferCloseAt($meal->serve_date);

        if ($now->lte($afterCutoff) || $now->gte($transferClose)) {
            throw ValidationException::withMessages([
                'meal' => 'Chỉ được tạo yêu cầu nhượng sau '.$afterCutoff->format('H:i:s').' đến trước giờ bắt đầu ca '.$closeMinutes.' phút ('.$transferClose->format('H:i').').',
            ]);
        }

        return $shiftStart;
    }

    public function previewRecipient(MealRegistration $meal, User $owner, string $employeeCode): User
    {
        $this->assertTransferWindow($meal, $owner, now());
        if ($meal->transfers()->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])->exists()) {
            throw ValidationException::withMessages(['meal' => 'Suất ăn đã có yêu cầu nhượng đang mở.']);
        }
        $recipient = User::with('department')->where('employee_code', $employeeCode)->first();
        if (! $recipient || $recipient->id === $owner->id || $recipient->isLocked() || $recipient->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['employee_code' => 'Mã nhân viên người nhận không hợp lệ.']);
        }
        if (MealRegistration::where('user_id', $recipient->id)->whereDate('serve_date', $meal->serve_date)->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->exists()
            || MealTransfer::where('to_user_id', $recipient->id)->where('status', MealTransfer::STATUS_PENDING_ACCEPT)->where('expires_at', '>', now())->whereHas('mealRegistration', fn ($query) => $query->whereDate('serve_date', $meal->serve_date))->exists()) {
            throw ValidationException::withMessages(['employee_code' => 'Người nhận đã có suất hoặc lời mời chờ trong ngày này.']);
        }

        return $recipient;
    }

    public function createDirect(MealRegistration $meal, User $fromUser, string $toEmployeeCode, ?Carbon $now = null): MealTransfer
    {
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);
        $shiftStart = $this->assertTransferWindow($meal, $fromUser, $now);

        return DB::transaction(function () use ($meal, $fromUser, $toEmployeeCode, $shiftStart, $now) {
            $lockedMeal = MealRegistration::whereKey($meal->id)->lockForUpdate()->firstOrFail();
            $this->assertTransferWindow($lockedMeal, $fromUser, $now);
            if (MealTransfer::where('meal_registration_id', $lockedMeal->id)->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])->exists()) {
                throw ValidationException::withMessages(['meal' => 'Suất ăn đã có yêu cầu nhượng đang mở.']);
            }
            $toUser = User::where('employee_code', $toEmployeeCode)->lockForUpdate()->first();
            if (! $toUser || $toUser->isLocked() || $toUser->status !== User::STATUS_ACTIVE || $toUser->id === $fromUser->id) {
                throw ValidationException::withMessages(['employee_code' => 'Mã nhân viên người nhận không hợp lệ.']);
            }
            $hasMeal = MealRegistration::where('user_id', $toUser->id)->whereDate('serve_date', $lockedMeal->serve_date->toDateString())
                ->where('shift', $lockedMeal->shift)->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->exists();
            $hasInvite = MealTransfer::where('to_user_id', $toUser->id)->where('status', MealTransfer::STATUS_PENDING_ACCEPT)
                ->where('expires_at', '>', $now)->whereHas('mealRegistration', fn ($query) => $query->whereDate('serve_date', $lockedMeal->serve_date->toDateString()))->exists();
            if ($hasMeal || $hasInvite) {
                throw ValidationException::withMessages(['employee_code' => 'Người nhận đã có suất hoặc lời mời chờ trong ngày này.']);
            }
            $transfer = MealTransfer::create(['meal_registration_id' => $lockedMeal->id, 'from_user_id' => $fromUser->id, 'to_user_id' => $toUser->id,
                'type' => MealTransfer::TYPE_DIRECT, 'status' => MealTransfer::STATUS_PENDING_ACCEPT, 'expires_at' => $shiftStart]);
            $this->notifications->send($toUser->id, 'transfer_invite', 'Lời mời nhận nhượng suất ăn', "{$fromUser->full_name} muốn nhượng suất ăn ngày {$lockedMeal->serve_date->format('d/m/Y')} cho bạn.", 'transfer_'.$transfer->id);
            $this->auditLog->log('meal_transfer', $transfer->id, 'create_direct_transfer', $fromUser->id, "Nhượng đích danh cho {$toUser->employee_code}");

            return $transfer;
        });
    }

    public function createPublic(MealRegistration $meal, User $fromUser, ?Carbon $now = null): MealTransfer
    {
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);
        $shiftStart = $this->assertTransferWindow($meal, $fromUser, $now);

        return DB::transaction(function () use ($meal, $fromUser, $shiftStart, $now) {
            $lockedMeal = MealRegistration::where('id', $meal->id)->lockForUpdate()->firstOrFail();
            $this->assertTransferWindow($lockedMeal, $fromUser, $now);
            if (MealTransfer::where('meal_registration_id', $lockedMeal->id)->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])->exists()) {
                throw ValidationException::withMessages(['meal' => 'Suất ăn đã có yêu cầu nhượng đang mở.']);
            }

            // Check FIFO waitlist
            $waiters = Waitlist::with('user')->whereDate('serve_date', $lockedMeal->serve_date->toDateString())
                ->where('shift', 'lunch')
                ->where('status', Waitlist::STATUS_WAITING)
                ->where('user_id', '!=', $fromUser->id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $waiter = null;
            foreach ($waiters as $candidate) {
                $candidateUser = User::whereKey($candidate->user_id)->lockForUpdate()->first();
                $hasMeal = MealRegistration::where('user_id', $candidate->user_id)->whereDate('serve_date', $lockedMeal->serve_date->toDateString())->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->exists();
                if ($candidateUser && ! $candidateUser->isLocked() && $candidateUser->status === User::STATUS_ACTIVE && ! $hasMeal) {
                    $waiter = $candidate;
                    break;
                }
                $candidate->update(['status' => Waitlist::STATUS_CANCELLED]);
            }

            if ($waiter) {
                $transfer = MealTransfer::create([
                    'meal_registration_id' => $lockedMeal->id,
                    'from_user_id' => $fromUser->id,
                    'to_user_id' => $waiter->user_id,
                    'type' => MealTransfer::TYPE_PUBLIC,
                    'status' => MealTransfer::STATUS_COMPLETED,
                    'expires_at' => $shiftStart,
                    'responded_at' => $now,
                ]);

                $this->completeTransfer($lockedMeal, $waiter->user_id, $transfer->id);
                $this->closeCompetingInvitations($waiter->user_id, $lockedMeal->serve_date->toDateString(), $transfer->id, $fromUser->id);
                $waiter->update([
                    'status' => Waitlist::STATUS_MATCHED,
                    'matched_transfer_id' => $transfer->id,
                ]);

                $this->notifications->send($fromUser->id, 'transfer_matched', 'Nhượng suất thành công', 'Suất ăn của bạn đã được ghép tự động cho người trong danh sách chờ.', 'transfer_done_'.$transfer->id);
                $this->notifications->send($waiter->user_id, 'waitlist_matched', 'Đã nhận suất từ danh sách chờ', 'Bạn đã được ghép suất ăn ngày '.$lockedMeal->serve_date->format('d/m/Y').'.', 'waitlist_done_'.$transfer->id);
                $this->auditLog->log('meal_transfer', $transfer->id, 'public_transfer_fifo_matched', $fromUser->id, 'Ghép FIFO với danh sách chờ');

                return $transfer;
            }

            $transfer = MealTransfer::create([
                'meal_registration_id' => $lockedMeal->id,
                'from_user_id' => $fromUser->id,
                'to_user_id' => null,
                'type' => MealTransfer::TYPE_PUBLIC,
                'status' => MealTransfer::STATUS_WAITING,
                'expires_at' => $shiftStart,
            ]);

            $this->auditLog->log('meal_transfer', $transfer->id, 'create_public_transfer', $fromUser->id, 'Đăng nhượng suất công khai');

            return $transfer;
        });
    }

    public function accept(MealTransfer $transfer, User $receiver, ?Carbon $now = null): void
    {
        $now = $now ?? now();

        DB::transaction(function () use ($transfer, $receiver, $now) {
            User::whereKey($receiver->id)->lockForUpdate()->firstOrFail();
            $lockedTransfer = MealTransfer::where('id', $transfer->id)->lockForUpdate()->first();
            if (! $lockedTransfer || $lockedTransfer->status !== MealTransfer::STATUS_PENDING_ACCEPT) {
                throw ValidationException::withMessages(['transfer' => 'Yêu cầu nhượng không còn hiệu lực.']);
            }
            if ($lockedTransfer->to_user_id !== $receiver->id) {
                throw ValidationException::withMessages(['transfer' => 'Bạn không phải người nhận của lời mời này.']);
            }
            $receiver = $receiver->fresh();
            if (! $receiver || $receiver->isLocked() || $receiver->status !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['transfer' => 'Tài khoản người nhận không còn hoạt động.']);
            }
            if ($now->greaterThanOrEqualTo($lockedTransfer->expires_at)) {
                throw ValidationException::withMessages(['transfer' => 'Yêu cầu nhượng đã hết hạn.']);
            }

            $lockedMeal = MealRegistration::where('id', $lockedTransfer->meal_registration_id)->lockForUpdate()->first();
            if (! $lockedMeal || $lockedMeal->status !== MealRegistration::STATUS_REGISTERED) {
                throw ValidationException::withMessages(['transfer' => 'Suất ăn gốc không còn hợp lệ.']);
            }
            $hasMeal = MealRegistration::where('user_id', $receiver->id)
                ->whereDate('serve_date', $lockedMeal->serve_date->toDateString())
                ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])
                ->exists();
            if ($hasMeal) {
                throw ValidationException::withMessages(['transfer' => 'Bạn đã có suất ăn hiệu lực trong ngày này.']);
            }

            $receivedRegistration = $this->completeTransfer($lockedMeal, $receiver->id, $lockedTransfer->id);
            $this->closeCompetingInvitations($receiver->id, $lockedMeal->serve_date->toDateString(), $lockedTransfer->id, $lockedTransfer->from_user_id);

            $lockedTransfer->update([
                'to_user_id' => $receiver->id,
                'received_registration_id' => $receivedRegistration->id,
                'status' => MealTransfer::STATUS_COMPLETED,
                'responded_at' => $now,
            ]);

            // Cancel receiver's waitlist entry if any
            Waitlist::where('user_id', $receiver->id)
                ->whereDate('serve_date', $lockedMeal->serve_date->toDateString())
                ->where('status', Waitlist::STATUS_WAITING)
                ->update(['status' => Waitlist::STATUS_CANCELLED]);

            $this->notifications->send($lockedTransfer->from_user_id, 'transfer_accepted', 'Nhượng suất đã được nhận', "{$receiver->full_name} đã xác nhận nhận suất ăn của bạn.", 'transfer_acc_'.$lockedTransfer->id);
            $this->notifications->send($receiver->id, 'transfer_received', 'Đã nhận suất ăn', 'Bạn đã nhận suất ăn ngày '.$lockedMeal->serve_date->format('d/m/Y').'. Mã suất mới đã được cấp.', 'transfer_received_'.$lockedTransfer->id);
            $this->auditLog->log('meal_transfer', $lockedTransfer->id, 'accept_transfer', $receiver->id, 'Xác nhận nhận nhượng suất');
        });
    }

    public function reject(MealTransfer $transfer, User $receiver): void
    {
        DB::transaction(function () use ($transfer, $receiver): void {
            $locked = MealTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->to_user_id !== $receiver->id || $locked->status !== MealTransfer::STATUS_PENDING_ACCEPT || now()->greaterThanOrEqualTo($locked->expires_at)) {
                throw ValidationException::withMessages(['transfer' => 'Lời mời không còn hiệu lực để từ chối.']);
            }
            $locked->update(['status' => MealTransfer::STATUS_REJECTED, 'responded_at' => now()]);
            $this->notifications->send($locked->from_user_id, 'transfer_rejected', 'Lời mời nhượng bị từ chối', "{$receiver->full_name} đã từ chối nhận suất ăn.", 'transfer_rej_'.$locked->id);
            $this->auditLog->log('meal_transfer', $locked->id, 'reject_transfer', $receiver->id, 'Từ chối lời mời nhượng suất');
        });
    }

    public function cancel(MealTransfer $transfer, User $owner): void
    {
        DB::transaction(function () use ($transfer, $owner): void {
            $locked = MealTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->from_user_id !== $owner->id || ! in_array($locked->status, [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT], true) || now()->greaterThanOrEqualTo($locked->expires_at)) {
                throw ValidationException::withMessages(['transfer' => 'Yêu cầu nhượng không thể rút.']);
            }
            $locked->update(['status' => MealTransfer::STATUS_CANCELLED, 'responded_at' => now()]);
            if ($locked->to_user_id) {
                $this->notifications->send($locked->to_user_id, 'transfer_cancelled', 'Lời mời nhượng đã được rút', 'Người nhượng đã rút lời mời nhận suất.', 'transfer_cancel_'.$locked->id);
            }
            $this->auditLog->log('meal_transfer', $locked->id, 'cancel_transfer', $owner->id, 'Người nhượng rút yêu cầu');
        });
    }

    public function joinWaitlist(User $user, string $serveDate): Waitlist
    {
        $date = Carbon::parse($serveDate)->startOfDay();

        $now = now();
        $this->timeSync->syncTimeBasedStatuses($now);
        $shiftStart = $this->settings->shiftStartAt($date);
        $cutoff = $this->settings->cutoffAt($date);
        if ($user->isLocked() || $user->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['serve_date' => 'Tài khoản không hoạt động.']);
        }
        if ($now->lte($cutoff) || $now->greaterThanOrEqualTo($shiftStart)) {
            throw ValidationException::withMessages(['serve_date' => 'Chỉ được vào danh sách chờ sau '.$cutoff->format('H:i:s').' và trước '.$shiftStart->format('H:i').' của ngày ăn.']);
        }
        if (! $this->calendar->isOpen($date)) {
            throw ValidationException::withMessages(['serve_date' => 'Ngày này không phục vụ suất ăn.']);
        }
        if (MealRegistration::where('user_id', $user->id)->whereDate('serve_date', $date->toDateString())->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->exists()) {
            throw ValidationException::withMessages(['serve_date' => 'Bạn đã có suất ăn trong ngày này.']);
        }
        // NH04: chỉ chặn khi còn mục chờ đang mở; đã rút hoặc hết hạn thì được tham gia lại.
        if ($this->hasOpenWaitlist($user->id, $date)) {
            throw ValidationException::withMessages(['serve_date' => 'Bạn đang có mục chờ mở cho ngày này.']);
        }

        return DB::transaction(function () use ($user, $date) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($lockedUser->status !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['serve_date' => 'Tài khoản không hoạt động.']);
            }
            if (MealRegistration::where('user_id', $user->id)->whereDate('serve_date', $date->toDateString())->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->exists()) {
                throw ValidationException::withMessages(['serve_date' => 'Bạn đã có suất ăn trong ngày này.']);
            }
            if ($this->hasOpenWaitlist($user->id, $date)) {
                throw ValidationException::withMessages(['serve_date' => 'Bạn đang có mục chờ mở cho ngày này.']);
            }
            $openTransfer = MealTransfer::where('type', MealTransfer::TYPE_PUBLIC)->where('status', MealTransfer::STATUS_WAITING)
                ->where('expires_at', '>', now())->whereHas('mealRegistration', fn ($query) => $query->whereDate('serve_date', $date->toDateString()))
                ->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();
            if ($openTransfer) {
                $meal = MealRegistration::whereKey($openTransfer->meal_registration_id)->lockForUpdate()->first();
                if ($meal && $meal->status === MealRegistration::STATUS_REGISTERED && $user->status === User::STATUS_ACTIVE && ! MealRegistration::where('user_id', $user->id)->whereDate('serve_date', $date->toDateString())->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->exists()) {
                    $this->completeTransfer($meal, $user->id, $openTransfer->id);
                    $this->closeCompetingInvitations($user->id, $date->toDateString(), $openTransfer->id, $openTransfer->from_user_id);
                    $openTransfer->update(['to_user_id' => $user->id, 'status' => MealTransfer::STATUS_COMPLETED, 'responded_at' => now()]);
                    $this->notifications->send($openTransfer->from_user_id, 'transfer_matched', 'Nhượng suất thành công', 'Suất của bạn đã được ghép với người trong danh sách chờ.', 'transfer_done_'.$openTransfer->id);
                    $this->notifications->send($user->id, 'waitlist_matched', 'Đã nhận suất từ danh sách chờ', 'Bạn đã được ghép suất ăn ngày '.$date->format('d/m/Y').'.', 'waitlist_done_'.$openTransfer->id);
                    $this->auditLog->log('meal_transfer', $openTransfer->id, 'waitlist_fifo_matched', $user->id, 'Ghép suất FIFO khi vào danh sách chờ');

                    $entry = Waitlist::create(['user_id' => $user->id, 'serve_date' => $date->toDateString(), 'shift' => 'lunch', 'status' => Waitlist::STATUS_MATCHED, 'matched_transfer_id' => $openTransfer->id]);
                    $this->auditLog->log('waitlist', $entry->id, 'join_waitlist', $user->id, 'Vào danh sách chờ và được ghép ngay suất công khai ngày '.$date->format('d/m/Y'));

                    return $entry;
                }
            }

            $entry = Waitlist::create([
                'user_id' => $user->id,
                'serve_date' => $date->toDateString(),
                'shift' => 'lunch',
                'status' => Waitlist::STATUS_WAITING,
            ]);
            $this->auditLog->log('waitlist', $entry->id, 'join_waitlist', $user->id, 'Vào danh sách chờ ngày '.$date->format('d/m/Y'));

            return $entry;
        });
    }

    public function leaveWaitlist(Waitlist $waitlist, User $user): void
    {
        $this->timeSync->syncTimeBasedStatuses();
        DB::transaction(function () use ($waitlist, $user): void {
            $locked = Waitlist::whereKey($waitlist->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->user_id === $user->id, 403);
            if (now()->greaterThanOrEqualTo($this->settings->shiftStartAt($locked->serve_date->copy()))) {
                throw ValidationException::withMessages(['waitlist' => 'Đã đến giờ bắt đầu ca, không thể rút khỏi danh sách chờ.']);
            }
            if ($locked->status !== Waitlist::STATUS_WAITING) {
                throw ValidationException::withMessages(['waitlist' => 'Mục chờ đã được xử lý hoặc hết hạn.']);
            }
            $locked->update(['status' => Waitlist::STATUS_CANCELLED]);
            $this->auditLog->log('waitlist', $locked->id, 'leave_waitlist', $user->id, 'Rút khỏi danh sách chờ ngày '.$locked->serve_date->format('d/m/Y'));
        });
    }

    /** UC-5.6: tình trạng nhượng công khai và danh sách chờ trong ngày. */
    public function publicStatus(Carbon $date, User $user, ?Carbon $now = null): array
    {
        $now ??= now();
        $date = $date->copy()->startOfDay();
        $cutoff = $this->settings->cutoffAt($date);
        $shiftStart = $this->settings->shiftStartAt($date);
        $myEntry = Waitlist::query()->where('user_id', $user->id)->whereDate('serve_date', $date->toDateString())->latest('id')->first();
        $waitingIds = Waitlist::query()->whereDate('serve_date', $date->toDateString())->where('status', Waitlist::STATUS_WAITING)->orderBy('created_at')->orderBy('id')->pluck('id');
        $hasMeal = MealRegistration::query()->where('user_id', $user->id)->whereDate('serve_date', $date->toDateString())
            ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->exists();

        return [
            'date' => $date,
            'is_open' => $this->calendar->isOpen($date),
            'public_offers' => MealTransfer::query()->where('type', MealTransfer::TYPE_PUBLIC)->where('status', MealTransfer::STATUS_WAITING)
                ->whereHas('mealRegistration', fn ($q) => $q->whereDate('serve_date', $date->toDateString()))->count(),
            'waiting_count' => $waitingIds->count(),
            'opens_at' => $cutoff,
            'deadline' => $shiftStart,
            'window_open' => $now->gt($cutoff) && $now->lt($shiftStart),
            'expired' => $now->gte($shiftStart),
            'has_meal' => $hasMeal,
            'my_entry' => $myEntry,
            'my_position' => $myEntry && $myEntry->status === Waitlist::STATUS_WAITING && $waitingIds->search($myEntry->id) !== false ? $waitingIds->search($myEntry->id) + 1 : null,
        ];
    }

    protected function hasOpenWaitlist(int $userId, Carbon $date): bool
    {
        return Waitlist::where('user_id', $userId)->whereDate('serve_date', $date->toDateString())
            ->where('status', Waitlist::STATUS_WAITING)->exists();
    }

    protected function completeTransfer(MealRegistration $oldMeal, int $receiverId, int $transferId): MealRegistration
    {
        $oldMeal->update([
            'status' => MealRegistration::STATUS_TRANSFERRED,
            'qr_token' => null,
            'qr_expires_at' => null,
            'is_subsidized' => false,
        ]);

        $receivedRegistration = MealRegistration::create([
            'user_id' => $receiverId,
            'serve_date' => $oldMeal->serve_date->toDateString(),
            'shift' => 'lunch',
            'status' => MealRegistration::STATUS_REGISTERED,
            'source' => MealRegistration::SOURCE_TRANSFER,
            'qr_token' => 'QR-'.strtoupper(Str::random(24)),
            'qr_expires_at' => Carbon::parse($oldMeal->serve_date)->endOfDay(),
            'is_subsidized' => false,
        ]);

        MealTransfer::whereKey($transferId)->update(['received_registration_id' => $receivedRegistration->id]);
        $transfer = MealTransfer::query()->whereKey($transferId)->firstOrFail();
        $serveDate = $oldMeal->serve_date->toDateString();

        $this->auditLog->log(
            'meal_registration',
            $oldMeal->id,
            'transfer_out',
            $receiverId,
            'Suất ăn đã được chuyển cho nhân viên khác.',
            ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $oldMeal->user_id, 'serve_date' => $serveDate],
            ['status' => MealRegistration::STATUS_TRANSFERRED, 'user_id' => $oldMeal->user_id, 'serve_date' => $serveDate, 'shift' => 'lunch'],
        );
        $this->auditLog->log(
            'meal_registration',
            $receivedRegistration->id,
            'register_from_transfer',
            $receiverId,
            'Đã nhận suất ăn từ nhượng suất.',
            ['status' => null, 'user_id' => $receiverId],
            ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $receiverId, 'serve_date' => $serveDate, 'shift' => 'lunch', 'source' => MealRegistration::SOURCE_TRANSFER],
        );
        $this->auditLog->log(
            'meal_transfer',
            $transferId,
            'complete_transfer',
            $receiverId,
            'Giao dịch nhượng suất hoàn tất.',
            ['from_user_id' => $transfer->from_user_id, 'status' => $transfer->status],
            ['from_user_id' => $transfer->from_user_id, 'to_user_id' => $receiverId, 'serve_date' => $serveDate, 'status' => MealTransfer::STATUS_COMPLETED],
        );

        return $receivedRegistration;
    }

    protected function closeCompetingInvitations(int $receiverId, string $serveDate, int $winningTransferId, int $winningOwnerId): void
    {
        $competingInvitations = MealTransfer::query()
            ->where('to_user_id', $receiverId)
            ->where('id', '!=', $winningTransferId)
            ->where('status', MealTransfer::STATUS_PENDING_ACCEPT)
            ->whereHas('mealRegistration', fn ($query) => $query->whereDate('serve_date', $serveDate))
            ->lockForUpdate()
            ->get();

        foreach ($competingInvitations as $invitation) {
            $invitation->update(['status' => MealTransfer::STATUS_CANCELLED, 'responded_at' => now()]);
            $this->notifications->send($invitation->from_user_id, 'transfer_conflict_lost', 'Lời mời nhượng đã đóng', 'Người nhận đã nhận suất khác trước; suất ăn của bạn vẫn thuộc bạn.', 'transfer_conflict_'.$invitation->id);
            $this->auditLog->log('meal_transfer', $invitation->id, 'close_competing_invitation', $winningOwnerId, 'Đóng lời mời do giao dịch khác hoàn tất trước');
        }
    }
}
