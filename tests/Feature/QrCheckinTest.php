<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MealRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QrCheckinTest extends TestCase
{
    use RefreshDatabase;

    public function test_scanned_token_confirms_one_meal_and_rejects_reuse(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-17');
        $token = $meal->qr_token;
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $this->travelTo(Carbon::parse('2026-12-17 11:30:00'));
        $this->actingAs($kitchen);

        $this->postJson(route('kitchen.checkins.store'), ['method' => 'qr', 'qr_token' => $token, 'confirmed' => 1])
            ->assertOk()->assertJsonPath('meal.employee_code', $employee->employee_code)
            ->assertJsonPath('meal.checked_at', '11:30:00');
        $this->postJson(route('kitchen.checkins.store'), ['method' => 'qr', 'qr_token' => $token, 'confirmed' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('qr_token');

        $this->assertSame('checked_in', $meal->fresh()->status);
        $this->assertNull($meal->fresh()->qr_token);
        $this->assertTrue($meal->fresh()->is_subsidized);
        $this->assertDatabaseCount('meal_checkins', 1);
    }

    public function test_employee_cannot_check_in_a_valid_token(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-17');

        $this->actingAs($employee)->postJson(route('kitchen.checkins.store'), ['method' => 'qr', 'qr_token' => $meal->qr_token, 'confirmed' => 1])->assertForbidden();

        $this->assertDatabaseCount('meal_checkins', 0);
    }

    public function test_qr_before_distribution_does_not_consume_token(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $meal = app(MealRegistrationService::class)->register(User::factory()->create(), '2026-12-17');
        $token = $meal->qr_token;

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))
            ->postJson(route('kitchen.checkins.store'), ['method' => 'qr', 'qr_token' => $token, 'confirmed' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('window');

        $this->assertSame($token, $meal->fresh()->qr_token);
        $this->assertDatabaseCount('meal_checkins', 0);
    }

    public function test_camera_request_requires_token_and_kitchen_authentication(): void
    {
        $this->postJson(route('kitchen.checkins.store'), ['method' => 'qr'])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))
            ->postJson(route('kitchen.checkins.store'), ['method' => 'qr'])->assertUnprocessable()->assertJsonValidationErrors('qr_token');
    }
}
