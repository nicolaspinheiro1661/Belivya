<?php

namespace App\Providers;

use App\Data\CurrentTenant;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTeamMembership;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentTenant::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Demo environment (fictitious Clínica Bella): never send real
        // emails; they are written to the log instead.
        if (config('belivya.demo.enabled')) {
            config(['mail.default' => 'log']);
        }

        // Re-apply the tenant middleware on Livewire update requests so the
        // CurrentTenant context (and its fail-closed scope) is always set
        // when component actions run (SEC-TENANT, ADR-0002).
        Livewire::addPersistentMiddleware([
            EnsureTeamMembership::class,
            EnsureActiveSubscription::class,
            EnsurePlatformAdmin::class,
        ]);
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

        // Config-driven (ARCH-CONFIG-2): the flag decides the policy; only
        // the config default falls back to the environment, so tests can
        // force either policy without faking an environment.
        Password::defaults(fn (): ?Password => $this->usesStrictPasswordPolicy()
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
     * Whether the strict password policy applies: the explicit
     * auth.password_policy.strict flag wins, a null flag means
     * "strict in production, relaxed elsewhere".
     */
    private function usesStrictPasswordPolicy(): bool
    {
        return config('auth.password_policy.strict') ?? $this->app->isProduction();
    }
}
