<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToastNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_flash_notifications_use_shared_toasts_for_all_three_roles(): void
    {
        foreach (['admin', 'employee', 'kitchen_staff'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->withSession(['success' => 'Đã hoàn tất thao tác.'])
                ->get(route($role === 'kitchen_staff' ? 'kitchen.dashboard' : $role.'.dashboard'))
                ->assertOk()->assertSee('data-toast-container', false)
                ->assertSee('data-type="success"', false)->assertSee('Đã hoàn tất thao tác.')
                ->assertDontSee('alert alert-success shadow-sm', false);
        }
    }

    public function test_validation_errors_are_available_as_toast_and_field_feedback(): void
    {
        $errors = ['default' => ['format' => ':message', 'messages' => [
            'identity' => ['Vui lòng nhập email hoặc mã nhân viên.'],
            'password' => ['Vui lòng nhập mật khẩu.'],
        ]]];

        $this->withSession(['errors' => $errors])->get(route('login'))->assertOk()
            ->assertViewHas('errors', fn ($bag) => $bag->any())
            ->assertSee('data-type="error"', false)
            ->assertSee('Vui lòng kiểm tra thông tin')
            ->assertSee('data-validation-errors=', false);
    }

    public function test_notification_content_is_escaped(): void
    {
        $message = '<img src=x onerror=alert(1)>';

        $this->withSession(['warning' => $message])->get(route('login'))
            ->assertOk()->assertSee($message)
            ->assertDontSee($message, false)
            ->assertSee('data-type="warning"', false);
    }

    public function test_success_toast_is_not_repeated_after_refresh(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put(route('profile.update'), ['phone' => '0900000000'])->assertRedirect();

        $this->get(route('profile.edit'))->assertOk()->assertSee('Đã cập nhật hồ sơ.');

        $this->get(route('profile.edit'))->assertOk()->assertDontSee('Đã cập nhật hồ sơ.');
    }
}
