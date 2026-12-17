<?php

namespace Tests\Feature;

use App\Mail\PasswordResetCodeMail;
use App\Models\Department;
use App\Models\Menu;
use App\Models\Notice;
use App\Models\PasswordResetCode;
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

    public function test_employee_can_login_using_employee_code(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password-123')]);

        $this->post(route('login.store'), ['identity' => $user->employee_code, 'password' => 'password-123'])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('employee.dashboard'))->assertOk();
    }

    public function test_locked_account_cannot_login(): void
    {
        $user = User::factory()->create(['status' => 'locked', 'password' => Hash::make('password-123')]);

        $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'password-123'])->assertSessionHasErrors('identity');

        $this->assertGuest();
    }

    public function test_accounts_are_created_by_admin_and_self_registration_is_unavailable(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $department = Department::create(['name' => 'Hành chính', 'code' => 'DEPT-HC']);
        $this->get('/register')->assertNotFound();

        $this->actingAs($admin)->post(route('admin.users.store'), ['role' => 'employee', 'full_name' => 'Nhân viên mới', 'email' => 'new@example.test', 'department_id' => $department->id, 'password' => 'password-123'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['employee_code' => 'HC000001', 'full_name' => 'Nhân viên mới', 'status' => 'active', 'department_id' => $department->id]);

        $this->post(route('admin.users.store'), ['role' => 'employee', 'full_name' => 'Nhân viên mới 2', 'email' => 'new2@example.test', 'department_id' => $department->id, 'password' => 'password-123'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['employee_code' => 'HC000002', 'full_name' => 'Nhân viên mới 2', 'department_id' => $department->id]);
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

        $response->assertOk()->assertViewHas('history', fn ($history) => $history->contains('action', 'register_meal'));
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

    public function test_kitchen_can_undo_an_incorrect_checkin_within_the_distribution_window(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $user = User::factory()->create();
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $meal = app(MealRegistrationService::class)->register($user, '2026-12-17');
        $this->travelTo(Carbon::parse('2026-12-17 11:35:00'));
        app(CheckinService::class)->checkinManual($meal->id, $kitchen, 'Thiết bị hết pin');

        $this->actingAs($kitchen)->post(route('kitchen.checkins.undo', $meal))->assertSessionHasNoErrors();

        $this->assertSame('registered', $meal->fresh()->status);
        $this->assertNotNull($meal->fresh()->qr_token);
        $this->assertDatabaseCount('meal_checkins', 0);
    }

    public function test_password_reset_consumes_a_valid_otp_and_revokes_it(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $user = User::factory()->create();
        $resetCode = PasswordResetCode::create(['user_id' => $user->id, 'email' => $user->email, 'reset_code' => Hash::make('123456'), 'failed_attempts' => 0, 'expires_at' => now()->addMinutes(30), 'used' => false, 'created_at' => now()]);

        $this->post(route('password.update'), ['email' => $user->email, 'reset_code' => '123456', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertTrue($resetCode->fresh()->used);
    }

    public function test_password_reset_email_uses_a_thirty_minute_code(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-17 09:30:00', PasswordResetCode::firstOrFail()->expires_at->format('Y-m-d H:i:s'));
        Mail::assertSent(PasswordResetCodeMail::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_rejected_menu_can_be_edited_and_resubmitted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MenuService::class);
        $menu = $service->saveDraft($kitchen, ['menu_date' => '2026-12-19', 'dishes' => 'Cơm gà']);
        $service->submit('2026-12-19', $kitchen);
        $service->reject('2026-12-19', $admin, ['rejection_reason' => 'Thêm rau']);

        $service->updateDraft('2026-12-19', $kitchen, ['dishes' => 'Cơm gà, rau xanh']);
        $service->submit('2026-12-19', $kitchen);

        $this->assertSame('pending', $menu->fresh()->status);
        $this->assertSame('Cơm gà, rau xanh', $menu->fresh()->dishes);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $menu->id, 'action' => 'reject_menu']);
    }

    public function test_menu_can_be_approved_after_weekly_soft_deadline_and_is_marked_late(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 08:00:00'));
        $menu = Menu::create(['serve_date' => '2026-12-18', 'shift' => 'lunch', 'dishes' => 'Cơm', 'status' => 'pending', 'approval_deadline' => '2026-12-17 08:00:00']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.menus.approve', '2026-12-18'))->assertSessionHasNoErrors();

        $this->assertSame('approved', $menu->fresh()->status);
        $this->assertTrue($menu->fresh()->is_late_approve);
        $this->assertDatabaseCount('menu_publications', 1);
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
