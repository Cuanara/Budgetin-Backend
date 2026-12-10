<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure API rate limiters for auth, OTP, password reset, and abuse-prone endpoints.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $emailKey = $this->emailIpKey($request);
            $ip = $this->clientIp($request);

            return [
                Limit::perMinute(5)->by("login:{$emailKey}"),
                Limit::perMinute(20)->by("login-ip:{$ip}"),
            ];
        });

        RateLimiter::for('login-google', function (Request $request): Limit {
            return Limit::perMinute(10)->by('login-google:'.$this->clientIp($request));
        });

        RateLimiter::for('register', function (Request $request): array {
            $ip = $this->clientIp($request);

            return [
                Limit::perMinute(5)->by("register:{$ip}"),
                Limit::perHour(20)->by("register-hour:{$ip}"),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request): array {
            $emailKey = $this->emailIpKey($request);
            $ip = $this->clientIp($request);

            return [
                Limit::perMinute(5)->by("otp-verify:{$emailKey}"),
                Limit::perMinute(20)->by("otp-verify-ip:{$ip}"),
            ];
        });

        RateLimiter::for('otp-resend', function (Request $request): array {
            $emailKey = $this->emailIpKey($request);

            return [
                Limit::perMinute(3)->by("otp-resend:{$emailKey}"),
                Limit::perHour(10)->by("otp-resend-hour:{$emailKey}"),
            ];
        });

        RateLimiter::for('forgot-password', function (Request $request): array {
            $emailKey = $this->emailIpKey($request);

            return [
                Limit::perMinute(3)->by("forgot-pwd:{$emailKey}"),
                Limit::perHour(10)->by("forgot-pwd-hour:{$emailKey}"),
            ];
        });

        RateLimiter::for('reset-password', function (Request $request): array {
            $emailKey = $this->emailIpKey($request);

            return [
                Limit::perMinute(5)->by("reset-pwd:{$emailKey}"),
                Limit::perHour(15)->by("reset-pwd-hour:{$emailKey}"),
            ];
        });

        RateLimiter::for('change-password', function (Request $request): Limit {
            return Limit::perMinute(5)->by('change-password:'.$this->userOrIpKey($request).'|'.$this->clientIp($request));
        });

        RateLimiter::for('export-report', function (Request $request): Limit {
            return Limit::perMinute(10)->by('export-report:'.$this->userOrIpKey($request));
        });

        RateLimiter::for('sensitive-write', function (Request $request): Limit {
            return Limit::perMinute(30)->by('sensitive-write:'.$this->userOrIpKey($request));
        });

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(60)->by('api:'.$this->userOrIpKey($request));
        });
    }

    private function clientIp(Request $request): string
    {
        return $request->ip() ?? 'unknown';
    }

    private function emailIpKey(Request $request): string
    {
        $rawEmail = $request->input('email');
        $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';

        return $email.'|'.$this->clientIp($request);
    }

    private function userOrIpKey(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        if (is_string($userId) || is_int($userId)) {
            return 'user:'.$userId;
        }

        return 'ip:'.$this->clientIp($request);
    }
}
