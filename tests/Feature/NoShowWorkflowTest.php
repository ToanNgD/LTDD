<?php

namespace Tests\Feature;

use App\Models\MealRegistration;
use App\Models\User;
use App\Services\MealRegistrationService;
use App\Services\TimeSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class NoShowWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_show_sync_only_changes_unreceived_active_registrations_and_does_not_repeat(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 12:30:01'));
        $user = User::factory()->create();
        foreach (['registered', 'checked_in', 'cancelled', 'transferred'] as $status) {
            MealRegistration::create(['user_id' => $user->id, 'serve_date' => '2026-12-17', 'shift' => 'lunch', 'status' => $status, 'source' => 'self']);
        }

        app(TimeSyncService::class)->syncTimeBasedStatuses();
        app(TimeSyncService::class)->syncTimeBasedStatuses();

        $this->assertSame(1, MealRegistration::where('status', 'no_show')->count());
        foreach (['checked_in', 'cancelled', 'transferred'] as $status) {
            $this->assertDatabaseHas('meal_registrations', ['user_id' => $user->id, 'status' => $status]);
        }
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_kitchen_list_syncs_no_show_and_old_marking_screen_redirects_to_filter(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $meal = app(MealRegistrationService::class)->register(User::factory()->create(), '2026-12-17');
        $this->travelTo(Carbon::parse('2026-12-17 12:30:01'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));

        $this->get(route('kitchen.screens.show', 'attendance'))->assertOk()
            ->assertSee('Ghi đè No-show')->assertDontSee('Đánh dấu không đến');
        $this->get(route('kitchen.screens.show', 'no-shows'))->assertRedirect(route('kitchen.screens.show', ['screen' => 'attendance', 'status' => 'no_show']));
        $this->post('/kitchen/no-shows', ['date' => '2026-12-17', 'meal_type' => 'lunch'])->assertNotFound();

        $this->assertSame('no_show', $meal->fresh()->status);
    }

    public function test_verified_late_receipt_records_override_once_without_issuing_a_qr(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $meal = app(MealRegistrationService::class)->register(User::factory()->create(), '2026-12-17');
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $this->travelTo(Carbon::parse('2026-12-17 12:35:00'));
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $this->actingAs($kitchen);
        $payload = ['reason' => 'Đối chiếu nhân viên đã nhận khay muộn.', 'override_type' => 'delivered_unrecorded', 'confirmed_received' => 1];

        $this->post(route('kitchen.checkins.override-no-show', $meal), $payload)->assertSessionHasNoErrors();
        $this->postJson(route('kitchen.checkins.override-no-show', $meal), $payload)->assertUnprocessable()->assertJsonValidationErrors('meal');

        $this->assertSame('checked_in', $meal->fresh()->status);
        $this->assertTrue($meal->fresh()->is_subsidized);
        $this->assertNull($meal->fresh()->qr_token);
        $this->assertDatabaseCount('meal_checkins', 1);
        $this->assertDatabaseHas('meal_checkins', ['meal_registration_id' => $meal->id, 'checked_by' => $kitchen->id, 'is_override' => true]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $meal->id, 'action' => 'override_no_show']);
    }

    public function test_late_receipt_requires_reason_and_explicit_confirmation(): void
    {
        $meal = MealRegistration::create(['user_id' => User::factory()->create()->id, 'serve_date' => today()->toDateString(), 'shift' => 'lunch', 'status' => 'no_show', 'source' => 'self']);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->postJson(route('kitchen.checkins.override-no-show', $meal), [])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason', 'confirmed_received']);

        $this->assertSame('no_show', $meal->fresh()->status);
        $this->assertDatabaseCount('meal_checkins', 0);
    }

    public function test_no_show_cannot_be_overridden_on_another_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 13:00:00'));
        $meal = MealRegistration::create(['user_id' => User::factory()->create()->id, 'serve_date' => '2026-12-16', 'shift' => 'lunch', 'status' => 'no_show', 'source' => 'self']);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->postJson(route('kitchen.checkins.override-no-show', $meal), ['reason' => 'Đối chiếu', 'override_type' => 'delivered_unrecorded', 'confirmed_received' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('meal');

        $this->assertDatabaseCount('meal_checkins', 0);
    }

    public function test_employee_cannot_override_no_show(): void
    {
        $user = User::factory()->create();
        $meal = MealRegistration::create(['user_id' => $user->id, 'serve_date' => today()->toDateString(), 'shift' => 'lunch', 'status' => 'no_show', 'source' => 'self']);

        $this->actingAs($user)->postJson(route('kitchen.checkins.override-no-show', $meal), ['reason' => 'Đối chiếu', 'override_type' => 'delivered_unrecorded', 'confirmed_received' => 1])->assertForbidden();

        $this->assertDatabaseCount('meal_checkins', 0);
    }

    public function test_locked_owner_cannot_receive_a_late_override(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 13:00:00'));
        $user = User::factory()->create(['status' => 'locked']);
        $meal = MealRegistration::create(['user_id' => $user->id, 'serve_date' => '2026-12-17', 'shift' => 'lunch', 'status' => 'no_show', 'source' => 'self']);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->postJson(route('kitchen.checkins.override-no-show', $meal), ['reason' => 'Đối chiếu', 'override_type' => 'delivered_unrecorded', 'confirmed_received' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('meal');

        $this->assertSame('no_show', $meal->fresh()->status);
        $this->assertDatabaseCount('meal_checkins', 0);
    }

    public function test_override_is_not_allowed_at_the_exact_end_of_distribution(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 12:30:00'));
        $meal = MealRegistration::create(['user_id' => User::factory()->create()->id, 'serve_date' => '2026-12-17', 'shift' => 'lunch', 'status' => 'no_show', 'source' => 'self']);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->postJson(route('kitchen.checkins.override-no-show', $meal), ['reason' => 'Đối chiếu', 'override_type' => 'delivered_unrecorded', 'confirmed_received' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('meal');

        $this->assertDatabaseCount('meal_checkins', 0);
    }
}
