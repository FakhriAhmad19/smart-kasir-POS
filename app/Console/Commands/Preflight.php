<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;

/**
 * Go-live checklist for a store server. Exits non-zero while any required
 * check fails, so it can also gate a deploy script.
 */
class Preflight extends Command
{
    protected $signature = 'app:preflight';

    protected $description = 'Periksa apakah konfigurasi server siap dipakai toko (produksi)';

    private int $failures = 0;

    public function handle(): int
    {
        $this->info('Pemeriksaan kesiapan Smart Kasir');
        $this->newLine();

        $url = (string) config('app.url');

        $this->check('APP_ENV=production', app()->isProduction(), 'Isi APP_ENV=production di .env server.');
        $this->check('APP_DEBUG=false', ! config('app.debug'), 'Isi APP_DEBUG=false agar detail error tidak tampil ke pengunjung.');
        $this->check('APP_KEY terisi', filled(config('app.key')), 'Jalankan: php artisan key:generate');
        $this->check(
            'APP_URL bisa dibuka dari HP (bukan localhost)',
            $url !== '' && ! preg_match('#//(localhost|127\.0\.0\.1|\[::1\])([:/]|$)#', $url) && ! str_contains($url, '<'),
            'Isi APP_URL dengan IP WiFi toko atau domain, lalu cetak ulang QR meja.'
        );
        $this->check('Zona waktu Asia/Jakarta', config('app.timezone') === 'Asia/Jakarta', 'Isi APP_TIMEZONE=Asia/Jakarta.');
        $this->check('Pendaftaran akun publik dimatikan', ! Features::enabled(Features::registration()), 'Hapus Features::registration() di config/fortify.php.');

        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable $e) {
            $dbOk = false;
        }
        $this->check('Database terhubung', $dbOk, 'Periksa DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD.');

        if ($dbOk) {
            Artisan::call('migrate:status', ['--pending' => true]);
            $pending = str_contains(Artisan::output(), 'Pending');
            $this->check('Semua migrasi sudah dijalankan', ! $pending, 'Jalankan: php artisan migrate --force');

            $this->check(
                'PIN supervisor sudah diatur',
                filled(Setting::get('supervisor_pin_hash')),
                'Owner mengatur PIN di menu Pengaturan; dipakai untuk hapus item, batal bill, void, dan refund.'
            );

            $weak = User::where('is_active', true)->get(['email', 'password'])
                ->filter(fn ($u) => Hash::check('password', $u->password))
                ->pluck('email');
            $this->check(
                'Tidak ada akun aktif berkata sandi "password"',
                $weak->isEmpty(),
                'Ganti kata sandi atau nonaktifkan: ' . $weak->join(', ')
            );
        }

        $this->check('Aset front-end sudah di-build', file_exists(public_path('build/manifest.json')), 'Jalankan: npm ci && npm run build');
        $this->check('Link storage untuk gambar menu', file_exists(public_path('storage')), 'Jalankan: php artisan storage:link');

        $this->newLine();
        if ($this->failures > 0) {
            $this->error("{$this->failures} pemeriksaan belum lolos. Perbaiki sebelum dipakai melayani pelanggan.");

            return self::FAILURE;
        }

        $this->info('Semua pemeriksaan lolos. Siap dipakai.');

        return self::SUCCESS;
    }

    private function check(string $label, bool $ok, string $fix): void
    {
        if ($ok) {
            $this->line("  <fg=green>✔</> {$label}");

            return;
        }

        $this->failures++;
        $this->line("  <fg=red>✘</> {$label}");
        $this->line("      <fg=yellow>→ {$fix}</>");
    }
}
