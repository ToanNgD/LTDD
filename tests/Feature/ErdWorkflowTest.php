<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Notification;
use App\Models\OtpChallenge;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\MealRegistrationService;
use App\Services\TimeSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ErdWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_register_from_menu_and_see_the_meal_on_the_same_page(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        RolePermission::updateOrCreate(['role' => 'employee', 'module' => 'meals'], ['can_create' => true]);
        Menu::create(['serve_date' => '2026-12-18', 'shift' => 'lunch', 'status' => 'approved', 'dishes' => 'Cơm gà']);
        $menuUrl = route('employee.screens.show', ['screen' => 'menu', 'date' => '2026-12-18']);
        $this->actingAs($employee);

        $this->from($menuUrl)->post(route('employee.meals.store'), ['meal_date' => '2026-12-18', 'meal_type' => 'lunch'])
            ->assertSessionHasNoErrors()->assertRedirect($menuUrl);

        $this->assertDatabaseHas('meal_registrations', ['user_id' => $employee->id, 'status' => 'registered']);
        $this->get($menuUrl)->assertOk()->assertSee('Đã đăng ký · Xem suất ăn')->assertSee('Xem QR nhận suất')->assertSee('Hủy suất')
            ->assertDontSee(route('employee.screens.show', 'registration'));
    }

    public function test_old_registration_link_displays_the_combined_menu_and_preserves_selected_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        Menu::create(['serve_date' => '2026-12-18', 'shift' => 'lunch', 'status' => 'approved', 'dishes' => 'Cơm gà']);

        $response = $this->actingAs(User::factory()->create())->get(route('employee.screens.show', ['screen' => 'registration', 'date' => '2026-12-18']));

        $response->assertOk()->assertViewHas('screen', 'menu')->assertSee('Đăng ký ngày này')
            ->assertViewHas('menuRangeStart', fn ($date): bool => $date->toDateString() === '2026-12-18');
    }

    public function test_past_menu_does_not_offer_registration(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 08:00:01'));
        Menu::create(['serve_date' => '2026-12-17', 'shift' => 'lunch', 'status' => 'approved', 'dishes' => 'Cơm gà']);

        $this->actingAs(User::factory()->create())->get(route('employee.screens.show', ['screen' => 'menu', 'date' => '2026-12-17']))
            ->assertOk()->assertSee('Đã hết hạn đăng ký')->assertDontSee('Đăng ký ngày này');
    }

    public function test_all_role_screens_render_with_canonical_user_fields(): void
    {
        foreach ([
            'employee' => ['employee.dashboard', 'employee.transfers.index', 'employee.meals.history', 'profile.edit', 'notifications.index'],
            'kitchen_staff' => ['kitchen.dashboard', 'kitchen.feedbacks.index', 'profile.edit', 'notifications.index'],
            'admin' => ['admin.dashboard', 'admin.users.index', 'admin.complaints.index', 'admin.reports.index', 'admin.menu-approvals', 'profile.edit'],
        ] as $role => $routes) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            foreach ($routes as $route) {
                $this->get(route($route))->assertOk();
            }
            if ($role === 'employee') {
                foreach (['menu', 'registration', 'complaints', 'notices'] as $screen) {
                    $this->get(route('employee.screens.show', $screen))->assertOk();
                }
            }
            if ($role === 'kitchen_staff') {
                foreach (['checkin', 'attendance', 'menu'] as $screen) {
                    $this->get(route('kitchen.screens.show', $screen))->assertOk();
                }
                $this->get(route('kitchen.screens.show', ['screen' => 'recent-menus', 'status' => 'draft']))
                    ->assertRedirect(route('kitchen.screens.show', ['screen' => 'menu', 'status' => 'draft']));
            }
        }
    }

    public function test_registration_accepts_exact_cutoff_and_rejects_a_duplicate(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 08:00:00'));
        $employee = User::factory()->create();
        RolePermission::updateOrCreate(['role' => 'employee', 'module' => 'meals'], ['can_create' => true]);
        $this->actingAs($employee);

        $this->post(route('employee.meals.store'), ['meal_date' => '2026-12-17', 'meal_type' => 'lunch'])->assertSessionHasNoErrors();
        $this->post(route('employee.meals.store'), ['meal_date' => '2026-12-17', 'meal_type' => 'lunch'])->assertSessionHasErrors('serve_date');

        $this->assertDatabaseCount('meal_registrations', 1);
        $this->assertDatabaseHas('meal_registrations', ['user_id' => $employee->id, 'status' => 'registered']);
    }

    public function test_no_show_begins_only_after_the_distribution_window_ends(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $meal = app(MealRegistrationService::class)->register(User::factory()->create(), '2026-12-17');

        app(TimeSyncService::class)->syncTimeBasedStatuses(Carbon::parse('2026-12-17 12:30:00'));
        $this->assertSame('registered', $meal->fresh()->status);
        app(TimeSyncService::class)->syncTimeBasedStatuses(Carbon::parse('2026-12-17 12:30:01'));

        $this->assertSame('no_show', $meal->fresh()->status);
        $this->assertNull($meal->fresh()->qr_token);
        $this->assertDatabaseHas('notifications', ['user_id' => $meal->user_id, 'type' => 'meal_no_show']);
    }

    public function test_direct_transfer_replaces_ownership_and_invalidates_old_qr(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $owner = User::factory()->create();
        $receiver = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($owner, '2026-12-17');
        $oldQr = $meal->qr_token;
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));

        $this->actingAs($owner)->post(route('employee.transfers.store'), ['meal_id' => $meal->id, 'type' => 'direct', 'employee_code' => $receiver->employee_code])->assertSessionHasNoErrors();
        $transfer = $meal->transfers()->firstOrFail();
        $this->actingAs($receiver)->post(route('employee.transfers.accept', $transfer))->assertSessionHasNoErrors();

        $this->assertSame('transferred', $meal->fresh()->status);
        $this->assertNull($meal->fresh()->qr_token);
        $received = $transfer->fresh()->receivedRegistration;
        $this->assertNotNull($received);
        $this->assertSame($receiver->id, $received->user_id);
        $this->assertNotSame($oldQr, $received->qr_token);
        $this->assertSame('transfer', $received->source);
    }

    public function test_notification_can_be_opened_again_and_cannot_be_read_by_another_user(): void
    {
        $user = User::factory()->create();
        $notification = Notification::create(['user_id' => $user->id, 'type' => 'transfer_invite', 'title' => 'Lời mời', 'message' => 'Nhận suất ăn', 'is_read' => false, 'created_at' => now()]);

        $this->actingAs($user)->post(route('notifications.open'), ['notification_id' => $notification->id])->assertRedirect(route('employee.screens.show', 'transfers'));
        $this->assertTrue($notification->fresh()->is_read);
        $this->post(route('notifications.open'), ['notification_id' => $notification->id])->assertRedirect();
        $this->actingAs(User::factory()->create())->post(route('notifications.open'), ['notification_id' => $notification->id])->assertNotFound();
    }

    public function test_menu_approval_publishes_only_the_approved_menu(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $admin = User::factory()->create(['role' => 'admin']);
        $menu = Menu::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'dishes' => 'Cơm gà', 'status' => 'pending', 'approval_deadline' => '2026-12-19 17:00:00']);

        $this->actingAs($admin)->post(route('admin.menus.approve', '2026-12-21'))->assertSessionHasNoErrors();

        $this->assertSame('approved', $menu->fresh()->status);
        $this->assertDatabaseHas('menu_publications', ['source_menu_id' => $menu->id, 'dishes_snapshot' => 'Cơm gà']);
    }

    public function test_expired_otp_cannot_change_the_password(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 09:00:00'));
        $user = User::factory()->create(['personal_email' => 'ca.nhan@gmail.test']);
        OtpChallenge::create(['user_id' => $user->id, 'purpose' => 'password_reset', 'code_hash' => Hash::make('123456'), 'sent_at' => now()->subMinutes(3), 'expires_at' => now()->subMinute(), 'created_at' => now()->subMinutes(3)]);
        $password = $user->password;

        $this->withSession(['password_reset' => ['corporate' => $user->email, 'personal' => 'ca.nhan@gmail.test']])
            ->post(route('password.verify'), ['otp' => '123456'])->assertSessionHasErrors('otp');
        $this->post(route('password.update'), ['password' => 'Moi@12345', 'password_confirmation' => 'Moi@12345'])->assertSessionHasErrors('grant');

        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame(0, OtpChallenge::firstOrFail()->failed_attempts);
    }

    public function test_locked_user_is_signed_out_before_opening_protected_screens(): void
    {
        $user = User::factory()->create(['status' => User::STATUS_LOCKED]);

        $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_manual_checkin_requires_a_reason_and_records_the_current_registration(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-17');
        $kitchen = User::factory()->create(['role' => User::ROLE_KITCHEN]);
        $this->travelTo(Carbon::parse('2026-12-17 11:30:00'));
        $this->actingAs($kitchen);

        $this->post(route('kitchen.checkins.store'), ['method' => 'manual', 'meal_id' => $meal->id, 'confirmed' => 1])->assertSessionHasErrors('reason');
        $this->post(route('kitchen.checkins.store'), ['method' => 'manual', 'meal_id' => $meal->id, 'reason' => 'Thiết bị hết pin'])->assertSessionHasErrors('confirmed');
        $this->post(route('kitchen.checkins.store'), ['method' => 'manual', 'meal_id' => $meal->id, 'reason' => 'Thiết bị hết pin', 'confirmed' => 1])->assertSessionHasNoErrors();

        $this->assertSame('checked_in', $meal->fresh()->status);
        $this->assertDatabaseHas('meal_checkins', ['meal_registration_id' => $meal->id, 'checked_by' => $kitchen->id, 'reason' => 'Thiết bị hết pin']);
    }

    public function test_legacy_lunch_import_preserves_checkin_history_without_duplicate_imports(): void
    {
        $user = User::factory()->create();
        DB::table('meal_attendance')->insert(['user_id' => $user->id, 'meal_date' => '2026-12-10', 'meal_type' => 'lunch', 'status' => 'checked_in', 'is_active' => true, 'registration_time' => '2026-12-09 09:00:00', 'check_in_time' => '2026-12-10 11:45:00']);
        $migration = require database_path('migrations/2026_12_17_052050_import_legacy_lunch_records_into_erd_tables.php');

        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('meal_registrations', 1);
        $this->assertDatabaseHas('meal_checkins', ['checked_at' => '2026-12-10 11:45:00']);
        $this->assertDatabaseHas('meal_registrations', ['user_id' => $user->id, 'status' => 'checked_in', 'is_subsidized' => true]);
        $this->assertDatabaseCount('meal_attendance', 1);
    }
}
