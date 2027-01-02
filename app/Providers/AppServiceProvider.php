<?php

namespace App\Providers;

use App\Support\DefaultPassword;
use Illuminate\Validation\Rules\Password;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Services\WebPushService;
use App\Support\BreakGlass;
use App\Support\SensitiveDataAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Đăng ký 3 thư mục migration con để `php artisan migrate` luôn phát hiện được
        // (Laravel glob chỉ scan 1 cấp — không đệ quy — nên cần đăng ký tường minh).
        // migration:generate --fresh vẫn dùng --path= riêng, không bị ảnh hưởng.
        $this->loadMigrationsFrom([
            database_path('migrations/vendor'),
            database_path('migrations/generated'),
            database_path('migrations/extensions'),
        ]);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(!app()->isProduction());

        // Mọi chỗ đặt mật khẩu (tạo, sửa tài khoản, đăng ký, đặt lại) dùng chung luật này.
        Password::defaults(fn () => Password::min(app()->isProduction() ? 12 : 8)->letters()->mixedCase()->numbers()->rules([
            fn (string $attribute, mixed $value, \Closure $fail) => app()->isProduction() && DefaultPassword::matches((string) $value) ? $fail('Mật khẩu này từng dùng làm mật khẩu mẫu. Hãy chọn mật khẩu khác.') : null,
        ]));

        if (app()->isProduction()) {
            DB::disableQueryLog();
        }

        Gate::before(function (User $user, string $ability, array $arguments = []): ?bool {
            if (!$user->hasRole('super-admin')) {
                return null;
            }

            if (!SensitiveDataAccess::isSensitive($ability, $arguments)) {
                return true;
            }

            if (!BreakGlass::isActive()) {
                return null;
            }

            $subject = collect($arguments)->first(fn ($argument) => is_object($argument));

            DB::transaction(fn () => ActivityLogger::record('security', $ability, $subject, ['actor_id' => $user->id], LogLevel::Warning, BreakGlass::reason()));

            return true;
        });

        Gate::after(function (User $user, string $ability, bool|Response|null $result, array $arguments = []): void {
            // Policy có thể trả về Response để kèm lý do từ chối.
            $allowed = $result instanceof Response ? $result->allowed() : $result === true;
            if ($allowed || !SensitiveDataAccess::isSensitive($ability, $arguments)) {
                return;
            }

            $subject = collect($arguments)->first(fn ($argument) => is_object($argument));

            ActivityLogger::denied('security', $ability, $subject, ['actor_id' => $user->id]);
        });

        // Global API limiter — 120 req/min per authenticated user, 30/min for guests
        RateLimiter::for('api', fn (Request $request) =>
            $request->user()
                ? Limit::perMinute(120)->by($request->user()->id)
                : Limit::perMinute(30)->by($request->ip())
        );

        RateLimiter::for('notifications', fn (Request $request) =>
            Limit::perMinute(60)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('push-subscribe', fn (Request $request) =>
            Limit::perMinute(10)->by($request->user()?->id ?: $request->ip())
        );

        // Register custom 'webpush' notification channel
        $this->app->make(ChannelManager::class)
            ->extend('webpush', fn ($app) => new WebPushChannel($app->make(WebPushService::class)));

        View::composer('layouts.partials.header', function ($view) {
            $person = auth()->user()?->person;

            $view->with('activeMemberships', $person?->activeMemberships()->load(['organization', 'role']) ?? collect());
            $view->with('actingMembership', \App\Shared\Tenancy\TenantContext::getMembership());
        });
    }
}
