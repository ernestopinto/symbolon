<?php

namespace App\Providers;

use App\Domain\PoD\AlgorithmicPhpPoDVerifier;
use App\Domain\PoD\PocHeuristicPoDVerifier;
use App\Domain\PoD\ProofOfDiscoveryVerifierInterface;
use App\Models\Discovery;
use App\Models\Journey;
use App\Models\UserProfile;
use App\Models\UserProfilePhoto;
use App\Policies\DiscoveryPolicy;
use App\Policies\JourneyPolicy;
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
        $this->app->bind(ProofOfDiscoveryVerifierInterface::class, function ($app): ProofOfDiscoveryVerifierInterface {
            $driver = (string) config('symbolon.pod_driver', 'algorithmic_php');

            return match ($driver) {
                'heuristic' => $app->make(PocHeuristicPoDVerifier::class),
                default => $app->make(AlgorithmicPhpPoDVerifier::class),
            };
        });
    }

    public function boot(): void
    {
        Gate::policy(UserProfile::class, UserProfilePolicy::class);
        Gate::policy(UserProfilePhoto::class, UserProfilePhotoPolicy::class);
        Gate::policy(Discovery::class, DiscoveryPolicy::class);
        Gate::policy(Journey::class, JourneyPolicy::class);

        RateLimiter::for('auth', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));
            $key = $request->ip().'|'.$email;

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('uploads', function (Request $request): Limit {
            $key = $request->user()?->uuid ?? $request->ip();

            return Limit::perMinute(15)->by((string) $key);
        });

        RateLimiter::for('discoveries', function (Request $request): Limit {
            $key = $request->user()?->uuid ?? $request->ip();

            return Limit::perMinute(10)->by((string) $key);
        });

        RateLimiter::for('chat', function (Request $request): Limit {
            $key = $request->user()?->uuid ?? $request->ip();

            return Limit::perMinute(30)->by((string) $key);
        });
    }
}
