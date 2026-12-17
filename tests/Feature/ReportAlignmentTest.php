<?php

namespace Tests\Feature;

use App\Mail\OtpCodeMail;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\MealRegistration;
use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Models\MenuPublication;
use App\Models\OtpChallenge;
use App\Models\ServiceCalendar;
use App\Models\User;
use App\Models\Waitlist;
use App\Services\CheckinService;
use App\Services\FeedbackService;
use App\Services\MealRegistrationService;
use App\Services\MealReportService;
use App\Services\MealTransferService;
use App\Services\MenuService;
use App\Services\SettingsService;
use App\Services\TimeSyncService;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Kiểm thử các quy tắc đã chỉnh để mã nguồn khớp tài liệu báo cáo. */
class ReportAlignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_kitchen_and_admin_accounts_can_use_employee_meal_features(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        foreach (['kitchen_staff', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->post(route('employee.meals.store'), ['meal_date' => '2026-12-18', 'meal_type' => 'lunch'])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('meal_registrations', ['user_id' => $user->id, 'status' => 'registered']);
            $this->get(route('employee.screens.show', 'menu'))->assertOk();
        }
    }

    public function test_sunday_is_closed_by_default_and_admin_can_open_or_close_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($employee)->post(route('employee.meals.store'), ['meal_date' => '2026-12-20', 'meal_type' => 'lunch'])->assertSessionHasErrors('serve_date');

        $this->actingAs($admin)->post(route('admin.service-calendar.update'), ['mode' => 'range', 'date_from' => '2026-12-20', 'is_open' => 1, 'note' => 'Làm bù Chủ nhật', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->actingAs($employee)->post(route('employee.meals.store'), ['meal_date' => '2026-12-20', 'meal_type' => 'lunch'])->assertSessionHasNoErrors();
        $meal = MealRegistration::where('user_id', $employee->id)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.service-calendar.update'), ['mode' => 'range', 'date_from' => '2026-12-20', 'is_open' => 0, 'confirmed' => 1])->assertSessionHasErrors('note');
        $this->post(route('admin.service-calendar.update'), ['mode' => 'range', 'date_from' => '2026-12-20', 'is_open' => 0, 'note' => 'Bảo trì bếp', 'confirmed' => 1])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $meal->fresh()->status);
        $this->assertNull($meal->fresh()->qr_token);
        $this->assertDatabaseHas('notifications', ['user_id' => $employee->id, 'type' => 'meal_cancelled_service_closed']);
        $this->post(route('admin.service-calendar.update'), ['mode' => 'range', 'date_from' => '2026-12-16', 'is_open' => 0, 'note' => 'Quá khứ', 'confirmed' => 1])->assertSessionHasErrors('date_from');
    }

    public function test_feedback_window_is_48_hours_after_checkin(): void
    {
        [$meal, $employee] = $this->checkedInMeal('2026-12-17', '11:40:00');
        $service = app(FeedbackService::class);

        $this->travelTo(Carbon::parse('2026-12-19 11:40:01'));
        $this->expectException(ValidationException::class);
        $service->submit($meal->fresh('checkin'), $employee, null, 'Cơm nguội');
    }

    public function test_feedback_escalates_after_two_working_days_and_is_overdue_after_three(): void
    {
        [$meal, $employee] = $this->checkedInMeal('2026-12-18', '11:40:00');
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->travelTo(Carbon::parse('2026-12-18 13:00:00'));
        $feedback = app(FeedbackService::class)->submit($meal->fresh('checkin'), $employee, null, 'Canh hơi mặn');

        $this->assertSame('2026-12-21 13:00:00', $feedback->escalate_due_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-22 13:00:00', $feedback->sla_deadline_at->format('Y-m-d H:i:s'));

        app(TimeSyncService::class)->syncTimeBasedStatuses(Carbon::parse('2026-12-21 12:59:59'));
        $this->assertSame('pending', $feedback->fresh()->status);

        $this->travelTo(Carbon::parse('2026-12-21 13:00:00'));
        $this->actingAs($kitchen)->post(route('kitchen.feedbacks.update', $feedback), ['action' => 'reply', 'reply_content' => 'Bếp xin lỗi'])->assertSessionHasErrors('reply_content');
        $this->assertSame('escalated_admin', $feedback->fresh()->status);
        $this->actingAs($kitchen)->get(route('kitchen.feedbacks.index'))->assertOk()->assertSee('Bếp chỉ xem');
        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id, 'type' => 'feedback_escalated']);

        $this->travelTo(Carbon::parse('2026-12-22 13:00:01'));
        $this->actingAs($admin)->post(route('admin.complaints.update', $feedback), ['action' => 'reply', 'reply_content' => 'Đã nhắc bếp'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $feedback->fresh()->status);
        $this->assertNotNull($feedback->fresh()->overdue_at);
    }

    public function test_feedback_category_is_optional_and_my_feedback_lists_everything(): void
    {
        [$meal, $employee] = $this->checkedInMeal('2026-12-17', '11:40:00');
        $this->travelTo(Carbon::parse('2026-12-17 12:00:00'));

        $this->actingAs($employee)->post(route('employee.complaints.store'), ['meal_registration_id' => $meal->id, 'content' => 'Ngon'])->assertSessionHasNoErrors();
        $this->get(route('employee.screens.show', 'complaints'))->assertOk()->assertSee('Phản hồi của tôi')->assertSee('Ngon')->assertDontSee('khiếu nại');
    }

    public function test_only_kitchen_can_check_in_and_override_and_admin_is_forbidden(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $meal = app(MealRegistrationService::class)->register(User::factory()->create(), '2026-12-17');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->travelTo(Carbon::parse('2026-12-17 11:40:00'));

        $this->actingAs($admin)->postJson(route('kitchen.checkins.store'), ['method' => 'qr', 'qr_token' => $meal->qr_token, 'confirmed' => 1])->assertForbidden();
        $this->travelTo(Carbon::parse('2026-12-17 12:31:00'));
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $this->actingAs($admin)->postJson(route('kitchen.checkins.override-no-show', $meal), ['override_type' => 'late_arrival', 'reason' => 'x', 'confirmed_received' => 1])->assertForbidden();
        $this->assertSame('no_show', $meal->fresh()->status);
    }

    public function test_override_stores_type_and_notifies_the_employee(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $meal = app(MealRegistrationService::class)->register(User::factory()->create(), '2026-12-17');
        $this->travelTo(Carbon::parse('2026-12-17 12:45:00'));
        app(CheckinService::class)->overrideNoShow($meal->id, User::factory()->create(['role' => 'kitchen_staff']), 'Còn khay', null, 'late_arrival');

        $this->assertDatabaseHas('meal_checkins', ['meal_registration_id' => $meal->id, 'is_override' => true, 'override_type' => 'late_arrival']);
        $this->assertDatabaseHas('notifications', ['user_id' => $meal->user_id, 'type' => 'meal_no_show_overridden']);
    }

    public function test_preview_does_not_consume_and_old_tokens_are_rejected_with_specific_reasons(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-17');
        $oldToken = $meal->qr_token;
        $this->actingAs($employee)->post(route('employee.meals.reissue-qr', $meal))->assertSessionHasNoErrors();
        $newToken = $meal->fresh()->qr_token;
        $this->assertNotSame($oldToken, $newToken);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $meal->id, 'action' => 'reissue_qr']);

        $this->travelTo(Carbon::parse('2026-12-17 11:40:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $this->actingAs($kitchen)->postJson(route('kitchen.checkins.preview'), ['method' => 'qr', 'qr_token' => $oldToken])
            ->assertUnprocessable()->assertJsonPath('errors.qr_token.0', 'Mã đã bị thay thế do chủ suất yêu cầu cấp lại mã mới. Hãy dùng mã mới nhất.');
        $this->postJson(route('kitchen.checkins.preview'), ['method' => 'qr', 'qr_token' => $newToken])
            ->assertOk()->assertJsonPath('meal.employee_code', $employee->employee_code);
        $this->assertSame('registered', $meal->fresh()->status);

        $this->postJson(route('kitchen.checkins.store'), ['method' => 'qr', 'qr_token' => $newToken, 'confirmed' => 1])->assertOk();
        $this->postJson(route('kitchen.checkins.preview'), ['method' => 'qr', 'qr_token' => $newToken])
            ->assertUnprocessable()->assertJsonPath('errors.qr_token.0', fn ($message) => str_starts_with($message, 'Mã đã được dùng để nhận suất lúc 11:40:00'));
    }

    public function test_received_meal_cannot_be_transferred_again_and_waitlist_can_be_rejoined(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $owner = User::factory()->create();
        $receiver = User::factory()->create();
        $third = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($owner, '2026-12-17');
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $service = app(MealTransferService::class);
        $transfer = $service->createDirect($meal, $owner, $receiver->employee_code);
        $service->accept($transfer, $receiver);
        $received = MealRegistration::where('user_id', $receiver->id)->firstOrFail();

        try {
            $service->createDirect($received, $receiver, $third->employee_code);
            $this->fail('Suất nhận từ nhượng không được nhượng lại.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('không được nhượng lại', collect($exception->errors())->flatten()->first());
        }

        $entry = $service->joinWaitlist($third, '2026-12-17');
        $service->leaveWaitlist($entry, $third);
        $again = $service->joinWaitlist($third, '2026-12-17');
        $this->assertSame(Waitlist::STATUS_WAITING, $again->status);
        $status = $service->publicStatus(Carbon::parse('2026-12-17'), $third);
        $this->assertSame(1, $status['waiting_count']);
        $this->assertSame(1, $status['my_position']);
    }

    public function test_locked_count_includes_cancellations_after_cutoff(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $first = User::factory()->create();
        $second = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MealRegistrationService::class);
        $service->register($first, '2026-12-17');
        $service->register($second, '2026-12-17');
        $this->assertSame(2, app(MealReportService::class)->dayStats(Carbon::parse('2026-12-17'))['provisional']);

        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        app(UserAccountService::class)->lockUser($second, $admin->id);
        $stats = app(MealReportService::class)->dayStats(Carbon::parse('2026-12-17'));

        $this->assertTrue($stats['is_locked']);
        $this->assertSame(2, $stats['locked_count']);
        $this->assertSame(1, $stats['pending']);
        $this->assertSame(1, $stats['cancelled_after']);
        $this->assertSame(2, ServiceCalendar::whereDate('date', '2026-12-17')->value('planned_meal_count'));
    }

    public function test_otp_locks_after_three_wrong_codes_and_resend_keeps_the_counter(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $user = User::factory()->create(['personal_email' => 'canhan@gmail.test']);
        $emails = ['corporate_email' => $user->email, 'personal_email' => 'canhan@gmail.test'];
        $this->post(route('password.email'), $emails);
        $this->post(route('password.verify'), ['otp' => '000000'])->assertSessionHasErrors('otp');
        $this->travel(61)->seconds();
        $this->post(route('password.resend'))->assertSessionHasNoErrors();
        $this->assertSame(1, OtpChallenge::whereNull('invalidated_at')->firstOrFail()->failed_attempts);
        $this->post(route('password.verify'), ['otp' => '000000'])->assertSessionHasErrors('otp');
        $this->post(route('password.verify'), ['otp' => '000000'])->assertRedirect(route('login'));

        $this->assertNotNull(OtpChallenge::whereNotNull('locked_until')->first());
        $this->post(route('password.email'), $emails);
        Mail::assertSentCount(2);
    }

    public function test_initial_password_restricts_the_session_and_expires_after_24_hours(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $user = User::factory()->create(['password' => Hash::make('abc123'), 'must_change_password' => true, 'initial_password_expires_at' => now()->addDay(), 'personal_email' => 'nv@gmail.test']);

        $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'abc123'])->assertRedirect(route('password.change.show'));
        $this->get(route('employee.dashboard'))->assertRedirect(route('password.change.show'));
        $this->post(route('password.change.current'), ['current_password' => 'abc123'])->assertRedirect(route('password.change.show'));
        $this->post(route('password.change.new'), ['password' => 'yeu', 'password_confirmation' => 'yeu'])->assertSessionHasErrors('password');
        $this->post(route('password.change.new'), ['password' => 'Manh@2026', 'password_confirmation' => 'Manh@2026'])->assertSessionHasNoErrors();
        $code = null;
        Mail::assertSent(OtpCodeMail::class, function ($mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
        $this->post(route('password.change.confirm'), ['otp' => $code])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('Manh@2026', $user->fresh()->password));

        $expired = User::factory()->create(['password' => Hash::make('abc123'), 'must_change_password' => true, 'initial_password_expires_at' => now()->subSecond()]);
        $this->post(route('login.store'), ['identity' => $expired->email, 'password' => 'abc123'])->assertSessionHasErrors('identity');
        $this->assertGuest();
    }

    public function test_three_wrong_current_passwords_lock_change_password_and_log_out(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Dung@1234')]);
        $this->actingAs($user);
        $this->post(route('password.change.current'), ['current_password' => 'sai'])->assertSessionHasErrors('current_password');
        $this->post(route('password.change.current'), ['current_password' => 'sai'])->assertSessionHasErrors('current_password');
        $this->post(route('password.change.current'), ['current_password' => 'sai'])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertTrue($user->fresh()->password_change_locked_until->isFuture());
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $user->id, 'action' => 'change_password_locked']);
    }

    public function test_approved_menu_change_request_updates_dishes_and_notifies_registered_employees(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create();
        $menuService = app(MenuService::class);
        $menu = $menuService->saveDraft($kitchen, ['menu_date' => '2026-12-23', 'dishes' => 'Cơm gà']);
        $menuService->submit('2026-12-23', $kitchen);
        $menuService->approve('2026-12-23', $admin);
        app(MealRegistrationService::class)->register($employee, '2026-12-23');

        $this->actingAs($kitchen)->post(route('kitchen.menus.change-requests.store', $menu), ['proposed_dishes' => 'Cơm gà', 'reason' => 'Đổi', 'original_dishes' => 'Cơm gà'])->assertSessionHasErrors('proposed_dishes');
        $this->post(route('kitchen.menus.change-requests.store', $menu), ['proposed_dishes' => 'Cơm cá', 'reason' => 'Hết gà', 'original_dishes' => 'Cơm gà'])->assertSessionHasNoErrors();
        $changeRequest = MenuChangeRequest::firstOrFail();
        $this->assertSame('2026-12-21 17:00:00', $changeRequest->submit_deadline_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-22 17:00:00', $changeRequest->expires_at->format('Y-m-d H:i:s'));

        $this->actingAs($admin)->post(route('admin.menu-change-requests.review', $changeRequest), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('Cơm cá', $menu->fresh()->dishes);
        $this->assertSame('Cơm cá', MenuPublication::whereDate('serve_date', '2026-12-23')->value('dishes_snapshot'));
        $this->assertDatabaseHas('notifications', ['user_id' => $employee->id, 'type' => 'menu_changed']);
    }

    public function test_never_submitted_draft_can_change_date_but_rejected_menu_keeps_its_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $service = app(MenuService::class);
        $service->saveDraft($kitchen, ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà']);
        $moved = $service->updateDraft('2026-12-21', $kitchen, ['menu_date' => '2026-12-24', 'dishes' => 'Cơm gà']);
        $this->assertSame('2026-12-24', $moved->serve_date->toDateString());

        $service->submit('2026-12-24', $kitchen);
        $service->reject('2026-12-24', User::factory()->create(['role' => 'admin']), ['rejection_reason' => 'Thiếu rau']);
        $this->expectException(ValidationException::class);
        $service->updateDraft('2026-12-24', $kitchen, ['menu_date' => '2026-12-25', 'dishes' => 'Cơm gà, rau']);
    }

    public function test_change_date_cancels_first_and_reports_each_result(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-18');

        $this->actingAs($employee)->post(route('employee.meals.change-date', $meal), ['new_date' => '2026-12-20'])->assertSessionHas('warning');
        $this->assertSame('cancelled', $meal->fresh()->status);
        $this->assertSame(0, MealRegistration::where('user_id', $employee->id)->where('status', 'registered')->count());

        $other = app(MealRegistrationService::class)->register($employee, '2026-12-19');
        $this->post(route('employee.meals.change-date', $other), ['new_date' => '2026-12-21'])->assertSessionHas('success');
        $this->assertDatabaseHas('meal_registrations', ['user_id' => $employee->id, 'serve_date' => '2026-12-21 00:00:00', 'status' => 'registered']);
    }

    public function test_settings_validate_conflicts_and_apply_date_bound_values_from_the_effective_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->put(route('admin.settings.update'), ['settings' => ['cutoff_time' => '12:00'], 'effective_date' => '2026-12-18', 'confirmed' => 1])->assertSessionHasErrors('settings.cutoff_time');
        $this->put(route('admin.settings.update'), ['settings' => ['lunch_shift_start' => '11:00'], 'effective_date' => '2026-12-17', 'confirmed' => 1])->assertSessionHasErrors('effective_date');
        $this->put(route('admin.settings.update'), ['settings' => ['lunch_shift_start' => '11:00'], 'effective_date' => '2026-12-21', 'confirmed' => 1, 'reason' => 'Đổi ca'])->assertSessionHasNoErrors();

        $settings = app(SettingsService::class);
        $this->assertSame('11:30', $settings->shiftStartAt(Carbon::parse('2026-12-18'))->format('H:i'));
        $this->assertSame('11:00', $settings->shiftStartAt(Carbon::parse('2026-12-21'))->format('H:i'));
        $this->assertDatabaseHas('system_setting_changes', ['setting_key' => 'lunch_shift_start', 'old_value' => '11:30', 'new_value' => '11:00']);
    }

    public function test_personal_activity_log_shows_only_own_records_and_admin_log_shows_all(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        AuditLog::create(['entity_type' => 'user', 'entity_id' => $user->id, 'action' => 'login', 'actor_id' => $user->id, 'note' => 'Của tôi', 'created_at' => now()]);
        AuditLog::create(['entity_type' => 'user', 'entity_id' => $other->id, 'action' => 'login', 'actor_id' => $other->id, 'note' => 'Của người khác', 'created_at' => now()]);

        $this->actingAs($user)->get(route('account.activity'))->assertOk()->assertSee('Của tôi')->assertDontSee('Của người khác');
        $this->actingAs($user)->get(route('admin.audit-logs.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.audit-logs.index'))->assertOk()->assertSee('Của người khác');
    }

    public function test_last_active_admin_cannot_be_demoted_or_locked(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $limited = User::factory()->create(['role' => 'admin_limited']);
        $department = Department::create(['code' => 'IT', 'name' => 'IT']);

        $this->actingAs($admin)->put(route('admin.users.update', $admin), ['full_name' => 'A', 'job_title' => 'IT', 'department_id' => $department->id, 'role' => 'employee'])->assertSessionHasErrors('role');
        $this->expectException(ValidationException::class);
        app(UserAccountService::class)->lockUser($admin, $limited->id);
    }

    public function test_profile_update_allows_name_and_phone_and_is_logged(): void
    {
        $user = User::factory()->create(['personal_email' => 'canhan@gmail.test']);

        $this->actingAs($user)->put(route('profile.update'), ['full_name' => 'Tên Mới', 'phone' => '0912345678', 'personal_email' => 'hack@gmail.test'])->assertSessionHasNoErrors();

        $this->assertSame('Tên Mới', $user->fresh()->full_name);
        $this->assertSame('canhan@gmail.test', $user->fresh()->personal_email);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $user->id, 'action' => 'update_profile']);
    }

    public function test_employee_menu_shows_publication_labels(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        MenuPublication::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'source_type' => 'fallback', 'dishes_snapshot' => 'Bún chả', 'published_at' => now()]);
        Menu::create(['serve_date' => '2026-12-22', 'shift' => 'lunch', 'status' => 'pending', 'dishes' => 'Bản nháp bí mật']);

        $this->actingAs(User::factory()->create())->get(route('employee.screens.show', ['screen' => 'menu', 'week' => '2026-12-21']))
            ->assertOk()->assertSee('Dự phòng')->assertSee('Bún chả')->assertSee('Chưa có thực đơn')->assertSee('Không phục vụ')->assertDontSee('Bản nháp bí mật');
    }

    public function test_new_and_changed_screens_render_for_each_role(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $admin = User::factory()->create(['role' => 'admin']);
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $employee = User::factory()->create();
        $pending = User::factory()->create(['status' => 'pending']);
        $menu = Menu::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'status' => 'pending', 'dishes' => 'Cơm']);
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-17');
        app(MealRegistrationService::class)->register($employee, '2026-12-18');
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        MenuChangeRequest::create(['menu_id' => $menu->id, 'requested_by' => $kitchen->id, 'original_dishes' => 'Cơm', 'proposed_dishes' => 'Phở', 'reason' => 'Đổi', 'status' => 'pending', 'expires_at' => now()->addDay()]);

        $this->actingAs($admin);
        foreach ([route('admin.dashboard'), route('admin.menu-approvals'), route('admin.users.index'), route('admin.users.index', ['assign' => $pending->id]),
            route('admin.departments.index'), route('admin.service-calendar.index'), route('admin.settings.index'), route('admin.audit-logs.index'),
            route('admin.reports.index'), route('admin.reports.index', ['period' => 'daily', 'date' => '2026-12-17']), route('admin.complaints.index'),
            route('employee.screens.show', 'menu'), route('employee.transfers.index'), route('employee.meals.history'), route('profile.edit'),
            route('password.change.show'), route('account.activity')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('admin.reports.export'))->assertOk();

        $this->actingAs($kitchen);
        foreach ([route('kitchen.dashboard'), route('kitchen.screens.show', 'checkin'), route('kitchen.screens.show', 'attendance'),
            route('kitchen.screens.show', 'menu'), route('kitchen.feedbacks.index'), route('kitchen.reports.index')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post(route('kitchen.checkins.preview'), ['method' => 'manual', 'employee_code' => $employee->employee_code])->assertRedirect();
        $this->get(route('kitchen.screens.show', 'checkin'))->assertOk()->assertSee($employee->full_name);
        $this->get(route('admin.dashboard'))->assertForbidden();

        $this->actingAs($employee);
        foreach ([route('employee.dashboard'), route('employee.screens.show', 'menu'), route('employee.screens.show', 'complaints'), route('employee.transfers.index'),
            route('employee.meals.history'), route('profile.edit'), route('password.change.show'), route('account.activity')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('kitchen.dashboard'))->assertForbidden();
        $this->post('/logout');
        $this->get(route('password.request'))->assertOk();
        $this->assertNotNull($meal);
    }

    public function test_merged_sidebar_items_keep_every_page_reachable_through_tabs(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $limited = User::factory()->create(['role' => 'admin_limited']);

        $this->actingAs($employee)->get(route('employee.transfers.index'))->assertOk()
            ->assertSee('Suất ăn của tôi')->assertSee('class="page-tab active"', false)
            ->assertSee(route('employee.meals.history'), false)->assertSee(route('employee.screens.show', 'menu'), false);
        $this->get(route('account.activity'))->assertOk()
            ->assertSee(route('password.change.show'), false)->assertSee(route('notifications.index'), false);

        $this->actingAs($kitchen)->get(route('kitchen.screens.show', 'checkin'))->assertOk()
            ->assertSee('Check-in &amp; danh sách', false)->assertSee(route('kitchen.screens.show', 'attendance'), false)
            ->assertDontSee('Thực đơn gần đây');
        $this->get(route('kitchen.screens.show', 'menu'))->assertOk()->assertSee('Lập thực đơn');

        // Bếp và Admin mở được tổng quan cá nhân và bảng tin phía nhân viên từ nhóm Nghiệp vụ nhân viên.
        foreach ([$kitchen, $admin] as $dualRoleUser) {
            $this->actingAs($dualRoleUser)->get(route('employee.dashboard'))->assertOk()
                ->assertSee('Tổng quan cá nhân')->assertSee(route('employee.screens.show', 'notices'), false);
            $this->get(route('employee.screens.show', 'notices'))->assertOk();
        }

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()
            ->assertSee(route('admin.departments.index'), false)->assertSee(route('admin.permissions.index'), false);
        $this->get(route('admin.settings.index'))->assertOk()->assertSee(route('admin.service-calendar.index'), false);

        // Admin giới hạn (được cấp quyền xem tài khoản) không thấy tab Phòng ban / Phân quyền mà mình không được mở.
        DB::table('role_permissions')->updateOrInsert(['role' => 'admin_limited', 'module' => 'users'], ['can_view' => true]);
        $this->actingAs($limited)->get(route('admin.users.index'))->assertOk()
            ->assertDontSee(route('admin.departments.index'), false)->assertDontSee(route('admin.permissions.index'), false);

        // Phiên mật khẩu ban đầu không có menu và không có tab dẫn sang trang khác.
        $fresh = User::factory()->create(['must_change_password' => true, 'initial_password_expires_at' => now()->addDay()]);
        $this->actingAs($fresh)->get(route('password.change.show'))->assertOk()
            ->assertDontSee(route('profile.edit'), false)->assertDontSee(route('account.activity'), false);
    }

    private function checkedInMeal(string $date, string $time): array
    {
        $this->travelTo(Carbon::parse($date.' 07:00:00'));
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, $date);
        $this->travelTo(Carbon::parse($date.' '.$time));
        app(CheckinService::class)->checkinManual($meal->id, User::factory()->create(['role' => 'kitchen_staff']), 'Kiểm thử');

        return [$meal->fresh('checkin'), $employee];
    }
}
