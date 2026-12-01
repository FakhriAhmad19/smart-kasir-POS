<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        // A Cloudflared request cannot reach the local Vite HMR server. When
        // the app is opened through a tunnel, force Laravel to use the built
        // assets even if a local `public/hot` file still exists.
        if (! app()->runningInConsole() && request()->getHost() !== 'localhost'
            && ! in_array(request()->getHost(), ['127.0.0.1', '::1'], true)) {
            app(Vite::class)->useHotFile(storage_path('framework/vite-tunnel-hot'));
        }

        // The UI is Bootstrap; the default Tailwind pagination markup renders as
        // unstyled, page-sized arrow icons under the tables.
        Paginator::useBootstrapFive();

        $this->configureGuestRateLimits();
    }

    /**
     * Guests at the same café usually share one public IP (the café Wi-Fi),
     * so the QR endpoints are limited per table token + device IP, with
     * separate buckets for placing orders and for polling progress.
     */
    private function configureGuestRateLimits(): void
    {
        $tooMany = fn (string $message) => fn () => response()->json(['success' => false, 'message' => $message], 429);

        RateLimiter::for('qr-order', fn (Request $request) => [
            Limit::perMinute(6)->by('device:' . $request->route('token') . '|' . $request->ip())
                ->response($tooMany('Terlalu banyak pesanan dalam waktu singkat. Tunggu sebentar lalu coba lagi.')),
            Limit::perMinute(30)->by('table:' . $request->route('token'))
                ->response($tooMany('Meja ini sedang menerima banyak pesanan. Coba lagi sebentar lagi atau panggil waiter.')),
        ]);

        RateLimiter::for('qr-status', fn (Request $request) => Limit::perMinute(120)
            ->by($request->route('token') . '|' . $request->ip())
            ->response($tooMany('Terlalu sering memuat status. Tunggu sebentar.')));
    }
}
