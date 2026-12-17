<?php

namespace Tests\Feature;

use App\Mail\AccountCreatedMail;
use App\Mail\OtpCodeMail;
use App\Models\Department;
use App\Models\Menu;
use App\Models\Notice;
use App\Models\OtpChallenge;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\MealRegistrationService;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class QLBAWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_uses_the_corporate_email_and_not_the_employee_code(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password-123')]);

        $this->post(route('login.store'), ['identity' => $user->employee_code, 'password' => 'password-123'])->assertSessionHasErrors('identity');
        $this->assertGuest();

        $this->post(route('login.store'), ['identity' => strtoupper($user->email), 'password' => 'password-123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('employee.dashboard'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'user', 'entity_id' => $user->id, 'action' => 'login']);
    }

    public function test_locked_account_cannot_login(): void
    {
        $user = User::factory()->create(['status' => 'locked', 'password' => Hash::make('password-123')]);

        $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'password-123'])->assertSessionHasErrors('identity');

        $this->assertGuest();
    }

    public function test_accounts_are_created_by_admin_and_self_registration_is_unavailable(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $admin = User::factory()->create(['role' => 'admin']);
        $department = Department::create(['name' => 'Hành chính', 'code' => 'DEPT-HC']);
        $this->get('/register')->assertNotFound();

        $this->actingAs($admin)->post(route('admin.users.store'), ['full_name' => 'Nhân viên mới', 'department_id' => $department->id, 'personal_email' => 'nv.moi@gmail.test', 'phone' => '0912345678', 'job_title' => 'IT'])->assertSessionHasNoErrors();

        $user = User::where('employee_code', 'HC000001')->firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertSame('hc000001@cpc1hn.com.vn', $user->email);
        $this->assertSame('nv.moi@gmail.test', $user->personal_email);

        $this->post(route('admin.users.activate', $user), ['role' => 'kitchen_staff'])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame('active', $user->status);
        $this->assertSame('kitchen_staff', $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertSame('2026-12-18 09:00:00', $user->initial_password_expires_at->format('Y-m-d H:i:s'));
        Mail::assertSent(AccountCreatedMail::class, fn ($mail) => $mail->hasTo('nv.moi@gmail.test') && strlen($mail->initialPassword) === 6 && Hash::check($mail->initialPassword, $user->password));
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $user->id, 'action' => 'create_user']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $user->id, 'action' => 'activate_user']);

        $this->post(route('admin.users.store'), ['full_name' => 'Nhân viên mới 2', 'department_id' => $department->id, 'personal_email' => 'nv.moi2@gmail.test', 'phone' => '0912345679', 'job_title' => 'Bảo vệ'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['employee_code' => 'HC000002', 'status' => 'pending']);
    }

    public function test_employee_cannot_open_admin_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_admin_can_search_and_filter_the_user_directory(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['full_name' => 'Nguyen An']);
        User::factory()->create(['full_name' => 'Other Person', 'role' => 'kitchen_staff']);

        $response = $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'Nguyen', 'role' => 'employee']));

        $response->assertOk()->assertViewHas('users', fn ($users) => $users->count() === 1 && $users->first()->is($employee));
    }

    public function test_locking_an_account_cancels_future_meals_and_unlocking_does_not_restore_them(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-18');

        $this->actingAs($admin)->post(route('admin.users.toggle-block', $employee))->assertSessionHasNoErrors();
        $this->post(route('admin.users.toggle-block', $employee))->assertSessionHasNoErrors();

        $this->assertSame('active', $employee->fresh()->status);
        $this->assertSame('cancelled', $meal->fresh()->status);
        $this->assertNull($meal->fresh()->qr_token);
    }

    public function test_meal_registration_history_uses_audit_logs(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $user = User::factory()->create();
        app(MealRegistrationService::class)->register($user, '2026-12-18');

        $response = $this->actingAs($user)->get(route('employee.meals.history'));

        // Lịch sử hiển thị từng suất; diễn biến lấy từ nhật ký nằm trong hộp thoại Chi tiết suất ăn.
        $response->assertOk()
            ->assertViewHas('meals', fn ($meals) => $meals->total() === 1)
            ->assertViewHas('mealDetails', fn (array $details) => collect($details)->first()['logs']->contains('label', 'Đăng ký'))
            ->assertSee('Chi tiết suất ăn')->assertDontSee('Chi tiết thay đổi suất ăn');
    }

    public function test_registration_rejects_dates_outside_the_seven_day_window(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $this->actingAs(User::factory()->create());

        $this->post(route('employee.meals.store'), ['meal_date' => '2026-12-25', 'meal_type' => 'lunch'])->assertSessionHasErrors('meal_date');

        $this->assertDatabaseCount('meal_registrations', 0);
    }

    public function test_cancellation_is_closed_at_midnight_on_the_meal_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 12:00:00'));
        $user = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($user, '2026-12-17');
        $this->travelTo(Carbon::parse('2026-12-17 00:00:00'));

        $this->actingAs($user)->delete(route('employee.meals.cancel'), ['meal_date' => '2026-12-17', 'meal_type' => 'lunch'])->assertSessionHasErrors('meal');

        $this->assertSame('registered', $meal->fresh()->status);
    }

    public function test_checkin_cannot_be_undone(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $user = User::factory()->create();
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $meal = app(MealRegistrationService::class)->register($user, '2026-12-17');
        $this->travelTo(Carbon::parse('2026-12-17 11:35:00'));
        app(CheckinService::class)->checkinManual($meal->id, $kitchen, 'Thiết bị hết pin');

        $this->actingAs($kitchen)->post('/kitchen/checkins/'.$meal->id.'/undo')->assertNotFound();

        $this->assertSame('checked_in', $meal->fresh()->status);
        $this->assertDatabaseCount('meal_checkins', 1);
    }

    public function test_password_reset_requires_both_emails_and_grants_a_single_three_minute_reset(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $user = User::factory()->create(['personal_email' => 'ca.nhan@gmail.test']);

        $this->post(route('password.email'), ['corporate_email' => $user->email, 'personal_email' => 'ca.nhan@gmail.test'])->assertSessionHasNoErrors();
        $code = null;
        Mail::assertSent(OtpCodeMail::class, function ($mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('ca.nhan@gmail.test');
        });
        $this->assertSame('2026-12-17 09:02:00', OtpChallenge::firstOrFail()->expires_at->format('Y-m-d H:i:s'));

        $this->post(route('password.verify'), ['otp' => $code])->assertSessionHasNoErrors();
        $this->travel(2)->minutes();
        $this->post(route('password.update'), ['password' => 'Moi@12345', 'password_confirmation' => 'Moi@12345'])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('Moi@12345', $user->fresh()->password));
        $this->assertNotNull(OtpChallenge::firstOrFail()->consumed_at);
        $this->post(route('password.update'), ['password' => 'Khac@12345', 'password_confirmation' => 'Khac@12345']);
        $this->assertTrue(Hash::check('Moi@12345', $user->fresh()->password));
    }

    public function test_password_reset_gives_a_generic_answer_and_sends_nothing_for_mismatched_emails(): void
    {
        Mail::fake();
        $user = User::factory()->create(['personal_email' => 'dung@gmail.test']);

        $this->post(route('password.email'), ['corporate_email' => $user->email, 'personal_email' => 'sai@gmail.test'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Nếu thông tin phù hợp, hệ thống sẽ gửi mã đến email cá nhân đã đăng ký.');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('otp_challenges', 0);
    }

    public function test_rejected_menu_can_be_edited_and_resubmitted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MenuService::class);
        $menu = $service->saveDraft($kitchen, ['menu_date' => '2026-12-23', 'dishes' => 'Cơm gà']);
        $service->submit('2026-12-23', $kitchen);
        $service->reject('2026-12-23', $admin, ['rejection_reason' => 'Thêm rau']);

        $service->updateDraft('2026-12-23', $kitchen, ['dishes' => 'Cơm gà, rau xanh']);
        $service->submit('2026-12-23', $kitchen);

        $this->assertSame('pending', $menu->fresh()->status);
        $this->assertSame('Cơm gà, rau xanh', $menu->fresh()->dishes);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $menu->id, 'action' => 'reject_menu']);
    }

    public function test_menu_cannot_be_approved_after_the_saturday_hard_deadline(): void
    {
        $this->travelTo(Carbon::parse('2026-12-19 17:00:01'));
        $menu = Menu::create(['serve_date' => '2026-12-22', 'shift' => 'lunch', 'dishes' => 'Cơm', 'status' => 'pending', 'approval_deadline' => '2026-12-19 17:00:00']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.menus.approve', '2026-12-22'))->assertSessionHasErrors('status');

        $this->assertSame('expired', $menu->fresh()->status);
        $this->assertDatabaseCount('menu_publications', 0);
    }

    public function test_role_permissions_are_enforced_for_meal_booking(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        RolePermission::updateOrCreate(['role' => 'employee', 'module' => 'meals'], ['can_create' => false]);

        $this->actingAs(User::factory()->create())->post(route('employee.meals.store'), ['meal_date' => '2026-12-18', 'meal_type' => 'lunch'])->assertForbidden();

        $this->assertDatabaseCount('meal_registrations', 0);
    }

    public function test_employee_can_update_profile_contact_details(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('profile.update'), ['phone' => '0900000000'])->assertSessionHasNoErrors();

        $this->assertSame('0900000000', $user->fresh()->phone);
    }

    public function test_admin_can_create_update_and_delete_notices(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('admin.notices.store'), ['title' => 'Thông báo ban đầu', 'content' => 'Nội dung', 'target_role' => 'all'])->assertSessionHasNoErrors();
        $notice = Notice::firstOrFail();
        $this->put(route('admin.notices.update', $notice), ['title' => 'Thông báo đã sửa', 'content' => 'Nội dung mới', 'target_role' => 'employee'])->assertSessionHasNoErrors();
        $this->assertSame('Thông báo đã sửa', $notice->fresh()->title);

        $this->delete(route('admin.notices.destroy', $notice))->assertSessionHasNoErrors();

        $this->assertModelMissing($notice);
    }
}
