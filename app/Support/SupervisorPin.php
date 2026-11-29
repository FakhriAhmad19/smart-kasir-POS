<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The supervisor PIN (set by the Owner in Pengaturan) authorises actions
 * that remove money or food from the books: refunds, voids, removing items
 * from an open bill and cancelling a bill.
 */
class SupervisorPin
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 300;

    /** Abort with 403/429 unless $pin matches; wrong guesses are rate limited per user. */
    public static function authorize(?string $pin): void
    {
        $key = 'supervisor-pin:' . (auth()->id() ?? request()->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            abort(429, "Terlalu banyak PIN salah. Coba lagi dalam {$minutes} menit.");
        }

        $hash = Setting::get('supervisor_pin_hash');
        abort_unless($hash, 403, 'PIN supervisor belum diatur. Owner dapat mengaturnya di menu Pengaturan.');

        if (! $pin || ! Hash::check($pin, $hash)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            abort(403, 'PIN supervisor salah.');
        }

        RateLimiter::clear($key);
    }
}
