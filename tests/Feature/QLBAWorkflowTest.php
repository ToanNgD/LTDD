<?php

namespace Tests\Feature;

use App\Mail\PasswordResetCodeMail;
use App\Models\DailyMenu;
use App\Models\EmployeeProfile;
use App\Models\GuestBooking;
use App\Models\MealAttendance;
use App\Models\MealComplaint;
use App\Models\MenuTemplate;
use App\Models\Notice;
use App\Models\PasswordResetToken;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\DailyMenuService;
use App\Services\NoShowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class QLBAWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_employee_can_login_and_reach_their_dashboard(): void
    {
        User::create([
            'role' => 'employee',
            'email' => 'employee@example.test',
            'password' => Hash::make('password-123'),
            'name' => 'Test Employee',
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        $this->post(route('login.store'), [
            'identity' => 'employee@example.test',
            'password' => 'password-123',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('employee.dashboard'))->assertOk();
    }

    public function test_employee_dashboard_shows_monthly_meal_statistics(): void
    {
        Carbon::setTestNow('2026-12-09 16:00:00');
        $employee = User::create([
            'role' => 'employee',
            'email' => 'monthly-stats@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        foreach ([
            ['meal_date' => '2026-12-09', 'status' => 'registered'],
            ['meal_date' => '2026-12-08', 'status' => 'checked_in'],
            ['meal_date' => '2026-12-07', 'status' => 'no_show'],
            ['meal_date' => '2026-12-06', 'status' => 'cancelled'],
        ] as $meal) {
            MealAttendance::create($meal + [
                'user_id' => $employee->id,
                'meal_type' => 'lunch',
                'is_active' => $meal['status'] !== 'cancelled' && $meal['status'] !== 'no_show',
            ]);
        }
        GuestBooking::create([
            'user_id' => $employee->id,
            'booking_date' => '2026-12-10',
            'quantity' => 2,
            'total_cost' => 0,
        ]);
        MealComplaint::create([
            'user_id' => $employee->id,
            'meal_date' => '2026-12-09',
            'complaint_type' => 'Chất lượng món ăn',
            'content' => 'Nội dung góp ý',
            'status' => 'new',
            'created_date' => now(),
        ]);

        $this->actingAs($employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertViewHas('monthlyStats', fn (array $stats) => $stats === [
                'registered' => 2,
                'checkedIn' => 1,
                'noShow' => 1,
                'cancelled' => 1,
            ]);
    }

    public function test_employee_cannot_open_admin_dashboard(): void
    {
        $employee = User::create([
            'role' => 'employee',
            'email' => 'employee@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        $this->actingAs($employee)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_management_pages_render_with_existing_records(): void
    {
        Carbon::setTestNow('2026-12-09 16:00:00');
        $admin = User::create([
            'role' => 'admin',
            'email' => 'admin-pages@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $employee = User::create([
            'role' => 'employee',
            'email' => 'admin-pages-employee@example.test',
            'password' => Hash::make('password-123'),
            'name' => 'Test Employee',
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        DailyMenu::create([
            'menu_date' => '2026-12-10',
            'breakfast' => 'Bánh mì',
            'lunch' => 'Cơm gà',
            'dinner' => 'Canh cá',
            'approval_status' => 'pending_approval',
            'is_expired' => false,
            'approval_deadline' => '2026-12-10 09:00:00',
        ]);
        Notice::create([
            'title' => 'Thông báo thử nghiệm',
            'content' => 'Nội dung thông báo.',
            'target_role' => 'all',
            'created_by' => $admin->id,
            'created_at' => now(),
        ]);
        MealComplaint::create([
            'user_id' => $employee->id,
            'meal_date' => '2026-12-09',
            'complaint_type' => 'Chất lượng món ăn',
            'content' => 'Nội dung phản ánh.',
            'status' => 'new',
            'created_date' => now(),
        ]);
        MealAttendance::create([
            'user_id' => $employee->id,
            'meal_date' => '2026-12-09',
            'meal_type' => 'lunch',
            'is_active' => true,
            'status' => 'checked_in',
        ]);

        $this->actingAs($admin);

        foreach ([
            'admin.dashboard',
            'admin.users.index',
            'admin.permissions.index',
            'admin.notices.index',
            'admin.complaints.index',
            'admin.reports.index',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }
    }

    public function test_admin_can_search_and_filter_the_user_directory(): void
    {
        $admin = User::create([
            'role' => 'admin',
            'email' => 'user-directory-admin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $employee = User::create([
            'role' => 'employee',
            'email' => 'user-directory-employee@example.test',
            'password' => Hash::make('password-123'),
            'name' => 'Nguyen An',
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        EmployeeProfile::create([
            'user_id' => $employee->id,
            'full_name' => 'Nguyen An',
            'student_id_no' => 'NV-001',
            'registration_no' => 'NV-001',
            'department' => 'Hành chính',
        ]);
        User::create([
            'role' => 'kitchen_staff',
            'email' => 'user-directory-kitchen@example.test',
            'password' => Hash::make('password-123'),
            'name' => 'Tran Binh',
            'is_approved' => false,
            'is_blocked' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', [
                'search' => 'NV-001',
                'role' => 'employee',
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertSee('Nguyen An')
            ->assertDontSee('Tran Binh');
    }

    public function test_notice_creation_form_is_on_the_notice_management_page(): void
    {
        $admin = User::create([
            'role' => 'admin',
            'email' => 'notice-form-admin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.notices.index'))
            ->assertOk()
            ->assertSee('id="notice-create"', false)
            ->assertSee('action="'.route('admin.notices.store').'"', false)
            ->assertSee('name="expires_at"', false);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('action="'.route('admin.notices.store').'"', false)
            ->assertSee('data-admin-sidebar-toggle', false);
    }

    public function test_employee_can_register_a_meal_and_history_is_saved(): void
    {
        Carbon::setTestNow('2026-12-01 07:00:00');
        $employee = User::create([
            'role' => 'employee',
            'email' => 'employee@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        DailyMenu::create([
            'menu_date' => '2026-12-02',
            'lunch' => 'Cơm gà',
            'approval_status' => 'approved',
        ]);

        $this->actingAs($employee)
            ->post(route('employee.meals.store'), [
                'meal_date' => '2026-12-02',
                'meal_type' => 'lunch',
            ])
            ->assertRedirect();

        $meal = DB::table('meal_attendance')
            ->where('user_id', $employee->id)
            ->whereDate('meal_date', '2026-12-02')
            ->first();
        $this->assertNotNull($meal);
        $this->assertSame('registered', $meal->status);
        $this->assertSame('lunch', $meal->meal_type);

        $this->assertDatabaseHas('meal_registration_history', [
            'user_id' => $employee->id,
            'action' => 'registered',
        ]);

        $this->actingAs($employee)
            ->post(route('employee.meals.store'), [
                'meal_date' => '2026-12-02',
                'meal_type' => 'dinner',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('meal_attendance', [
            'user_id' => $employee->id,
            'meal_type' => 'both',
            'status' => 'registered',
        ]);

        $this->actingAs($employee)
            ->delete(route('employee.meals.cancel'), [
                'meal_date' => '2026-12-02',
                'meal_type' => 'lunch',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('meal_attendance', [
            'user_id' => $employee->id,
            'meal_type' => 'dinner',
            'is_active' => true,
        ]);
    }

    public function test_kitchen_can_undo_an_incorrect_checkin(): void
    {
        $kitchenUser = User::create([
            'role' => 'kitchen_staff',
            'email' => 'undo-kitchen@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $employee = User::create([
            'role' => 'employee',
            'email' => 'undo-employee@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $attendance = MealAttendance::create([
            'user_id' => $employee->id,
            'meal_date' => today()->toDateString(),
            'meal_type' => 'lunch',
            'is_active' => true,
            'status' => 'checked_in',
            'check_in_time' => now(),
        ]);

        $this->actingAs($kitchenUser)
            ->post(route('kitchen.checkins.undo', $attendance))
            ->assertRedirect();
        $this->assertDatabaseHas('meal_attendance', [
            'id' => $attendance->id,
            'status' => 'registered',
            'check_in_time' => null,
        ]);
        $this->assertDatabaseHas('meal_registration_history', [
            'user_id' => $employee->id,
            'new_status' => 'registered',
        ]);
    }

    public function test_kitchen_dashboard_shows_today_meal_statistics(): void
    {
        Carbon::setTestNow('2026-12-09 16:00:00');
        $kitchenUser = User::create([
            'role' => 'kitchen_staff',
            'email' => 'kitchen-stats@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        foreach (['registered', 'checked_in', 'no_show'] as $index => $status) {
            $employee = User::create([
                'role' => 'employee',
                'email' => "kitchen-stats-{$index}@example.test",
                'password' => Hash::make('password-123'),
                'is_approved' => true,
                'is_blocked' => false,
            ]);
            MealAttendance::create([
                'user_id' => $employee->id,
                'meal_date' => '2026-12-09',
                'meal_type' => 'lunch',
                'is_active' => $status !== 'no_show',
                'status' => $status,
            ]);
        }

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.dashboard'))
            ->assertOk()
            ->assertViewHas('mealStats', fn (array $stats) => $stats === [
                'registered' => 2,
                'checkedIn' => 1,
                'pending' => 1,
                'noShow' => 1,
            ]);
    }

    public function test_admin_can_override_a_meal_registration_after_the_cutoff(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $admin = User::create([
            'role' => 'admin',
            'email' => 'override-admin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $employee = User::create([
            'role' => 'employee',
            'email' => 'override-employee@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        EmployeeProfile::create([
            'user_id' => $employee->id,
            'full_name' => 'Override Employee',
            'student_id_no' => 'OVR-1',
            'registration_no' => 'OVR-1',
        ]);

        $this->actingAs($admin)->post(route('admin.meals.override'), [
            'student_id' => 'OVR-1',
            'date' => '2026-12-01',
            'action' => 'on',
        ])->assertRedirect();
        $this->assertTrue(MealAttendance::where('user_id', $employee->id)
            ->whereDate('meal_date', '2026-12-01')
            ->where('is_active', true)
            ->where('status', 'registered')
            ->exists());
        $this->assertDatabaseHas('meal_registration_history', [
            'user_id' => $employee->id,
            'action' => 'admin_override',
        ]);
    }

    public function test_employee_can_book_and_cancel_guest_meals_before_the_cutoff(): void
    {
        Carbon::setTestNow('2026-12-01 20:00:00');
        $employee = User::create([
            'role' => 'employee',
            'email' => 'guest-booker@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        $this->actingAs($employee)->post(route('employee.guest-bookings.store'), [
            'booking_date' => '2026-12-02',
            'quantity' => 3,
        ])->assertRedirect();
        $booking = GuestBooking::firstOrFail();
        $this->assertSame('0.00', $booking->total_cost);

        $this->delete(route('employee.guest-bookings.cancel', $booking))->assertRedirect();
        $this->assertDatabaseMissing('guest_bookings', ['id' => $booking->id]);
    }

    public function test_employee_can_reset_password_with_a_valid_email_code(): void
    {
        Mail::fake();
        $user = User::create([
            'role' => 'employee',
            'email' => 'reset@example.test',
            'password' => Hash::make('old-password'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        Mail::assertSent(PasswordResetCodeMail::class);
        $message = Mail::sent(PasswordResetCodeMail::class)->first();
        $this->assertNotNull($message);
        $this->assertDatabaseHas('qlba_password_reset_codes', [
            'user_id' => $user->id,
            'used' => false,
        ]);

        $this->post(route('password.update'), [
            'email' => $user->email,
            'reset_code' => $message->code,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertTrue(PasswordResetToken::firstOrFail()->used);
    }

    public function test_kitchen_can_apply_a_menu_template_to_its_matching_weekday(): void
    {
        $kitchenUser = User::create([
            'role' => 'kitchen_staff',
            'email' => 'template-kitchen@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $template = MenuTemplate::create(['template_name' => 'Tuần mẫu']);

        $this->actingAs($kitchenUser)->post(route('kitchen.menu-templates.meals.store', $template), [
            'day_of_week' => 2,
            'shift' => 'lunch',
            'meal_name' => 'Cá kho',
            'calories' => 600,
            'protein_g' => 20,
            'carbs_g' => 30,
            'fat_g' => 10,
        ])->assertRedirect();

        $this->post(route('kitchen.menu-templates.apply', $template), [
            'start_date' => '2026-12-01',
        ])->assertRedirect();
        $menu = DailyMenu::whereDate('menu_date', '2026-12-01')->firstOrFail();
        $this->assertSame('Cá kho', $menu->lunch);
        $this->assertSame(600, $menu->lunch_calories);
    }

    public function test_manual_no_show_keeps_already_checked_in_meals_unchanged(): void
    {
        $kitchenUser = User::create([
            'role' => 'kitchen_staff',
            'email' => 'noshow-kitchen@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $registeredUser = User::create([
            'role' => 'employee',
            'email' => 'noshow-registered@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $checkedInUser = User::create([
            'role' => 'employee',
            'email' => 'noshow-checkedin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        foreach ([
            [$registeredUser, 'registered'],
            [$checkedInUser, 'checked_in'],
        ] as [$user, $status]) {
            MealAttendance::create([
                'user_id' => $user->id,
                'meal_date' => today()->toDateString(),
                'meal_type' => 'lunch',
                'is_active' => true,
                'status' => $status,
            ]);
        }

        $this->actingAs($kitchenUser)->post(route('kitchen.no-shows.store'), [
            'date' => today()->toDateString(),
            'meal_type' => 'lunch',
        ])->assertRedirect();
        $this->assertDatabaseHas('meal_attendance', ['user_id' => $registeredUser->id, 'status' => 'no_show']);
        $this->assertDatabaseHas('meal_attendance', ['user_id' => $checkedInUser->id, 'status' => 'checked_in']);
    }

    public function test_menu_submission_and_approval_record_logs_and_notifications(): void
    {
        Carbon::setTestNow('2026-12-01 07:00:00');
        $kitchenUser = User::create([
            'role' => 'kitchen_staff',
            'email' => 'approval-kitchen@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $admin = User::create([
            'role' => 'admin',
            'email' => 'approval-admin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        DailyMenu::create([
            'menu_date' => '2026-12-02',
            'lunch' => 'Canh rau',
            'approval_status' => 'draft',
        ]);

        $this->actingAs($kitchenUser)
            ->post(route('kitchen.menus.submit', '2026-12-02'))
            ->assertRedirect();
        $this->assertDatabaseHas('menu_notifications', [
            'recipient_role' => 'admin',
            'notif_type' => 'menu_submitted',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.menus.approve', '2026-12-02'))
            ->assertRedirect();
        $this->assertSame(
            'approved',
            DailyMenu::whereDate('menu_date', '2026-12-02')->firstOrFail()->approval_status
        );
        $this->assertDatabaseHas('menu_approval_logs', ['action' => 'submitted']);
        $this->assertDatabaseHas('menu_approval_logs', ['action' => 'approved']);
        $this->assertDatabaseHas('menu_notifications', [
            'recipient_role' => 'kitchen_staff',
            'recipient_id' => $kitchenUser->id,
            'notif_type' => 'menu_approved',
        ]);
    }

    public function test_role_permissions_are_enforced_for_employee_meal_booking(): void
    {
        $employee = User::create([
            'role' => 'employee',
            'email' => 'permission-employee@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        RolePermission::where('role', 'employee')->where('module', 'meals')->update(['can_create' => false]);

        $this->actingAs($employee)->post(route('employee.guest-bookings.store'), [
            'booking_date' => today()->addDay()->toDateString(),
            'quantity' => 1,
        ])->assertForbidden();
    }

    public function test_automatic_no_show_uses_the_lunch_cutoff_and_preserves_checkins(): void
    {
        Carbon::setTestNow('2026-12-01 12:31:00');
        $registeredUser = User::create([
            'role' => 'employee',
            'email' => 'auto-noshow-registered@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $checkedInUser = User::create([
            'role' => 'employee',
            'email' => 'auto-noshow-checkedin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        foreach ([
            [$registeredUser, 'registered'],
            [$checkedInUser, 'checked_in'],
        ] as [$user, $status]) {
            MealAttendance::create([
                'user_id' => $user->id,
                'meal_date' => '2026-12-01',
                'meal_type' => 'lunch',
                'is_active' => true,
                'status' => $status,
            ]);
        }

        $this->assertSame(1, app(NoShowService::class)->markDue());
        $this->assertDatabaseHas('meal_attendance', ['user_id' => $registeredUser->id, 'status' => 'no_show']);
        $this->assertDatabaseHas('meal_attendance', ['user_id' => $checkedInUser->id, 'status' => 'checked_in']);
    }

    public function test_admin_can_respond_to_a_complaint_and_employee_can_mark_it_seen(): void
    {
        $employee = User::create([
            'role' => 'employee',
            'email' => 'complaint-employee@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $admin = User::create([
            'role' => 'admin',
            'email' => 'complaint-admin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        $complaint = MealComplaint::create([
            'user_id' => $employee->id,
            'meal_date' => today()->toDateString(),
            'complaint_type' => 'Chất lượng món ăn',
            'content' => 'Nội dung phản ánh',
            'status' => 'new',
            'response_seen' => true,
            'created_date' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.complaints.update', $complaint), [
            'status' => 'resolved',
            'response_note' => 'Đã tiếp nhận và xử lý.',
        ])->assertRedirect();
        $this->assertDatabaseHas('meal_complaints', [
            'id' => $complaint->id,
            'status' => 'resolved',
            'response_note' => 'Đã tiếp nhận và xử lý.',
            'response_seen' => false,
        ]);

        $this->actingAs($employee)->post(route('employee.complaints.seen', $complaint))->assertRedirect();
        $this->assertDatabaseHas('meal_complaints', ['id' => $complaint->id, 'response_seen' => true]);
    }

    public function test_expired_menu_requires_an_admin_note_instead_of_approval(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $admin = User::create([
            'role' => 'admin',
            'email' => 'expired-menu-admin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);
        DailyMenu::create([
            'menu_date' => '2026-12-02',
            'lunch' => 'Súp',
            'approval_status' => 'pending_approval',
            'approval_deadline' => '2026-12-01 08:00:00',
        ]);

        $this->assertSame(1, app(DailyMenuService::class)->expirePastDeadlines());
        $this->actingAs($admin)->post(route('admin.menus.approve', '2026-12-02'), [])
            ->assertSessionHasErrors('comments');
        $this->post(route('admin.menus.approve', '2026-12-02'), [
            'comments' => 'Bổ sung thông tin trước khi duyệt lại.',
        ])->assertRedirect();

        $menu = DailyMenu::whereDate('menu_date', '2026-12-02')->firstOrFail();
        $this->assertSame('pending_approval', $menu->approval_status);
        $this->assertSame('Bổ sung thông tin trước khi duyệt lại.', $menu->admin_note);
    }

    public function test_employee_can_update_profile_contact_details(): void
    {
        $employee = User::create([
            'role' => 'employee',
            'email' => 'profile-employee@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        $this->actingAs($employee)->put(route('profile.update'), [
            'phone' => '0900000000',
            'present_address' => 'Hà Nội',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'phone' => '0900000000']);
        $this->assertDatabaseHas('students', [
            'user_id' => $employee->id,
            'phone' => '0900000000',
            'present_address' => 'Hà Nội',
        ]);
    }

    public function test_admin_can_create_update_and_delete_notices(): void
    {
        $admin = User::create([
            'role' => 'admin',
            'email' => 'notice-admin@example.test',
            'password' => Hash::make('password-123'),
            'is_approved' => true,
            'is_blocked' => false,
        ]);

        $this->actingAs($admin)->post(route('admin.notices.store'), [
            'title' => 'Thông báo ban đầu',
            'content' => 'Nội dung ban đầu',
            'target_role' => 'all',
        ])->assertRedirect();
        $notice = Notice::firstOrFail();

        $this->put(route('admin.notices.update', $notice), [
            'title' => 'Thông báo đã sửa',
            'content' => 'Nội dung đã sửa',
            'target_role' => 'employee',
        ])->assertRedirect();
        $this->assertDatabaseHas('notices', ['id' => $notice->id, 'title' => 'Thông báo đã sửa']);

        $this->delete(route('admin.notices.destroy', $notice))->assertRedirect();
        $this->assertDatabaseMissing('notices', ['id' => $notice->id]);
    }
}
