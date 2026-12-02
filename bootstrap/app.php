<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Cloudflared terminates HTTPS before forwarding to the local Laravel
        // server. Trust the local connector so asset() / @vite() preserve
        // the public HTTPS scheme instead of emitting mixed-content HTTP URLs.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Already signed in and opening /login (back button, second tab): go to
        // the user's own first screen, not /dashboard, which waiter/bar/kitchen may not open.
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homeUrl() ?? '/');

        $middleware->web(append: [
            \App\Http\Middleware\EnsureUserIsActive::class,
        ]);
        // Global (not only the web group) so 404s for unknown URLs get the headers too.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Register custom route middleware aliases used by the application.
        $middleware->alias([
            'ensure.shift.open' => \App\Http\Middleware\EnsureShiftOpen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Plain Indonesian messages for AJAX callers (cashier, waiter, guest QR page)
        // instead of framework text such as "CSRF token mismatch." or model names.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }
            $status = $e->getStatusCode();
            $generic = [
                401 => 'Silakan masuk kembali.',
                403 => 'Anda tidak punya akses untuk tindakan ini.',
                404 => 'Data tidak ditemukan.',
                419 => 'Sesi halaman sudah habis. Muat ulang halaman lalu coba lagi.',
                429 => 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
            ];
            $message = $e->getMessage();
            // Keep messages the app wrote itself (abort(403, '...')); replace framework defaults.
            $isFrameworkText = $message === '' || str_starts_with($message, 'No query results')
                || in_array($message, ['CSRF token mismatch.', 'This action is unauthorized.', 'Too Many Attempts.', 'Not Found', 'Unauthenticated.'], true)
                || preg_match('/^The route .* could not be found\.$/', $message);
            if (isset($generic[$status]) && $isFrameworkText) {
                return response()->json(['success' => false, 'message' => $generic[$status]], $status, $e->getHeaders());
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            // AJAX calls (e.g. POS checkout) must get JSON errors too, otherwise
            // a validation failure becomes a redirect the frontend cannot parse.
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
