<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_sixth_login_is_limited_but_another_account_on_same_ip_is_not(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));
        $payload = ['identity' => 'first@example.test', 'password' => 'incorrect-password'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login.store'), $payload)->assertUnprocessable();
        }

        $this->postJson(route('login.store'), $payload)->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonStructure(['message']);
        $this->postJson(route('login.store'), ['identity' => 'second@example.test', 'password' => 'incorrect-password'])->assertUnprocessable();

        $this->travel(16)->minutes();
        $this->postJson(route('login.store'), $payload)->assertUnprocessable();
    }

    public function test_login_and_password_recovery_have_independent_limits(): void
    {
        $email = 'separate@example.test';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login.store'), ['identity' => $email, 'password' => 'incorrect-password'])->assertUnprocessable();
        }

        $this->post(route('password.email'), ['corporate_email' => $email, 'personal_email' => 'personal@example.test'])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_same_account_from_another_ip_has_a_separate_limit(): void
    {
        $payload = ['identity' => 'same@example.test', 'password' => 'incorrect-password'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->postJson(route('login.store'), $payload)->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->postJson(route('login.store'), $payload)->assertUnprocessable();
    }

    public function test_browser_sees_wait_message_and_normalized_identity_cannot_bypass_limit(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login.store'), ['identity' => 'CASE@example.test', 'password' => 'incorrect-password'])->assertUnprocessable();
        }

        $this->post(route('login.store'), ['identity' => ' case@example.test ', 'password' => 'incorrect-password'])
            ->assertTooManyRequests()->assertSee('Tạm giới hạn yêu cầu')->assertSee('phút');
    }
}
