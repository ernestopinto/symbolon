<?php

namespace App\Providers;

use App\Models\UserProfile;
use App\Models\UserProfilePhoto;
use App\Policies\UserProfilePhotoPolicy;
use App\Policies\UserProfilePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(UserProfile::class, UserProfilePolicy::class);
        Gate::policy(UserProfilePhoto::class, UserProfilePhotoPolicy::class);

        RateLimiter::for('auth', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));
            $key = $request->ip().'|'.$email;

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('uploads', function (Request $request): Limit {
            $key = $request->user()?->uuid ?? $request->ip();

            return Limit::perMinute(15)->by((string) $key);
        });
    }
}
