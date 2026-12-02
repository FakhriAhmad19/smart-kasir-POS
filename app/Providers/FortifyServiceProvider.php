<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Send each role to its own first screen after login.
        $this->app->singleton(LoginResponseContract::class, fn () => new class implements LoginResponseContract
        {
            public function toResponse($request)
            {
                if ($request->wantsJson()) {
                    return response()->json(['two_factor' => false]);
                }

                $user = $request->user();
                $intended = $request->session()->pull('url.intended');

                return redirect($intended && $this->allowed($user, $intended) ? $intended : $user->homeUrl());
            }

            /**
             * The page someone tried to open before logging in is only worth
             * returning to when their role may open it; otherwise a barista
             * who first hit /pos would land on a 403 right after login.
             */
            private function allowed($user, string $url): bool
            {
                try {
                    $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($url));
                } catch (\Throwable) {
                    return false;
                }

                foreach ($route->gatherMiddleware() as $middleware) {
                    if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                        $ability = explode(',', substr($middleware, 4))[0];
                        if (! $user->can($ability)) {
                            return false;
                        }
                    }
                }

                // Pages whose access is checked in the controller, not by a can: middleware.
                // Without this, a barista logging in on the shared tablet where the kitchen
                // session expired on /tickets/kitchen would land on a 403.
                return match (true) {
                    $route->named('tickets.*') => $user->can('view-' . $route->parameter('station') . '-tickets'),
                    $route->named('reservations.*') => $user->canAny(['process-transaction', 'view-financial-reports']),
                    $route->named('pos.receipt*') => $user->canAny(['process-transaction', 'view-financial-reports']),
                    default => true,
                };
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::loginView(function () {
            return view('auth.login');
        });

        Fortify::authenticateUsing(function (Request $request) {
            $email = (string) $request->input(Fortify::username());
            // Failed attempts are counted per account (normalised email), on top
            // of Fortify's per email+IP limit, so rotating or spoofed client IPs
            // cannot brute-force one account. Successful logins do not count.
            $failKey = 'login-failed:' . Str::lower(Str::transliterate($email));
            if (RateLimiter::tooManyAttempts($failKey, 10)) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Terlalu banyak percobaan masuk yang gagal untuk akun ini. Coba lagi dalam ' . RateLimiter::availableIn($failKey) . ' detik.',
                ]);
            }

            $user = User::where('email', $email)->first();
            // The email column collation ignores accents ("témp" = "temp"); require the exact address.
            if ($user && Str::lower($user->email) !== Str::lower($email)) {
                $user = null;
            }

            if ($user && Hash::check((string) $request->password, $user->password)) {
                if (!$user->is_active) {
                    throw ValidationException::withMessages([
                        Fortify::username() => __('Akun Anda tidak aktif. Silakan hubungi Owner/Admin.'),
                    ]);
                }
                RateLimiter::clear($failKey);

                return $user;
            }

            RateLimiter::hit($failKey, 300);

            return null;
        });

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            // Per-account failed attempts are limited in authenticateUsing above.
            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
