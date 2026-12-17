<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (['login' => 'identity', 'password-email' => 'corporate_email', 'password-reset' => 'corporate_email'] as $name => $field) {
            RateLimiter::for($name, function (Request $request) use ($field): Limit {
                $identity = $request->input($field) ?? ($request->hasSession() ? ($request->session()->get('password_reset.corporate') ?? $request->session()->getId()) : '');
                $identity = is_string($identity) ? mb_strtolower(trim($identity)) : '';

                return Limit::perMinutes(15, 5)
                    ->by(hash('sha256', $identity.'|'.$request->ip()))
                    ->response(function (Request $request, array $headers): Response {
                        $seconds = (int) ($headers['Retry-After'] ?? 900);
                        $message = 'Bạn đã gửi quá nhiều yêu cầu cho tài khoản này. Vui lòng thử lại sau '.max(1, (int) ceil($seconds / 60)).' phút.';

                        return $request->expectsJson()
                            ? response()->json(['message' => $message], 429, $headers)
                            : response()->view('errors.429', ['message' => $message], 429, $headers);
                    });
            });
        }
    }
}
